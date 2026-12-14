<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;

final class SandboxPages
{
    public static function allowed($user): bool
    {
        return CryptoPages::canConfigure($user);
    }

    private function authorize(): int
    {
        abort_unless(self::allowed(Auth::user()), 404);
        abort_unless(Schema::hasTable('paywarr_crypto_sandbox'), 503);
        return (int) Auth::id();
    }

    public function index()
    {
        $actor = $this->authorize();
        return $this->page('sandbox', ['rows' => (new SandboxStore())->history($actor)]);
    }

    public function create(Request $request)
    {
        $actor = $this->authorize();
        $data = $request->validate([
            'price' => ['required', 'string', 'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/'],
            'currency' => ['required', 'string', 'in:DKK,EUR,USD,GBP,SEK,NOK,CHF,CAD,AUD'],
        ]);
        try {
            $reference = (new SandboxStore())->create($actor, $data['price'], $data['currency']);
        } catch (\InvalidArgumentException) {
            return redirect()->route('extensions.paywarr-crypto.sandbox')->with('sandbox_message', __('Invalid test amount.'));
        }
        return redirect()->route('extensions.paywarr-crypto.sandbox.show', ['reference' => $reference]);
    }

    public function show(string $reference)
    {
        $actor = $this->authorize();
        $row = (new SandboxStore())->find($actor, $reference);
        abort_if($row === null, 404);
        return $this->page('sandbox-checkout', ['payment' => $row, 'scenarios' => SandboxSimulation::SCENARIOS]);
    }

    public function simulate(Request $request, string $reference)
    {
        $actor = $this->authorize();
        abort_if((new SandboxStore())->find($actor, $reference) === null, 404);
        $data = $request->validate(['scenario' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(SandboxSimulation::SCENARIOS))]]);
        try {
            (new SandboxStore())->simulate($actor, $reference, $data['scenario']);
            $message = 'Test scenario simulated. No real payment was recorded.';
        } catch (\RuntimeException) {
            $message = 'Test payment changed or is already final. Create a new test payment.';
        }
        return redirect()->route('extensions.paywarr-crypto.sandbox.show', ['reference' => $reference])
            ->with('sandbox_message', __($message));
    }

    private function page(string $view, array $data)
    {
        return view('layouts.app', [
            'slot' => new HtmlString(view('paywarr-crypto::' . $view, $data)->render()),
            'title' => __('Crypto Sandbox'),
        ]);
    }
}
