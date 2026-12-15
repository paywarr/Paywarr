<?php
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\GatewayForm;
use Paymenter\Extensions\Gateways\PaywarrMoneroPay\ConfigStore;

$nativeForm=GatewayForm::fill(['settings'=>['checkout_mode'=>'disabled']]);
checkCrypto($nativeForm['settings']['stage_url']==='http://moneropay-stagenet:5000','existing saved configuration not shown in native form');
checkCrypto($nativeForm['settings']['stage_password']===''&&$nativeForm['settings']['stage_rpc_password']===''&&$nativeForm['settings']['stage_rate_demo_key']==='','saved secrets leaked into native form');
checkCrypto($nativeForm['settings']['live_url']==='','stagenet endpoint leaked to mainnet');
$nativeForm['settings']['stage_url']='https://native-stage.example';
$nativeForm['settings']['stage_password']='native-secret';
$nativeForm['settings']['checkout_mode']='disabled';
GatewayForm::saveSettings($nativeForm['settings'],(int)$user->id);
checkCrypto(ConfigStore::values('stagenet')['URL']==='https://native-stage.example','native settings not saved');
checkCrypto(ConfigStore::values('stagenet')['PASSWORD']==='native-secret','native password not saved');
checkCrypto(ConfigStore::values('stagenet')['RPC_PASSWORD']==='fixture-rpc-secret','blank native password erased existing secret');
$payload=DB::table('paywarr_monero_config')->where('network','stagenet')->value('payload');
checkCrypto(!str_contains($payload,'native-secret'),'native password persisted in plaintext');
$nativeForm['settings']['stage_url']='https://should-rollback.example';
$nativeForm['settings']['live_url']='http://moneropay-stagenet:5000';
rejectsCrypto(fn()=>GatewayForm::saveSettings($nativeForm['settings'],(int)$user->id),'native settings allowed invalid mainnet URL');
checkCrypto(ConfigStore::values('stagenet')['URL']==='https://native-stage.example','partial native settings persisted after validation error');
checkCrypto(GatewayForm::fill([])['settings']['stage_password']==='','native form leaked rotated secret');
echo "MONEROPAY-NATIVE-FORM-INTEGRATION-OK\n";
