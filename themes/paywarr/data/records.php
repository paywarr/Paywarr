<?php

// A service, an invoice or a ticket as a row of a list. "tone" is success, warning, inactive or info.
// In a view: $records = require base_path('themes/paywarr/data/records.php'); $row = $records['invoice']($invoice)
return [
    'service' => function ($service): array {
        $status = $service->cancellation && $service->status === 'active' ? 'cancellation_pending' : $service->status;
        $plan = $service->plan;
        $days = $service->expires_at ? max(0, (int) now()->startOfDay()->diffInDays($service->expires_at->copy()->startOfDay(), false)) : null;
        // How far the current period has run, for a quiet progress line; null when the plan does not repeat.
        $length = $plan && $plan->type === 'recurring' && $service->expires_at
            ? max(1, (int) $service->expires_at->copy()->sub($plan->billing_unit, $plan->billing_period)->diffInDays($service->expires_at))
            : null;

        return [
            'title' => $service->label,
            // The unpaid invoice of a service that waits for its payment.
            'pay' => in_array($service->status, ['pending', 'suspended'], true) && ($invoice = $service->invoices()->where('status', 'pending')->first()) ? route('invoices.show', $invoice) : null,
            'product' => $service->product_id,
            'url' => route('services.show', $service),
            'status' => __('services.statuses.' . $status),
            'tone' => ['active' => 'success', 'suspended' => 'inactive', 'cancelled' => 'inactive'][$status] ?? 'warning',
            'price' => $service->formattedPrice,
            'image' => $service->product->image ? Storage::url($service->product->image) : (require __DIR__ . '/picture.php')('art_product'),
            'period' => $plan->type === 'recurring' ? __('services.every_period', [
                'period' => $plan->billing_period > 1 ? $plan->billing_period : '',
                'unit' => trans_choice(__('services.billing_cycles.' . $plan->billing_unit), $plan->billing_period),
            ]) : '',
            'renews' => $service->expires_at && $service->expires_at > now() ? $service->expires_at->format('M d, Y') : null,
            'days' => $days,
            'length' => $length,
            'progress' => $length && $days !== null ? round(1 - min($days, $length) / $length, 3) : null,
        ];
    },
    'invoice' => fn ($invoice): array => [
        'title' => !$invoice->number && config('settings.invoice_proforma', false) ? __('invoices.proforma_invoice', ['id' => $invoice->id]) : __('invoices.invoice', ['id' => $invoice->number]),
        'url' => route('invoices.show', $invoice),
        'status' => ['paid' => __('invoices.paid'), 'pending' => __('invoices.payment_pending')][$invoice->status] ?? ucfirst($invoice->status),
        'tone' => ['paid' => 'success', 'pending' => 'warning'][$invoice->status] ?? 'inactive',
        'total' => (string) $invoice->formattedTotal,
        'date' => $invoice->created_at->format('d M Y'),
        'due' => $invoice->due_at?->format('d M Y'),
        'items' => $invoice->items->pluck('description')->all(),
    ],
    'ticket' => fn ($ticket): array => [
        'title' => $ticket->subject,
        'number' => $ticket->id,
        'url' => route('tickets.show', $ticket),
        'status' => ucfirst($ticket->status),
        'tone' => ['open' => 'success', 'closed' => 'inactive'][$ticket->status] ?? 'info',
        'department' => (string) $ticket->department,
        'activity' => $ticket->messages()->orderBy('created_at', 'desc')->first()?->created_at->diffForHumans(),
    ],
];
