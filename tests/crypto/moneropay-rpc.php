<?php
declare(strict_types=1);

use Paymenter\Extensions\Gateways\PaywarrMoneroPay\WalletRpc;

require __DIR__.'/../../extensions/Gateways/PaywarrMoneroPay/WalletRpc.php';

$rpcAddress='7'.str_repeat('A',94);
$rpcPrimary='5'.str_repeat('A',94);
$rpcHash=str_repeat('a',64);
$rpcHeight=101;
$rpcNet='stagenet';
$rpcSynced=true;
$rpcOwned=true;
$rpcCalls=[];
$rpcTransfer=['address'=>$rpcAddress,'amount'=>100,'amounts'=>[100],'confirmations'=>10,'locked'=>false,
    'double_spend_seen'=>false,'txid'=>$rpcHash,'type'=>'in','height'=>101,'unlock_time'=>0,
    'subaddr_index'=>['major'=>0,'minor'=>1]];
$rpcWallet=static function(string $method,array $params)use(&$rpcCalls,&$rpcHeight,&$rpcOwned,&$rpcNet,$rpcAddress,$rpcPrimary,&$rpcTransfer):array {
    $rpcCalls[]=$method;
    return match ($method) {
        'get_height'=>['height'=>$rpcHeight],
        'validate_address'=>['valid'=>true,'integrated'=>false,'subaddress'=>($params['address']===$rpcAddress),'nettype'=>$rpcNet],
        'get_address_index'=>['index'=>['major'=>0,'minor'=>1]],
        'get_address'=>['address'=>$rpcPrimary,'addresses'=>[['address'=>$rpcOwned?$rpcAddress:'wrong','address_index'=>1,'used'=>false]]],
        'get_transfers'=>['in'=>[$rpcTransfer]],
        default=>throw new RuntimeException('Unexpected wallet method'),
    };
};
$rpcDaemon=static function()use(&$rpcHeight,&$rpcSynced,&$rpcNet):array {
    return ['height'=>$rpcHeight,'target_height'=>$rpcHeight,'nettype'=>$rpcNet,'synchronized'=>$rpcSynced,'offline'=>false,'status'=>'OK','untrusted'=>false];
};
$rpc=new WalletRpc('stagenet',$rpcPrimary,$rpcWallet,$rpcDaemon);
$pin=$rpc->pin($rpcAddress,100);
if ($pin!==['address'=>$rpcAddress,'created_height'=>100,'account_index'=>0,'address_index'=>1]) { throw new RuntimeException('Wrong wallet pin'); }
$receipt=['complete'=>true,'amount'=>['expected'=>100,'covered'=>['total'=>100,'unlocked'=>100]],'transactions'=>[['amount'=>100,'confirmations'=>10,'locked'=>false,'double_spend_seen'=>false,'tx_hash'=>$rpcHash]]];
$rpcHeight=111;
if (!$rpc->verify($pin+['atomic_amount'=>100],$receipt)) { throw new RuntimeException('Correct wallet payment rejected'); }
$rpcOwned=false;
if ($rpc->verify($pin+['atomic_amount'=>100],$receipt)) { throw new RuntimeException('Foreign address accepted'); }
$rpcOwned=true; $rpcSynced=false;
if ($rpc->verify($pin+['atomic_amount'=>100],$receipt)) { throw new RuntimeException('Unsynced node accepted'); }
$rpcSynced=true; $rpcNet='mainnet';
if ($rpc->verify($pin+['atomic_amount'=>100],$receipt)) { throw new RuntimeException('Wrong network accepted'); }
$rpcNet='stagenet'; $rpcTransfer['amount']=101;
if ($rpc->verify($pin+['atomic_amount'=>100],$receipt)) { throw new RuntimeException('Wrong amount accepted'); }
foreach ($rpcCalls as $method) { if (!in_array($method,['get_height','validate_address','get_address_index','get_address','get_transfers'],true)) throw new RuntimeException('Unsafe RPC method'); }
echo "MoneroPay read-only RPC policy passed\n";
