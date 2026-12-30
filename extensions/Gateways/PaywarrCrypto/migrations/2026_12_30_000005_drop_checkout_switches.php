<?php
use App\Models\Gateway;
use Illuminate\Database\Migrations\Migration;

// The network chosen on the gateway now decides alone. A choice the old environment variables held back
// is turned off, so no shop starts taking payments because it was updated.
return new class extends Migration {
    public function up(): void {
        foreach (['PaywarrBTCPay'=>['PAYWARR_BTCPAY','mainnet'],'PaywarrMoneroPay'=>['PAYWARR_MONEROPAY','verified_auto']] as $extension=>[$name,$real]) {
            $live=getenv($name.'_LIVE_ENABLED')==='1'; $sandbox=getenv($name.'_SANDBOX_ENABLED')==='1';
            $held=array_merge($live&&!$sandbox?[]:[$real],$sandbox&&!$live?[]:['sandbox']);
            foreach (Gateway::query()->where('extension',$extension)->get() as $gateway) {
                $gateway->settings()->where('key','checkout_mode')->whereIn('value',$held)->update(['value'=>'disabled']);
            }
        }
    }
    public function down(): void {}
};
