<?php
declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrMoneroPay;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

final class ConfigPages
{
    private function authorize(): void
    {
        abort_unless(MoneroAccess::canConfigure(Auth::user())&&Schema::hasTable('paywarr_monero_config'),404);
    }

    private function network(Request $request): string
    {
        $network=$request->input('network','stagenet');
        abort_unless(is_string($network)&&in_array($network,['stagenet','mainnet'],true),404);
        return $network;
    }

    public function index(Request $request)
    {
        $this->authorize();
        $record=\App\Models\Gateway::where('extension','PaywarrMoneroPay')->first();
        return redirect()->to($record
            ? \App\Admin\Resources\GatewayResource::getUrl('edit',['record'=>$record],panel:'admin')
            : \App\Admin\Resources\GatewayResource::getUrl('create',panel:'admin'));
    }

    public function save(Request $request)
    {
        $this->authorize();
        $network=$this->network($request);
        $fields=$network==='stagenet'?[...ConfigPolicy::FIELDS,'RATE_DEMO_KEY']:ConfigPolicy::FIELDS;
        $input=[];
        foreach ($fields as $key) {
            if (!$request->has($key)) { continue; }
            $value=$request->input($key);
            if ($value!==null&&!is_string($value)||is_string($value)&&strlen($value)>512) {
                return $this->result($network,'Configuration not saved: invalid field.');
            }
            $input[$key]=$value??'';
        }
        try {
            ConfigStore::save($network,$input,(int)Auth::id());
            return $this->result($network,'Configuration saved. Test the saved connection before creating a payment.');
        } catch (\Throwable) {
            return $this->result($network,'Configuration not saved. Check endpoint security and wallet network.');
        }
    }

    public function test(Request $request)
    {
        $this->authorize();
        $network=$this->network($request);
        $status=GatewayForm::diagnostics($network);
        return redirect()->route('extensions.paywarr-moneropay.config',['network'=>$network])
            ->with('monero_config_status',$status);
    }

    private function result(string $network,string $message)
    {
        return redirect()->route('extensions.paywarr-moneropay.config',['network'=>$network])->with('monero_config_message',__($message));
    }
}
