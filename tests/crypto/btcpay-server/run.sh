#!/usr/bin/env bash
# Real BTCPay Server, NBXplorer and Bitcoin Core on a private chain (regtest), against a real shop.
# Nothing here is simulated except that the coins are mined on the spot. No public network, no value.
#   bash tests/crypto/btcpay-server/run.sh [shop image]
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
HERE="$ROOT/tests/crypto/btcpay-server"
SHOP="${1:-ghcr.io/paywarr/paywarr:dev}"
BTCPAY=btcpayserver/btcpayserver:2.5.1; NBX=nicolasdorier/nbxplorer:2.6.27; BITCOIN=btcpayserver/bitcoin:32.1
N="btcpay-real-$$"
TMP="$(mktemp -d)"
cleanup() {
  local rc=$?
  if (( rc != 0 )); then
    # What the shop and BTCPay Server each say about the payment that failed. Test data only.
    if [ -n "${id:-}" ]; then
      shop database "$id" || true
      for part in '' /payment-methods; do api GET "/stores/$STORE/invoices/$(field "$o" .provider)$part" || true; echo; done
      api GET "/stores/$STORE/webhooks/$HOOK/deliveries?count=8" || true; echo
    fi
    for c in shop btcpay nbx bitcoin tls; do echo "== $c"; docker logs --tail 60 "$N-$c" 2>&1 || true; done
    docker exec "$N-shop" sh -c 'tail -n 60 /app/storage/logs/*.log' 2>/dev/null || true
  fi
  docker rm -f -v "$N"-{shop,btcpay,nbx,bitcoin,tls,db} >/dev/null 2>&1 || true
  docker network rm "$N" >/dev/null 2>&1 || true
  rm -rf "$TMP"
}
trap cleanup EXIT
trap 'echo "== line $LINENO stopped the test: $BASH_COMMAND" >&2' ERR
source "$ROOT/tools/ci-pull-image.sh"
for i in "$SHOP" "$BTCPAY" "$NBX" "$BITCOIN" postgres:18-alpine caddy:2-alpine; do ci_pull_image "$i" >/dev/null & done; wait

fail() { echo "FAILED: $*" >&2; exit 1; }
# until_ok <seconds> <what> <command…>
until_ok() { local end=$((SECONDS+$1)) what="$2"; shift 2; until "$@" >/dev/null 2>&1; do (( SECONDS < end )) || fail "$what"; sleep 2; done; }
start() { local name="$1"; shift; docker run -d --name "$N-$name" --network "$N" "$@" >/dev/null; }

docker network create "$N" >/dev/null
start db --network-alias postgres -e POSTGRES_HOST_AUTH_METHOD=trust postgres:18-alpine
start bitcoin --network-alias bitcoind -e BITCOIN_NETWORK=regtest -e BITCOIN_WALLETDIR=/data/wallets -e BITCOIN_EXTRA_ARGS=$'rpcuser=it\nrpcpassword=it\nrpcport=43782\nrpcbind=0.0.0.0:43782\nrpcallowip=0.0.0.0/0\nport=39388\nwhitelist=0.0.0.0/0\nfallbackfee=0.0002' "$BITCOIN"
btc() { docker exec "$N-bitcoin" bitcoin-cli -regtest -rpcport=43782 -rpcuser=it -rpcpassword=it "$@"; }
until_ok 60 'Bitcoin Core did not start' btc getblockchaininfo
until_ok 60 'Postgres did not start' docker exec "$N-db" pg_isready -U postgres
until_ok 30 'Bitcoin wallet missing' btc getwalletinfo
MINER="$(btc getnewaddress)"
mine() { btc generatetoaddress "$1" "$MINER" >/dev/null; }
mine 110
start nbx --network-alias nbxplorer -e NBXPLORER_NETWORK=regtest -e NBXPLORER_CHAINS=btc -e NBXPLORER_BTCRPCURL=http://bitcoind:43782/ \
  -e NBXPLORER_BTCNODEENDPOINT=bitcoind:39388 -e NBXPLORER_BTCRPCUSER=it -e NBXPLORER_BTCRPCPASSWORD=it -e NBXPLORER_BIND=0.0.0.0:32838 \
  -e NBXPLORER_NOAUTH=1 -e 'NBXPLORER_POSTGRES=User ID=postgres;Host=postgres;Port=5432;Database=nbxplorer' "$NBX"
start btcpay --network-alias btcpayserver -e BTCPAY_NETWORK=regtest -e BTCPAY_CHAINS=btc -e BTCPAY_BIND=0.0.0.0:49392 -e BTCPAY_ROOTPATH=/ -e BTCPAY_SSRFEXCEPTIONS=shop:80 \
  -e BTCPAY_BTCEXPLORERURL=http://nbxplorer:32838/ -e 'BTCPAY_POSTGRES=User ID=postgres;Host=postgres;Port=5432;Database=btcpay' \
  -e 'BTCPAY_EXPLORERPOSTGRES=User ID=postgres;Host=postgres;Port=5432;Database=nbxplorer' "$BTCPAY"
printf 'https://btcpay.test {\n  tls internal\n  reverse_proxy btcpayserver:49392\n}\n' > "$TMP/Caddyfile"
start tls --network-alias btcpay.test -v "$TMP/Caddyfile:/etc/caddy/Caddyfile:ro" caddy:2-alpine
mounts=(); for g in PaywarrCrypto PaywarrBTCPay PaywarrMoneroPay; do mounts+=(-v "$ROOT/extensions/Gateways/$g:/app/extensions/Gateways/$g:ro"); done
start shop --network-alias shop -e APP_URL=http://shop -e PAYWARR_BTCPAY_SANDBOX_ENABLED=1 "${mounts[@]}" -v "$HERE:/it:ro" "$SHOP"
root_ready() { docker exec "$N-tls" test -s /data/caddy/pki/authorities/local/root.crt; }
until_ok 60 'Certificate missing' root_ready
until_ok 240 'Shop did not start' docker exec "$N-shop" paywarr-healthcheck
docker exec "$N-tls" cat /data/caddy/pki/authorities/local/root.crt | docker exec -i -u 0 "$N-shop" sh -c 'cat >> /etc/ssl/certs/ca-certificates.crt'
# Without the scheduler, only BTCPay's own webhook can move a payment on, until a test says otherwise.
docker exec "$N-shop" supervisorctl -c /etc/supervisord.conf stop scheduler >/dev/null

# BTCPay's own API, as an owner would set it up. The shop only gets the store-limited key.
api() { local method="$1" path="$2" body="${3:-}"; docker exec "$N-shop" curl -sS --fail-with-body --max-time 30 -H "Authorization: $AUTH" -X "$method" -H 'Content-Type: application/json' ${body:+-d "$body"} "https://btcpay.test/api/v1$path"; }
health() { [ "$(docker exec "$N-shop" curl -sS --max-time 5 https://btcpay.test/api/v1/health | jq -r .synchronized)" = true ]; }
until_ok 240 'BTCPay Server did not synchronize' health
docker exec "$N-shop" curl -sS --fail-with-body -H 'Content-Type: application/json' -d '{"email":"owner@example.com","password":"Regtest-owner-12345","isAdministrator":true}' https://btcpay.test/api/v1/users >/dev/null
# BTCPay Server takes the password only during an account's first five minutes, so the test gets a key of its own.
AUTH="Basic $(printf 'owner@example.com:Regtest-owner-12345' | base64 -w0)"
AUTH="token $(api POST /api-keys '{"label":"test","permissions":["unrestricted"]}' | jq -r .apiKey)"
STORE="$(api POST /stores '{"name":"Regtest shop","defaultCurrency":"USD"}' | jq -r .id)"
api POST "/stores/$STORE/payment-methods/BTC-CHAIN/wallet/generate" '{"savePrivateKeys":false,"wordCount":12,"scriptPubKeyType":"Segwit"}' >/dev/null
api PUT "/stores/$STORE/rates/configuration/primary" '{"spread":"0","isCustomScript":true,"effectiveScript":"BTC_USD = 50000;"}' >/dev/null
KEY="$(api POST /api-keys "$(jq -nc --arg s "$STORE" '{label:"shop",permissions:(["canviewstoresettings","canviewinvoices","cancreateinvoice","canviewwallet"]|map("btcpay.store."+.+":"+$s))}')" | jq -r .apiKey)"
LIMITED_KEY="$(api POST /api-keys "$(jq -nc --arg s "$STORE" '{label:"shop-no-wallet",permissions:(["canviewstoresettings","canviewinvoices","cancreateinvoice"]|map("btcpay.store."+.+":"+$s))}')" | jq -r .apiKey)"
HOOK="$(api POST "/stores/$STORE/webhooks" '{"url":"http://shop/btcpay/webhook/test","enabled":true,"automaticRedelivery":true,"secret":"regtest-webhook-secret","authorizedEvents":{"everything":true}}' | jq -r .id)"

# The shop's answer is its RESULT line. Without one, what it printed instead is the only trace of why (issue #270).
shop() {
  local said rc=0
  said="$(docker exec -w /app -e IT_ARGS="$(jq -nc '$ARGS.positional' --args -- "$@")" "$N-shop" sh -ec '. /usr/local/bin/paywarr-env; exec su-exec nginx php artisan tinker --execute="require \"/it/shop.php\";"')" || rc=$?
  if (( rc != 0 )) || ! grep -q '^RESULT ' <<<"$said"; then
    printf '== shop %s: exit %s and no usable answer. It said:\n%s\n' "$1" "$rc" "$(tail -c 4000 <<<"$said")" >&2
    return 1
  fi
  sed -n 's/^RESULT //p' <<<"$said"
}
field() { jq -r "$2" <<<"$1"; }
# is: what the customer's page answers, which also makes the shop look. stored: only what is saved, so
# with the scheduler stopped nothing but BTCPay Server's own webhook can have put it there.
is() { local got; got="$(shop state "$1" | jq -r "$2")"; [ "$got" = "$3" ]; }
stored() { local got; got="$(shop database "$1" | jq -r "$2")"; [ "$got" = "$3" ]; }
provider() { [ "$(api GET "/stores/$STORE/invoices/$(field "$o" .provider)" | jq -r .status)" = "$1" ]; }
deliveries() { api GET "/stores/$STORE/webhooks/$HOOK/deliveries?count=100"; }
pay() { btc sendtoaddress "$1" "$2"; }
times() { awk -v a="$1" -v b="$2" 'BEGIN{printf "%.8f", a*b}'; }
[ "$(shop setup "$STORE" "$KEY" regtest-webhook-secret | jq -r .connected)" = true ] || fail 'the shop cannot use BTCPay Server'
[ "$(shop diagnostic | jq -r '.connection+" "+.chain+" "+.wallet+" "+.sync')" = 'ok enabled ok synced' ] || fail 'readiness did not match BTCPay 2.5.1'
[ "$(shop diagnostic-saved | jq -r '.result.connection')" = ok ] || fail 'readiness was not persisted across processes'
code="$(docker exec "$N-shop" curl -s -o /dev/null -w '%{http_code}' -d '{}' -H 'BTCPay-Sig: sha256=00' http://shop/btcpay/webhook/test)"
[ "$code" = 403 ] || fail "forged webhook answered $code"
[ "$(shop webhook-saved | jq -r '.result.delivery')" = null ] || fail 'forged webhook became delivery evidence'

echo '1. Order, exact payment, confirmations, active service'
o="$(shop order)"; id="$(field "$o" .attempt)"
[ "$(field "$o" '.service+.invoice')" = pendingpending ] || fail "new order is not waiting: $o"
TX="$(pay "$(field "$o" .address)" "$(field "$o" .amount)")"
until_ok 90 'payment not seen through the webhook' stored "$id" .reason confirming
[ "$(shop webhook-saved | jq -r '.result.delivery')" = received ] || fail 'real signed webhook delivery not recorded'
until_ok 60 'no confirmation count' is "$id" '.progress|tojson' '{"count":0,"required":2}'
[ "$(shop state "$id" | jq -r '.service+.invoice')" = pendingpending ] || fail 'active before confirmation'
[ "$(shop key "$LIMITED_KEY" | jq -r .connected)" = true ] || fail 'limited key cannot read invoices'
[ "$(shop wallet | jq -r .diagnostic)" = forbidden ] || fail 'wallet connection check did not identify missing permission'
[ "$(shop diagnostic-saved | jq -r '.result.connection')" = null ] || fail 'old readiness survived key change'
[ "$(shop diagnostic | jq -r '.connection+" "+.wallet')" = 'ok forbidden' ] || fail 'readiness did not separate wallet denial'
until_ok 90 'wallet denial not diagnosed' is "$id" '.counter_diagnostic' 'forbidden'
[ "$(shop state "$id" | jq -r '.service+" "+.invoice+" "+(.progress|tostring)')" = 'pending pending null' ] || fail 'wallet denial changed settlement or invented count'
[ "$(shop key "$KEY" | jq -r .connected)" = true ] || fail 'wallet key restoration failed'
[ "$(shop wallet | jq -r .readable)" = true ] || fail 'wallet connection check did not recognize read permission'
mine 1; until_ok 90 'first confirmation not shown' is "$id" '.progress|tojson' '{"count":1,"required":2}'
[ "$(shop state "$id" | jq -r .service)" = pending ] || fail 'active after one of two confirmations'
mine 1; until_ok 90 'settled payment did not activate the service' stored "$id" '.service+" "+.invoice+" "+(.transactions|tostring)' 'active paid 1'
until_ok 60 'completion count missing' is "$id" '.progress|tojson' '{"count":2,"required":2}'
[ "$(shop state "$id" | jq -r '.tx[0]')" = "$TX" ] || fail 'another transaction was recorded'
before="$(shop state "$id" | jq -r .expires)"
sent="$(deliveries)"; [ "$(jq 'length>0 and all(.status=="HttpSuccess")' <<<"$sent")" = true ] || fail 'a webhook was not accepted'
for d in $(jq -r '.[].id' <<<"$sent"); do api POST "/stores/$STORE/webhooks/$HOOK/deliveries/$d/redeliver" >/dev/null; done
repeated() { [ "$(deliveries | jq --argjson n "$(jq length <<<"$sent")" 'length>=2*$n and all(.status=="HttpSuccess")')" = true ]; }
until_ok 60 'webhooks were not repeated' repeated
is "$id" '.service+" "+(.transactions|tostring)+" "+.expires' "active 1 $before" || fail 'a repeated webhook changed the result'

echo '1b. One confirmation, including the completed receipt'
shop required 1 >/dev/null
o="$(shop order)"; id="$(field "$o" .attempt)"
pay "$(field "$o" .address)" "$(field "$o" .amount)" >/dev/null
until_ok 90 'one-confirmation invoice does not show zero' is "$id" '.progress|tojson' '{"count":0,"required":1}'
[ "$(shop database "$id" | jq -r .invoice)" = pending ] || fail 'paid before one confirmation'
mine 1; until_ok 90 'single confirmation did not activate service' stored "$id" '.service+" "+.invoice+" "+(.transactions|tostring)' 'active paid 1'
until_ok 60 'single confirmation missing from paid receipt' is "$id" '.progress|tojson' '{"count":1,"required":1}'
shop required 2 >/dev/null

echo '2. Part payment, then the rest'
o="$(shop order)"; id="$(field "$o" .attempt)"
pay "$(field "$o" .address)" "$(times "$(field "$o" .amount)" 0.4)" >/dev/null
until_ok 90 'part payment not seen' stored "$id" .reason partial
s="$(shop state "$id")"; pay "$(field "$s" .address)" "$(field "$s" .amount)" >/dev/null
until_ok 90 'rest not seen' stored "$id" .reason confirming
mine 2; until_ok 90 'two payments did not activate the service' stored "$id" '.service+" "+(.transactions|tostring)' 'active 1'

echo '3. Too much'
o="$(shop order)"; id="$(field "$o" .attempt)"
pay "$(field "$o" .address)" "$(times "$(field "$o" .amount)" 1.5)" >/dev/null
until_ok 90 'overpayment not seen' stored "$id" .reason confirming
mine 2; until_ok 90 'overpayment not recorded' stored "$id" '.service+" "+.reason+" "+(.paid|tostring)' 'active overpaid 99'

echo '4. Lost webhook: the scheduled check finds the payment'
hook() { api PUT "/stores/$STORE/webhooks/$HOOK" "{\"url\":\"http://shop/btcpay/webhook/test\",\"enabled\":$1,\"automaticRedelivery\":true,\"secret\":\"regtest-webhook-secret\",\"authorizedEvents\":{\"everything\":true}}" >/dev/null; }
hook false
o="$(shop order)"; id="$(field "$o" .attempt)"
pay "$(field "$o" .address)" "$(field "$o" .amount)" >/dev/null
until_ok 90 'BTCPay Server did not see the payment' provider Processing
mine 2; until_ok 90 'BTCPay Server did not settle' provider Settled
[ "$(shop database "$id" | jq -r .invoice)" = pending ] || fail 'paid without webhook or check'
swept() { shop sweep >/dev/null; [ "$(shop database "$id" | jq -r '.service+" "+(.transactions|tostring)')" = 'active 1' ]; }
until_ok 150 'the scheduled check did not record the payment' swept
hook true

echo '5. Expired, then paid too late'
s="$(api GET "/stores/$STORE" | jq -c '.invoiceExpiration=60')"; api PUT "/stores/$STORE" "$s" >/dev/null
o="$(shop order)"; id="$(field "$o" .attempt)"
until_ok 150 'did not expire' stored "$id" .state expired
pay "$(field "$o" .address)" "$(field "$o" .amount)" >/dev/null
until_ok 90 'late payment not seen' stored "$id" .reason late_confirming
mine 2; until_ok 90 'late payment not found' stored "$id" .reason paid_late
is "$id" '.service+" "+(.transactions|tostring)' 'pending 0' || fail 'late payment recorded by itself'
[ "$(shop again "$id" | jq -r .refused)" = true ] || fail 'a second checkout was opened on top of a late payment'
shop approve "$id" >/dev/null; is "$id" '.service+" "+(.transactions|tostring)' 'active 1' || fail 'approved late payment did not activate the service'
[ "$(shop errors | jq -r .count)" = 0 ] || fail "errors in the shop's log"
echo 'BTCPAY-SERVER-REGTEST-OK'
