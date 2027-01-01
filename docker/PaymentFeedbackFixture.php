<?php

namespace Paymenter\Extensions\Gateways\PaymentFeedbackFixture;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Gateway;
use App\Models\Invoice;
use Illuminate\Validation\ValidationException;

// Installed only into the disposable smoke container. Never part of the image.
#[ExtensionMeta(name: 'Payment feedback fixture', description: 'Test-only native validation failure', version: '1.0.0', author: 'Paywarr', url: 'https://github.com/paywarr/Paywarr')]
final class PaymentFeedbackFixture extends Gateway
{
    public function getConfig($values=[]) { return []; }
    public function supportsBillingAgreements(): bool { return false; }
    public function cancelBillingAgreement($agreement): bool { return true; }
    public function canUseGateway($total,$currency,$type,$items=[]): bool { return $type==='invoice'; }
    public function testConfig() { return true; }
    public function pay(Invoice $invoice,$total)
    {
        throw ValidationException::withMessages(['selectedMethod'=>__('Payment could not be started. Contact support before retrying.')]);
    }
}
