<?php
declare(strict_types=1);

// One step of run.sh inside the shop: the arguments are in IT_ARGS, the answer is one RESULT line.
use App\Models\{Category, Gateway, Invoice, InvoiceTransaction, Order, Product, Role, Service, User};
use Illuminate\Support\Facades\{Auth, DB, Hash};
use Paymenter\Extensions\Gateways\PaywarrBTCPay\{CheckoutPages, Diagnostics, Runtime};

(static function () {
    $args=json_decode((string)getenv('IT_ARGS'),true); $step=array_shift($args);
    $user=User::query()->where('email','staff@example.com')->first();
    if ($user) { Auth::login($user); }
    $facts=static function(string $order): array {
        $row=Runtime::find($order); $seen=json_decode($row['observation_json']??'null',true)??[];
        $invoice=Invoice::query()->findOrFail($row['invoice_id']);
        $service=$invoice->items()->firstOrFail()->reference;
        return ['attempt'=>$order,'provider'=>$row['provider_id'],'state'=>$row['state'],'reason'=>$seen['reason']??null,'unavailable'=>!empty($seen['unavailable']),'revision'=>$row['revision'],'counter_diagnostic'=>$seen['confirmation_diagnostic']??null,'tx'=>$seen['chain_transactions']??[],
            'invoice'=>$invoice->status,'service'=>$service->status,'expires'=>(string)$service->expires_at,
            'transactions'=>InvoiceTransaction::query()->where('invoice_id',$invoice->id)->count(),
            'paid'=>(float)InvoiceTransaction::query()->where('invoice_id',$invoice->id)->sum('amount')];
    };
    // What the customer's page itself asks for, including its own check with BTCPay Server.
    $state=static function(string $order) use($facts): array {
        $now=(new CheckoutPages())->status($order)->getData(true);
        return $facts($order)+['phase'=>$now['phase'],'address'=>$now['payment']['address']??null,'amount'=>$now['payment']['amount']??null,
            'progress'=>$now['confirmation']['progress']??null];
    };
    $pay=static fn(Invoice $invoice)=>basename((string)\App\Helpers\ExtensionHelper::pay(Gateway::query()->where('extension','PaywarrBTCPay')->firstOrFail(),$invoice));
    $result=match ($step) {
        'setup'=>(static function() use($args) {
            $user=User::create(['first_name'=>'Test','last_name'=>'Staff','email'=>'staff@example.com','password'=>Hash::make(bin2hex(random_bytes(12)))]);
            $user->forceFill(['role_id'=>Role::query()->orderBy('id')->value('id'),'email_verified_at'=>now()])->save();
            $gateway=Gateway::create(['name'=>'Bitcoin','type'=>'gateway','extension'=>'PaywarrBTCPay','enabled'=>true]);
            foreach (['checkout_mode'=>'sandbox','test_url'=>'https://btcpay.test','test_store'=>$args[0],'test_api_key'=>$args[1],
                'test_webhook_secret'=>$args[2],'test_required_confirmations'=>'2'] as $key=>$value) {
                $gateway->settings()->create(['key'=>$key,'value'=>$value,'encrypted'=>in_array($key,['test_api_key','test_webhook_secret'],true)]);
            }
            return ['connected'=>Runtime::client($gateway->fresh(),'test')->check()];
        })(),
        'order'=>(static function() use($user,$pay,$state) {
            $slug='regtest-'.bin2hex(random_bytes(4));
            $category=Category::create(['name'=>$slug,'slug'=>$slug,'description'=>'']);
            $product=Product::create(['name'=>$slug,'slug'=>$slug,'description'=>'','category_id'=>$category->id]);
            $plan=$product->plans()->create(['name'=>'Month','type'=>'recurring','billing_period'=>1,'billing_unit'=>'month']);
            $order=Order::create(['user_id'=>$user->id,'currency_code'=>'USD']);
            $service=Service::create(['order_id'=>$order->id,'product_id'=>$product->id,'plan_id'=>$plan->id,'user_id'=>$user->id,
                'currency_code'=>'USD','quantity'=>1,'price'=>'99.00','status'=>Service::STATUS_PENDING]);
            $invoice=new Invoice(['user_id'=>$user->id,'currency_code'=>'USD','status'=>'pending','due_at'=>now()->addDay()]);
            $invoice->send_create_email=false; $invoice->save();
            $invoice->items()->create(['price'=>'99.00','quantity'=>1,'description'=>'Regtest','reference_type'=>Service::class,'reference_id'=>$service->id]);
            return $state($pay($invoice->fresh()));
        })(),
        'key'=>(static function() use($args) {
            $gateway=Gateway::query()->where('extension','PaywarrBTCPay')->firstOrFail();
            $gateway->settings()->updateOrCreate(['key'=>'test_api_key'],['value'=>$args[0],'encrypted'=>true]);
            return ['connected'=>Runtime::client($gateway->fresh(),'test')->check()];
        })(),
        'diagnostic'=>Diagnostics::check(Runtime::record(),'test'),
        'diagnostic-saved'=>Diagnostics::last(Runtime::record(),'test','connection'),
        'webhook-saved'=>Diagnostics::last(Runtime::record(),'test','webhook'),
        'wallet'=>(static function() {
            try { return ['readable'=>Runtime::client(Runtime::record(),'test')->checkWallet()]; }
            catch (\Throwable $error) { return ['readable'=>false,'diagnostic'=>\Paymenter\Extensions\Gateways\PaywarrBTCPay\GreenfieldClient::diagnostic($error)]; }
        })(),
        'required'=>(static function() use($args) {
            Runtime::record()->settings()->updateOrCreate(['key'=>'test_required_confirmations'],['value'=>$args[0],'encrypted'=>false]);
            return ['done'=>true];
        })(),
        'state'=>$state($args[0]),
        'database'=>$facts($args[0]),
        'sweep'=>(static function() { \Illuminate\Support\Facades\Artisan::call('paywarr:btcpay-sweep'); return ['done'=>true]; })(),
        'again'=>(static function() use($args,$pay) {
            try { $pay(Invoice::query()->findOrFail(Runtime::find($args[0])['invoice_id'])); return ['refused'=>false]; }
            catch (\Illuminate\Validation\ValidationException) { return ['refused'=>true]; }
        })(),
        'approve'=>(static function() use($args,$user) {
            Runtime::approve($args[0],json_decode(Runtime::find($args[0])['observation_json'],true)['fingerprint'],(int)$user->id); return ['done'=>true];
        })(),
        'errors'=>['count'=>array_sum(array_map(static fn($f)=>preg_match_all('/production\.(ERROR|CRITICAL|ALERT|EMERGENCY)/',(string)file_get_contents($f)),glob(storage_path('logs/*.log'))?:[]))],
    };
    echo 'RESULT '.json_encode($result,JSON_THROW_ON_ERROR)."\n";
})();
