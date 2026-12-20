<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrBTCPay;

use InvalidArgumentException;
use Paymenter\Extensions\Gateways\PaywarrCrypto\CheckoutPolicy;

/** Pure refund guard. No wallet access, provider writes or native ledger writes. */
final class RefundPolicy
{
    /** A native Paymenter amount (two decimal places), not a floating point quote. */
    private static function minor(string $amount): int
    {
        if (!preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/',$amount,$parts)) {
            throw new InvalidArgumentException('Invalid native refund amount');
        }
        return (int)$parts[1]*100+(int)str_pad($parts[2]??'',2,'0');
    }

    private static function money(int $minor): string
    {
        return intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);
    }

    /** Native recorded amounts only; reservations are checked separately before creating a claim. */
    public static function balance(string $original,string $refunded): array
    {
        $total=self::minor($original); $paidBack=self::minor($refunded);
        if ($total<=0||$paidBack>$total) { throw new InvalidArgumentException('Invalid native refund balance'); }
        return ['refunded'=>self::money($paidBack),'remaining'=>self::money($total-$paidBack)];
    }

    /**
     * Caller must hold the native transaction lock and calculate outstanding reservations from durable rows.
     * This policy cannot reserve funds by itself; it may not be used as a substitute for that lock.
     */
    public static function reserve(string $currency,string $original,string $refunded,string $pending,string $requested): array
    {
        $balance=self::balance($original,$refunded);
        $left=self::minor($balance['remaining']); $reserved=self::minor($pending); $amount=self::minor($requested);
        if ($amount<=0||$reserved>$left||$amount>$left-$reserved) {
            throw new InvalidArgumentException('Refund exceeds available balance');
        }
        // Reuse the supported Paymenter currency contract.
        return CheckoutPolicy::quote($currency,self::money($amount));
    }


    /**
     * Owner-approved original-rate share of the settled BTC principal; excess is a separate return.
     * Previous refunds must have used the same immutable basis and be reconciled before using this delta.
     * Round cumulative targets down in payout units so the last refund includes the remainder.
     */
    public static function proportional(string $originalFiat,string $previousFiat,string $requestedFiat,string $received,string $excess,string $method): string
    {
        $total=self::minor($originalFiat); $previous=self::minor($previousFiat); $request=self::minor($requestedFiat);
        if ($total<=0||$previous>$total||$request<=0||$request>$total-$previous) {
            throw new InvalidArgumentException('Refund exceeds original amount');
        }
        $gross=self::btcUnits($received,$method);
        $surplus=InvoicePolicy::decimal($excess)==='0'?0:self::btcUnits($excess,$method);
        if ($surplus>=$gross) { throw new InvalidArgumentException('Invalid refund principal'); }
        $step=$method==='BTC-CHAIN'?1000:1;
        $principal=intdiv($gross-$surplus,$step);
        $delta=self::share($principal,$previous+$request,$total)-self::share($principal,$previous,$total);
        if ($delta<=0) { throw new InvalidArgumentException('Refund below payout precision'); }
        $msat=$delta*$step;
        return InvoicePolicy::decimal(intdiv($msat,100_000_000_000).'.'.str_pad((string)($msat%100_000_000_000),11,'0',STR_PAD_LEFT))??throw new InvalidArgumentException('Invalid refund result');
    }

    /** floor(value*part/total) without overflowing the 64-bit intermediate product. */
    private static function share(int $value,int $part,int $total): int
    {
        $whole=intdiv($value,$total)*$part;
        $remainder=$value%$total;
        // The intermediate remainder never exceeds 3*total (bounded Paymenter minor units).
        $fraction=0; $carry=0;
        foreach (str_split(decbin($part)) as $bit) {
            $carry=2*$carry+($bit==='1'?$remainder:0);
            $fraction=2*$fraction+intdiv($carry,$total);
            $carry%=$total;
        }
        return $whole+$fraction;
    }

    private static function btcUnits(mixed $value,string $method): int
    {
        $precision=match ($method) { 'BTC-CHAIN'=>8,'BTC-LN'=>11,default=>throw new InvalidArgumentException('Unsupported payout method') };
        $decimal=InvoicePolicy::decimal($value);
        if ($decimal===null||InvoicePolicy::compare($decimal,'21000000')>0) {
            throw new InvalidArgumentException('Invalid payout amount');
        }
        [$whole,$fraction]=array_pad(explode('.',$decimal,2),2,'');
        if (strlen($fraction)>$precision) { throw new InvalidArgumentException('Invalid payout precision'); }
        $units=(int)$whole*100_000_000_000+(int)str_pad($fraction,11,'0');
        if ($units<=0) { throw new InvalidArgumentException('Empty payout amount'); }
        return $units;
    }

    /**
     * Classify authenticated provider data for a previously persisted, fixed-BTC manual claim.
     * completed_evidence is NOT authorization to write the native ledger or send money.
     * Durable identity/ownership, settlement, limits, and independent receipt review belong in runtime.
     */
    public static function assessClaim(string $claimId,string $expectedAmount,string $method,array $claim,array $payouts): string
    {
        try {
            $expected=self::btcUnits($expectedAmount,$method);
            if (!self::id($claimId)||($claim['id']??null)!==$claimId||($claim['currency']??null)!=='BTC'||
                self::btcUnits($claim['amount']??null,$method)!==$expected||
                ($claim['autoApproveClaims']??null)!==false||!is_bool($claim['archived']??null)||!array_is_list($payouts)) {
                return 'review';
            }
            $ids=[]; $claimed=0; $completed=0;
            foreach ($payouts as $payout) {
                if (!is_array($payout)||!self::id($payout['id']??null)||isset($ids[$payout['id']])||
                    ($payout['pullPaymentId']??null)!==$claimId) { return 'review'; }
                $ids[$payout['id']]=true;
                $state=$payout['state']??null;
                if ($state==='Cancelled') { continue; }
                if (!in_array($state,['AwaitingApproval','AwaitingPayment','InProgress','Completed'],true)||
                    ($payout['originalCurrency']??null)!=='BTC'||($payout['payoutCurrency']??null)!=='BTC'||
                    ($payout['payoutMethodId']??null)!==$method) { return 'review'; }
                $amount=self::btcUnits($payout['originalAmount']??null,$method);
                if ($amount>$expected-$claimed) { return 'review'; }
                $claimed+=$amount;
                if ($state==='Completed') {
                    // Initial evidence contract accepts exact BTC without deductions; other fee rules need validation.
                    $proof=$payout['paymentProof']??null;
                    if (self::btcUnits($payout['payoutAmount']??null,$method)!==$amount||
                        !is_array($proof)||!is_string($proof['id']??null)||trim($proof['id'])===''||strlen($proof['id'])>256) {
                        return 'review';
                    }
                    $completed+=$amount;
                }
            }
            if ($completed===$expected) { return 'completed_evidence'; }
            if ($claim['archived']) { return 'review'; }
            return $claimed===0?'awaiting_claim':'pending';
        } catch (InvalidArgumentException) {
            return 'review';
        }
    }

    private static function id(mixed $value): bool
    {
        return is_string($value)&&preg_match('/\A[A-Za-z0-9_-]{1,128}\z/',$value)===1;
    }
}
