#!/bin/ash
# A published image with this checkout's Paywarr files over the ones it ships, then its normal start.
set -eu
[ "${PAYWARR_OVERLAY:-}" = 1 ] && [ -d /pw-source/extensions/Servers/Paywarr ] || exit 2
cd /app
rm -rf extensions/Servers/Wizarr extensions_default/Servers/Wizarr themes/paywarr* themes_default/paywarr* public/paywarr public/paywarr-[!a]* public/paywarr-admin
for path in extensions/Servers/Paywarr extensions/Others/PaywarrStats extensions/Others/PaywarrSeasons extensions/Others/PaywarrThemeStudio extensions/Others/PaywarrConsole \
  extensions/Gateways/PaywarrCrypto extensions/Gateways/PaywarrBTCPay extensions/Gateways/PaywarrMoneroPay themes/paywarr public/paywarr public/paywarr-admin public/paywarr-console; do
  rm -rf "$path"
  mkdir -p "$(dirname "$path")"
  cp -r "/pw-source/$path" "$path"
  chown -R nginx:nginx "$path"
done
sh /pw-source/tools/build-theme-packs.sh /pw-source/theme-packs themes/paywarr /tmp/pw-packs
cp -R /tmp/pw-packs/themes/. themes/
cp -R /tmp/pw-packs/public/. public/
# The patches of docker/Dockerfile; each may run on an already patched Paymenter.
for patch in server-identity server-label dashboard-hook product-form config-options customer-theme auth-security open-plans gateway-options; do
  sh "/pw-source/tools/paymenter-$patch.sh" /app
done
php /pw-source/tools/paymenter-guided-gateway.php /app
php /pw-source/tools/paymenter-monero-form.php /app
exec /bin/ash /pw-source/docker/entrypoint.sh supervisord -n -c /etc/supervisord.conf
