<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use RuntimeException;

/** Wallet reporting only. Never used as invoice settlement evidence. */
final class WalletOverview
{
    public const HISTORY_BLOCKS=21600;
    public const HISTORY_LIMIT=50;

    private static function uint(mixed $value): int
    {
        if (!is_int($value)||$value<0) { throw new RuntimeException('Invalid wallet overview value'); }
        return $value;
    }

    private static function amount(int $atomic): string
    {
        $fraction=rtrim(str_pad((string)($atomic%1000000000000),12,'0',STR_PAD_LEFT),'0');
        return (string)intdiv($atomic,1000000000000).($fraction===''?'':'.'.$fraction);
    }

    public static function snapshot(string $network,int $height,array $balance,array $transfers): array
    {
        $total=self::uint($balance['balance']??null);
        $unlocked=self::uint($balance['unlocked_balance']??null);
        $blocks=self::uint($balance['blocks_to_unlock']??null);
        if ($unlocked>$total||($balance['multisig_import_needed']??false)!==false) {
            throw new RuntimeException('Wallet balance is not reliable');
        }
        $rows=[];
        foreach (['pool','in'] as $type) {
            $entries=$transfers[$type]??[];
            if (!is_array($entries)||!array_is_list($entries)) { throw new RuntimeException('Invalid transfer history'); }
            foreach ($entries as $entry) {
                if (!is_array($entry)||($entry['type']??null)!==$type||
                    !is_string($entry['txid']??null)||!preg_match('/\A[a-f0-9]{64}\z/',$entry['txid'])||
                    !is_bool($entry['double_spend_seen']??null)) { throw new RuntimeException('Invalid incoming transfer'); }
                $count=$type==='pool'?0:self::uint($entry['confirmations']??null);
                $locked=$entry['locked']??($type==='pool'?true:null);
                if (!is_bool($locked)) { throw new RuntimeException('Invalid transfer lock'); }
                $amount=self::uint($entry['amount']??null);
                $timestamp=self::uint($entry['timestamp']??null);
                $block=self::uint($entry['height']??null);
                $index=$entry['subaddr_index']??[];
                if (!is_array($index)) { throw new RuntimeException('Invalid receiving index'); }
                $account=self::uint($index['major']??null);
                $address=self::uint($index['minor']??null);
                $state=$entry['double_spend_seen']?'review':($type==='pool'?'pool':($locked?'locked':'unlocked'));
                $rows[]=['txid'=>$entry['txid'],'amount'=>self::amount($amount),'confirmations'=>$count,
                    'timestamp'=>$timestamp,'height'=>$block,'account'=>$account,'address_index'=>$address,'state'=>$state];
            }
        }
        usort($rows,static fn($a,$b)=>[($b['height']===0),$b['timestamp'],$b['height']]<=>
            [($a['height']===0),$a['timestamp'],$a['height']]);
        return ['network'=>$network,'height'=>$height,'balance'=>self::amount($total),
            'unlocked'=>self::amount($unlocked),'locked'=>self::amount($total-$unlocked),
            'blocks_to_unlock'=>$blocks,'history_blocks'=>self::HISTORY_BLOCKS,
            'transfers'=>array_slice($rows,0,self::HISTORY_LIMIT),'history_truncated'=>count($rows)>self::HISTORY_LIMIT];
    }
}
