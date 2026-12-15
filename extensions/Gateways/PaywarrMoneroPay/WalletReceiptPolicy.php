<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

/** Pure verification contract. Inputs must come from an authenticated, synced, independently verified wallet.
 * Not a network client or authorization to credit a live invoice.
 */
final class WalletReceiptPolicy
{
    public static function matches(array $local,array $provider,array $wallet,int $chainHeight): bool
    {
        $amount=$local['atomic_amount']??null;
        $address=$local['address']??null;
        $created=$local['created_height']??null;
        $major=$local['account_index']??null;
        $minor=$local['address_index']??null;
        if (!is_int($amount)||$amount<=0||!is_string($address)||$address===''||
            !is_int($created)||$created<1||$chainHeight<=$created||
            !is_int($major)||$major<0||!is_int($minor)||$minor<1||
            !ReceiptPolicy::readyForReview($amount,$provider)) { return false; }
        $transfers=$wallet['transfers']??null;
        if (!is_array($transfers)||!array_is_list($transfers)||count($transfers)!==1||
            !is_array($transfers[0])) { return false; }
        $t=$transfers[0]; $height=$t['height']??null;
        return ($t['address']??null)===$address && ($t['amount']??null)===$amount &&
            ($t['amounts']??null)===[$amount] && ($t['type']??null)==='in' &&
            ($t['txid']??null)===$provider['transactions'][0]['tx_hash'] &&
            ($t['locked']??null)===false && ($t['double_spend_seen']??null)===false &&
            ($t['unlock_time']??null)===0 &&
            ($t['subaddr_index']['major']??null)===$major && ($t['subaddr_index']['minor']??null)===$minor &&
            is_int($height) && $height>$created && $height<=$chainHeight &&
            $chainHeight-$height+1>=10 &&
            is_int($t['confirmations']??null) && $t['confirmations']>=10;
    }
}
