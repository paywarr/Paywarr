<?php
declare(strict_types=1);
namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

final class InvoicePolicy
{
    public static function decimal(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/\A[0-9]{1,18}(?:\.[0-9]{1,18})?\z/', $value)) {
            return null;
        }
        $parts = explode('.', $value, 2);
        $whole = ltrim($parts[0], '0');
        $fraction = rtrim($parts[1] ?? '', '0');
        return ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : '.' . $fraction);
    }

    private static function equal(mixed $a, mixed $b, bool $positive = true): bool
    {
        $value = self::decimal($a);
        return $value !== null && (!$positive || $value !== '0') && $value === self::decimal($b);
    }

    public static function matches(array $attempt, array $remote): bool
    {
        foreach (['provider_id'=>'id','store_id'=>'storeId','currency'=>'currency'] as $local=>$external) {
            if (!is_string($attempt[$local] ?? null) || $attempt[$local] === '' ||
                ($remote[$external] ?? null) !== $attempt[$local]) {
                return false;
            }
        }
        return is_string($attempt['order_id'] ?? null) && $attempt['order_id'] !== '' &&
            ($remote['metadata']['orderId'] ?? null) === $attempt['order_id'] &&
            self::equal($attempt['price'] ?? null, $remote['amount'] ?? null);
    }

    /** Restrict initial checkout to native SegWit v0 Bitcoin addresses. */
    public static function address(string $address, string $environment): bool
    {
        // A private test chain (regtest) is as worthless as testnet; mainnet accepts nothing else.
        $hrp = match ($environment) { 'live'=>'bc', 'test'=>str_starts_with($address,'bcrt1')?'bcrt':'tb', default=>null };
        if ($hrp === null || strlen($address) > 90 || !str_starts_with($address, $hrp.'1') ||
            $address !== strtolower($address)) { return false; }
        $alphabet = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
        $data = [];
        foreach (str_split(substr($address, strlen($hrp)+1)) as $c) {
            $v = strpos($alphabet, $c);
            if ($v === false) { return false; }
            $data[] = $v;
        }
        if (!in_array(count($data), [39,59], true) || $data[0] !== 0 ||
            (count($data) === 59 && ($data[52] & 15) !== 0)) { return false; }
        $values = array_merge(array_map(static fn ($c)=>ord($c)>>5,str_split($hrp)),[0],
            array_map(static fn ($c)=>ord($c)&31,str_split($hrp)),$data);
        $chk=1;
        foreach ($values as $v) {
            $top=$chk>>25;
            $chk=(($chk&0x1ffffff)<<5)^$v;
            foreach ([0x3b6a57b2,0x26508e6d,0x1ea119fa,0x3d4233dd,0x2a1462b3] as $i=>$g) {
                if (($top>>$i)&1) { $chk^=$g; }
            }
        }
        return $chk===1;
    }

    /** BOLT11 for the configured network. The server's own node issued it, so only the prefix is checked here. */
    public static function bolt11(mixed $invoice,string $environment): bool
    {
        $prefix=match ($environment) { 'live'=>'lnbc(?!rt)', 'test'=>'ln(?:tbs?|bcrt)', default=>null };
        return $prefix!==null&&is_string($invoice)&&preg_match('/\A'.$prefix.'[0-9]+[munp]?1[a-z0-9]{50,2000}\z/',$invoice)===1;
    }

    /** Compare plain decimals as strings; never through floating point. */
    public static function compare(string $a,string $b): int
    {
        [$aw,$af]=array_pad(explode('.',self::decimal($a)??throw new \RuntimeException('Invalid amount'),2),2,'');
        [$bw,$bf]=array_pad(explode('.',self::decimal($b)??throw new \RuntimeException('Invalid amount'),2),2,'');
        return (strlen($aw)<=>strlen($bw))?:(strcmp($aw,$bw)<=>0)?:(strcmp(str_pad($af,18,'0'),str_pad($bf,18,'0'))<=>0);
    }

    /** BTC as whole millisatoshis, so sums are exact. */
    private static function msat(mixed $value): int
    {
        if (!is_string($value)||!preg_match('/\A(-?)([0-9]{1,8})(?:\.([0-9]{1,18}))?\z/',$value,$m)) {
            throw new \RuntimeException('Invalid BTC amount');
        }
        $fraction=rtrim($m[3]??'','0');
        if (strlen($fraction)>11) { throw new \RuntimeException('Invalid BTC precision'); }
        $units=(int)$m[2]*100_000_000_000+(int)str_pad($fraction,11,'0');
        return $m[1]==='-'?-$units:$units;
    }

    private static function btc(int $msat): string
    {
        return self::decimal(intdiv($msat,100_000_000_000).'.'.str_pad((string)($msat%100_000_000_000),11,'0',STR_PAD_LEFT));
    }

    /** @return array<string,array> Bitcoin on-chain is required; Lightning may accompany it. */
    private static function methods(array $methods,string $environment): array
    {
        $found=[];
        foreach ($methods as $m) {
            $id=is_array($m)?($m['paymentMethodId']??null):null;
            if (!in_array($id,['BTC-CHAIN','BTC-LN'],true)||isset($found[$id])||($m['currency']??null)!=='BTC'||
                self::msat($m['amount']??null)<=0) { throw new \RuntimeException('Unexpected payment method'); }
            $found[$id]=$m;
        }
        if (!isset($found['BTC-CHAIN'])||!is_string($found['BTC-CHAIN']['destination']??null)||
            !self::address($found['BTC-CHAIN']['destination'],$environment)||
            (isset($found['BTC-LN'])&&!self::bolt11($found['BTC-LN']['destination']??null,$environment))) {
            throw new \RuntimeException('Bitcoin address or quote does not match configured environment');
        }
        return $found;
    }

    /** The first address and amount, kept with the attempt and never replaced. */
    public static function pin(array $methods,string $environment,?bool $lightningAllowed=null): array
    {
        $found=self::methods($methods,$environment);
        if ($lightningAllowed===false&&isset($found['BTC-LN'])) { throw new \RuntimeException('Unexpected Lightning method'); }
        $pin=['address'=>$found['BTC-CHAIN']['destination'],'amount'=>self::decimal($found['BTC-CHAIN']['amount'])];
        if ($lightningAllowed!==null) { $pin['lightning_allowed']=$lightningAllowed; }
        return $pin;
    }

    /** What the customer can pay now. After a part payment BTCPay issues a new address for the rest. */
    private static function observe(array $attempt,array $methods): array
    {
        $found=self::methods($methods,$attempt['environment']);
        $chain=$found['BTC-CHAIN'];
        if (isset($attempt['pin_json'])) {
            $pin=json_decode($attempt['pin_json'],true);
            if (!is_array($pin)||!is_string($pin['amount']??null)||!is_string($pin['address']??null)) {
                throw new \RuntimeException('Invalid pinned quote');
            }
        } else { $pin=self::pin($methods,$attempt['environment']); }
        // Legacy attempts have no method flag; new attempts preserve the choice at creation.
        if (array_key_exists('lightning_allowed',$pin)&&(!is_bool($pin['lightning_allowed'])||
            (!$pin['lightning_allowed']&&isset($found['BTC-LN'])))) { throw new \RuntimeException('Unexpected Lightning method'); }
        $sum=0; $settled=true; $ids=[]; $chainTransactions=[]; $chainOnly=true; $identities=[]; $atPin=false; $onChain=false;
        foreach ($found as $id=>$m) {
            if (!is_array($m['payments']??null)) { throw new \RuntimeException('Invalid payments'); }
            foreach ($m['payments'] as $payment) {
                if (!is_array($payment)||!in_array($payment['status']??null,['Invalid','Processing','Settled'],true)) {
                    throw new \RuntimeException('Invalid payment');
                }
                if ($payment['status']==='Invalid') { continue; }
                $value=self::msat($payment['value']??null);
                if ($value<=0||!is_string($payment['id']??null)||!preg_match('/\A[a-zA-Z0-9:_-]{1,160}\z/',$payment['id'])||
                    in_array($payment['id'],$ids,true)) { throw new \RuntimeException('Invalid payment'); }
                // Match equivalent Bitcoin outpoints regardless of case, separator and leading zeroes.
                // Distinct outputs are distinct receipts, but references() claims the transaction only once.
                $identity=strtolower($payment['id']);
                if (preg_match('/\A([a-f0-9]{64})[:-]([0-9]+)\z/',$identity,$outpoint)) {
                    $identity=$outpoint[1].':'.(ltrim($outpoint[2],'0')?:'0');
                }
                if (isset($identities[$identity])) { throw new \RuntimeException('Duplicate payment'); }
                $identities[$identity]=true;
                if ($id==='BTC-CHAIN') {
                    if (!is_string($payment['destination']??null)||!self::address($payment['destination'],$attempt['environment'])) {
                        throw new \RuntimeException('Invalid payment address');
                    }
                    if (preg_match('/\A([a-fA-F0-9]{64})(?:[:-][0-9]+)?\z/',$payment['id'],$tx)) {
                        $chainTransactions[]=strtolower($tx[1]);
                    } else { $chainOnly=false; }
                    $onChain=true; $atPin=$atPin||$payment['destination']===$pin['address'];
                } else { $chainOnly=false; }
                $sum+=$value; $ids[]=$payment['id']; $settled=$settled&&$payment['status']==='Settled';
            }
        }
        if ($ids===[]&&$chain['destination']!==$pin['address']||$onChain&&!$atPin) { throw new \RuntimeException('Original address changed'); }
        // On-chain is rounded up to a whole satoshi and Lightning is not, so less than one may be missing.
        $due=min(array_map(static fn($m)=>self::msat($m['due']??null),$found));
        $required=self::msat($pin['amount'])-999;
        // Only offer the alternative before any receipt. The on-chain quote may round up by <1 satoshi.
        // Never invite a second Lightning payment or a mismatched provider quote after a partial payment.
        $lightning=null; $lightningAmount=null;
        if ($ids===[]&&isset($found['BTC-LN'])) {
            $lnDue=self::msat($found['BTC-LN']['due']??null);
            $chainDue=self::msat($chain['due']);
            if ($lnDue>0&&$lnDue===self::msat($found['BTC-LN']['amount'])&&
                $chainDue>=$lnDue&&$chainDue-$lnDue<=999) { $lightning=$found['BTC-LN']['destination']; $lightningAmount=self::btc($lnDue); }
        }
        return ['address'=>$chain['destination'],'lightning'=>$lightning,
            'due'=>self::btc(max(0,self::msat($chain['due']))),'paid'=>self::btc($sum),'excess'=>self::btc(max(0,-$due)),
            'payments'=>$ids,'chain_transactions'=>array_values(array_unique($chainTransactions)),'chain_only'=>$onChain&&$chainOnly,'settled'=>$settled&&$ids!==[],'full'=>$ids!==[]&&$due<=0&&$sum>=$required]
            +($lightningAmount===null?[]:['lightning_amount'=>$lightningAmount]);
    }

    public static function assess(array $attempt,array $remote,array $methods): array
    {
        $seen=[];
        $is=static function(string $state,string $reason) use(&$seen) { return ['state'=>$state,'reason'=>$reason]+$seen; };
        if (!self::matches($attempt,$remote)) { return $is('review','invoice_mismatch'); }
        $status=$remote['status']??null; $extra=$remote['additionalStatus']??null;
        if (!in_array($extra,['None','PaidLate','PaidPartial','PaidOver'],true)||
            !in_array($status,['New','Processing','Expired','Settled'],true)) { return $is('review','provider_exception'); }
        $open=in_array($status,['New','Processing'],true);
        if ($open&&$methods===[]) { return $is('pending','awaiting_payment'); }
        try { $seen=self::observe($attempt,$methods); } catch (\Throwable) { return $is('review','method_mismatch'); }
        if ($open) {
            // Provider envelope only: BTCPay requests the Lightning node to use this expiry.
            // No BOLT11 decoding, no new authority over settlement.
            if (($seen['lightning']??null)!==null) {
                $expiry=$remote['expirationTime']??null;
                if ($status==='New'&&is_int($expiry)&&$expiry>0) {
                    $seen['lightning_expires_at']=$expiry;
                } else {
                    $seen['lightning']=null;
                    unset($seen['lightning_amount']);
                }
            }
            return $is('pending',$seen['payments']===[]&&$status==='New'?'awaiting_payment':
                ($status==='New'&&!$seen['full']?'partial':'confirming'));
        }
        if ($status==='Expired') {
            if ($seen['payments']===[]) { return $is('expired','expired'); }
            if (!$seen['full']) { return $is('review','partial_expired'); }
            if (!$seen['settled']) { return $is('pending','late_confirming'); }
            $reason='paid_late';
        } else {
            if ($extra==='PaidPartial') { return $is('review','settlement_mismatch'); }
            $paid=self::decimal($remote['paidAmount']??null);
            if ($paid===null||self::compare($paid,$attempt['price'])<0) { return $is('review','settlement_mismatch'); }
            if (!$seen['full']||!$seen['settled']) { return $is('review','payment_mismatch'); }
            $reason=$extra==='PaidLate'?'paid_late':($seen['excess']!=='0'?'overpaid':'provider_settled');
        }
        $result=$is($attempt['environment']==='test'&&empty($attempt['invoice_id'])?'test_paid':'review_ready',$reason);
        // Display-only transaction references must not invalidate previously pinned approval evidence.
        $fingerprint=$result; unset($fingerprint['chain_transactions'],$fingerprint['chain_only']);
        $result['fingerprint']=hash('sha256',json_encode($fingerprint,JSON_THROW_ON_ERROR));
        return $result;
    }

    /** Only an on-time payment in full is recorded without a person looking at it. */
    public static function automatic(array $evidence): bool
    {
        return ($evidence['state']??null)==='review_ready'&&in_array($evidence['reason']??null,['provider_settled','overpaid'],true);
    }

    /** @return list<string> One claim per transaction or Lightning payment hash, shared by all crypto gateways. */
    public static function references(array $evidence): array
    {
        $found=[];
        foreach ($evidence['payments']??[] as $id) {
            if (!preg_match('/\A([a-fA-F0-9]{64})(?:[:-][0-9]+)?\z/',$id,$m)) { throw new \RuntimeException('Verified transaction required'); }
            $found[]=hash('sha256',strtolower($m[1]));
        }
        if ($found===[]) { throw new \RuntimeException('Verified transaction required'); }
        return array_values(array_unique($found));
    }
}
