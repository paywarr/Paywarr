<table class="w-full">
    <thead class="bg-background border border-neutral rounded-lg">
        <tr>
            <th scope="col"
                class="p-4 text-xs font-semibold tracking-wider text-left uppercase rounded-l-lg">
                {{ __('invoices.item') }}
            </th>
            <th scope="col" class="p-4 text-xs font-semibold tracking-wider text-left uppercase">
                {{ __('invoices.price') }}
            </th>
            <th scope="col" class="p-4 text-xs font-semibold tracking-wider text-left uppercase">
                {{ __('invoices.quantity') }}
            </th>
            <th scope="col"
                class="p-4 text-xs font-semibold tracking-wider text-left uppercase rounded-r-lg">
                {{ __('invoices.total') }}
            </th>
        </tr>
    </thead>
    <tbody>
        @foreach ($invoice->items as $item)
        <tr>
            <td class="p-4 font-normal whitespace-nowrap">
                @if(in_array($item->reference_type, ['App\Models\Service', 'App\Models\ServiceUpgrade']))
                <a href="{{ route('services.show', $item->reference_type == 'App\Models\Service' ? $item->reference_id : $item->reference->service_id) }}"
                    class="hover:underline underline-offset-2">{{ $item->description }}
                </a>
                @else
                {{ $item->description }}
                @endif
            </td>
            <td class="p-4 font-normal whitespace-nowrap text-base">{{ $item->formattedPrice }}
            </td>
            <td class="p-4 font-normal whitespace-nowrap">{{ $item->quantity }}</td>
            <td class="p-4 whitespace-nowrap font-semibold">{{ $item->formattedTotal }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
