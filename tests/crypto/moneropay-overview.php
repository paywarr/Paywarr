<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletRpc;
require_once __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/WalletRpc.php';
require_once __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/WalletOverview.php';

$overviewCheck=static function(bool $ok,string $label):void { if (!$ok) throw new RuntimeException($label); };
$overviewPrimary='5'.str_repeat('A',94);
$overviewBalance=['balance'=>21000000000,'unlocked_balance'=>8000000000,'blocks_to_unlock'=>8,'multisig_import_needed'=>false];
$overviewTransfer=['type'=>'in','amount'=>13000000000,'confirmations'=>2,'locked'=>true,'double_spend_seen'=>false,'height'=>999,
    'timestamp'=>1800000000,'txid'=>str_repeat('a',64),'unlock_time'=>0,'subaddr_index'=>['major'=>0,'minor'=>7]];
$overviewPool=array_replace($overviewTransfer,['type'=>'pool','height'=>0,'confirmations'=>0,'txid'=>str_repeat('b',64)]);
$overviewCalls=[];
$overviewAddress=$overviewPrimary;
$overviewTransfers=['in'=>[$overviewTransfer],'pool'=>[$overviewPool]];
$overviewDaemon=static fn()=>['height'=>1001,'target_height'=>1001,'nettype'=>'stagenet','synchronized'=>true,'offline'=>false,'status'=>'OK','untrusted'=>false];
$overviewWallet=new WalletRpc('stagenet',$overviewPrimary,static function($method,$params)use(&$overviewCalls,&$overviewAddress,&$overviewBalance,&$overviewTransfers){
    $overviewCalls[]=[$method,$params];
    return match($method){
        'get_height'=>['height'=>1001],
        'get_address'=>['address'=>$overviewAddress],
        'get_balance'=>$overviewBalance,
        'get_transfers'=>$overviewTransfers,
        default=>throw new RuntimeException('Unexpected RPC method'),
    };
},$overviewDaemon,str_repeat('c',64));
$snapshot=$overviewWallet->overview();
$overviewCheck($snapshot['network']==='stagenet'&&$snapshot['balance']==='0.021'&&$snapshot['unlocked']==='0.008'&&$snapshot['locked']==='0.013','exact wallet balance split');
$overviewCheck($snapshot['blocks_to_unlock']===8&&$snapshot['height']===1000,'height and remaining blocks');
$overviewCheck(count($snapshot['transfers'])===2,'incoming and pool entries missing');
$overviewCheck($snapshot['transfers'][0]['state']==='pool'&&$snapshot['transfers'][1]['state']==='locked','pool and locked states confused');
$overviewCheck(in_array(['get_balance',['all_accounts'=>true]],$overviewCalls,true),'not reading all accounts');
$overviewCheck(count(array_filter($overviewCalls,fn($c)=>$c[0]==='get_transfers'&&$c[1]['all_accounts']===true&&$c[1]['in']===true&&$c[1]['pool']===true))===1,'wrong transfer scope');
$overviewReject=static function(callable $fn,string $label):void { try { $fn(); } catch (RuntimeException) { return; } throw new RuntimeException($label); };
$overviewAddress='5'.str_repeat('B',94);
$overviewReject(fn()=>$overviewWallet->overview(),'wrong receiving wallet accepted');
$overviewAddress=$overviewPrimary;
$overviewBalance['unlocked_balance']=22000000000;
$overviewReject(fn()=>$overviewWallet->overview(),'inconsistent balance accepted');
$overviewBalance=['balance'=>1234567890123456,'unlocked_balance'=>1234567890123456,'blocks_to_unlock'=>0,'multisig_import_needed'=>false];
$overviewTransfers=[];
$snapshot=$overviewWallet->overview();
$overviewCheck($snapshot['balance']==='1234.567890123456'&&$snapshot['locked']==='0'&&$snapshot['transfers']===[],'large balance or empty history broken');
$overviewTransfers=['in'=>[array_replace($overviewTransfer,['double_spend_seen'=>true])]];
$overviewCheck($overviewWallet->overview()['transfers'][0]['state']==='review','double spend not flagged');
$overviewTransfers=['in'=>[array_replace($overviewTransfer,['amount'=>'13000000000'])]];
$overviewReject(fn()=>$overviewWallet->overview(),'malformed amount accepted');
echo "MoneroPay read-only wallet overview passed\n";
