<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\PaywarrCrypto;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

final class CryptoPages
{
    public static function canView($user): bool
    {
        return $user !== null && $user->hasPermission('admin.invoices.viewAny') &&
            $user->hasPermission('admin.invoice_transactions.viewAny');
    }

    public static function canConfigure($user): bool
    {
        return self::canView($user) && $user->hasPermission('admin.gateways.update');
    }

    public static function canApprove($user): bool
    {
        return self::canView($user) && $user->hasPermission('admin.invoices.update') &&
            $user->hasPermission('admin.invoice_transactions.create');
    }

    /** Link only existing native invoices that this staff member may view. */
    public static function invoiceLinks(array $ids): array
    {
        $user=Auth::user();
        if (!self::canView($user)||!$user->hasPermission('admin.invoices.view')) { return []; }
        $resource=\App\Admin\Resources\InvoiceResource::class;
        $pages=$resource::getPages();
        // Paymenter 1.5.9 has only EditInvoice; 1.6.1 adds ViewInvoice.
        // Never send read-only staff to an edit-only page.
        $page=isset($pages['view'])?'view':
            (isset($pages['edit'])&&$user->hasPermission('admin.invoices.update')?'edit':null);
        if ($page===null) { return []; }
        $links=[];
        foreach (Invoice::query()->whereIn('id',array_filter($ids))->get() as $invoice) {
            // Outside the Filament admin panel the policy checks ownership instead
            // of staff permissions. The destination independently enforces access.
            try {
                $links[$invoice->id]=$resource::getUrl($page,['record'=>$invoice],panel:'admin');
            } catch (\Symfony\Component\Routing\Exception\RouteNotFoundException) {
                // A missing native route must not break payment history.
                return [];
            }
        }
        return $links;
    }

    public function history()
    {
        $rows = DB::table('paywarr_crypto_attempts')->whereIn('invoice_id',
            Invoice::query()->where('user_id', Auth::id())->select('id'))
            ->orderByDesc('id')->limit(100)->get()->map(static function ($row) {
                $data = (array) $row;
                $data['observation'] = json_decode($data['observation_json'] ?? 'null', true);
                return PaymentHistory::forCustomer($data);
            })->all();
        return $this->page('history', __('Crypto payments'), ['rows' => $rows]);
    }

    public function admin()
    {
        $user = Auth::user();
        abort_unless(self::canView($user), 404);
        return $this->page('admin', __('Crypto administration'), [
            'rows' => GatewayRuntime::history(100),
            'canConfigure' => self::canConfigure($user),
            'canApprove' => self::canApprove($user),
        ]);
    }

    public function token(Request $request)
    {
        abort_unless(self::canConfigure(Auth::user()), 404);
        try {
            $token = $request->input('api_token');
            if (!is_string($token) || !preg_match('/\A[\x21-\x7e]{1,4096}\z/', $token)) {
                throw new \RuntimeException('Invalid token');
            }
            $gateway = GatewayRuntime::record();
            $gateway->settings()->updateOrCreate(['key' => 'api_token'], [
                'encrypted' => true, 'type' => 'string', 'value' => $token,
            ]);
            return $this->result('API token saved. Run the connection test before enabling checkout.');
        } catch (\Throwable) {
            return $this->result('Could not save API token. No token is shown.');
        }
    }

    public function test()
    {
        abort_unless(self::canConfigure(Auth::user()), 404);
        $ok = (new PaywarrCrypto())->testConfig();
        return $this->result($ok ? 'Bitcart store and invoice API reachable. Check wallet readiness separately.' : 'Bitcart connection failed.');
    }

    public function approve(Request $request)
    {
        abort_unless(self::canApprove(Auth::user()), 404);
        $order = $request->input('order');
        $transaction = $request->input('transaction');
        $fingerprint = $request->input('fingerprint');
        if ($request->input('confirm_chain') !== '1' || !is_string($order) || !is_string($transaction) ||
            strlen($order) > 128 || strlen($transaction) > 160 || !is_string($fingerprint) ||
            !preg_match('/\A[a-f0-9]{64}\z/', $fingerprint)) {
            return $this->result('Explicit chain verification is required.');
        }
        try {
            GatewayRuntime::approve($order, $transaction, (int) Auth::id(), $fingerprint);
            return $this->result('Payment recorded, or already recorded. Check the invoice.');
        } catch (\Throwable) {
            return $this->result('Payment not approved or outcome uncertain. Check the invoice before retrying.');
        }
    }

    private function result(string $message)
    {
        return redirect()->route('extensions.paywarr-crypto.admin')->with('crypto_message', __($message));
    }

    private function page(string $view, string $title, array $data)
    {
        return view('layouts.app', [
            'slot' => new HtmlString(view('paywarr-crypto::' . $view, $data)->render()),
            'title' => $title,
        ]);
    }
}
