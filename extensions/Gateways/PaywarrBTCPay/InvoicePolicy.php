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
        $hrp = match ($environment) { 'live'=>'bc', 'test'=>'tb', default=>null };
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

    public static function pin(array $methods, string $environment): array
    {
        if (count($methods)!==1 || !is_array($methods[0]??null)) {
            throw new \RuntimeException('Expected exactly one BTC on-chain method');
        }
        $m=$methods[0];
        if (($m['paymentMethodId']??null)!=='BTC-CHAIN'||($m['currency']??null)!=='BTC'||
            !is_string($m['destination']??null)||!self::address($m['destination'],$environment)||
            !self::equal($m['amount']??null,$m['amount']??null)) {
            throw new \RuntimeException('Bitcoin address or quote does not match configured environment');
        }
        return ['address'=>$m['destination'],'amount'=>self::decimal($m['amount'])];
    }

    public static function assess(array $attempt, array $remote, array $methods): array
    {
        $review=static fn(string $reason)=>['state'=>'review','reason'=>$reason];
        if (!self::matches($attempt,$remote)) { return $review('invoice_mismatch'); }
        if (($remote['additionalStatus']??null)!=='None') { return $review('provider_exception'); }
        if (in_array($remote['status']??null,['New','Processing'],true)) {
            return ['state'=>'pending','reason'=>'awaiting_payment'];
        }
        if (($remote['status']??null)!=='Settled'||!self::equal($attempt['price'],$remote['paidAmount']??null)) {
            return $review('settlement_mismatch');
        }
        try { $pin=self::pin($methods,$attempt['environment']); } catch (\Throwable) { return $review('method_mismatch'); }
        if (isset($attempt['pin_json']) && json_decode($attempt['pin_json'],true)!==$pin) {
            return $review('original_quote_changed');
        }
        $m=$methods[0]; $payments=$m['payments']??null;
        if (!self::equal('0',$m['due']??null,false)||!self::equal($pin['amount'],$m['totalPaid']??null)||
            !is_array($payments)||count($payments)!==1||!is_array($payments[0]??null)) { return $review('payment_mismatch'); }
        $payment=$payments[0];
        if (($payment['status']??null)!=='Settled'||($payment['destination']??null)!==$pin['address']||
            !self::equal($pin['amount'],$payment['value']??null)||
            !is_string($payment['id']??null)||!preg_match('/\A[a-zA-Z0-9:_-]{1,160}\z/',$payment['id'])) { return $review('payment_mismatch'); }
        $result=['state'=>$attempt['environment']==='test'?'test_paid':'review_ready','reason'=>'provider_settled',
            'address'=>$pin['address'],'amount'=>$pin['amount'],'payment_id'=>$payment['id']];
        $result['fingerprint']=hash('sha256',json_encode($result,JSON_THROW_ON_ERROR));
        return $result;
    }
}
