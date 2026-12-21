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
\Illuminate\Support\Facades\Auth::login($nativeAdmin);
$liveGateway=GatewayForm::persist($liveGateway,['name'=>'Monero native edited','extension'=>'PaywarrMoneroPay','settings'=>$nativeForm['settings']]);
checkCrypto($liveGateway->name==='Monero native edited'&&$liveGateway->settings()->where('key','checkout_mode')->value('value')==='disabled','native edit did not save gateway settings');
checkCrypto($liveGateway->settings()->whereIn('key',['stage_password','stage_rpc_password','stage_url','live_url'])->count()===0,'native extension settings contain raw provider fields');
$components=GatewayForm::components();
checkCrypto(count($components)===3&&$components[0]->getName()==='settings.checkout_mode','native form does not render the checkout and network sections');
checkCrypto(!$components[1]->isCollapsible()&&!$components[2]->isCollapsible(),'Monero network configuration must remain expanded');
\Illuminate\Support\Facades\Auth::login($user);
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
