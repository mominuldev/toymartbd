{{--
    Courier parcel label, rendered by mPDF (CourierLabelPdf) — one page per parcel, on the size
    chosen in Settings › Invoices, receipts & labels › Courier labels. Hind Siliguri with OpenType
    layout so a Bangla address keeps its conjuncts. Theme B token VALUES mirrored with their token
    names (PDF CSS cannot read custom properties). Numerals are Western in both languages
    (rule 36). The full phone and address are printed because the courier needs them; the
    endpoints require customers.view_pii (rule 20). The landmark always prints (rule 31).

    Before booking there is no consignment id: the barcode is our order number and the amount
    to collect is the order's due total. Once booked, the barcode is the courier's consignment
    id and the amount is the shipment's COD — both stored figures, never computed here (rule 1).

    @var list<array{order: \App\Domain\Ordering\Models\Order, shipment: \App\Domain\Fulfilment\Models\Shipment|null}> $labels
    @var string $locale
    @var array<string, string|bool|null> $settings
    @var bool $small
    @var string $shop
    @var string|null $hotline
--}}
@php
    $t = [
        'text' => '#0F172A',      // color/text/primary
        'muted' => '#475569',     // color/text/secondary
        'border' => '#0F172A',    // labels print black hairlines (thermal)
        'subtle' => '#EEF1F5',    // color/bg/subtle
    ];
    $tr = static fn (string $key, array $replace = []): string => (string) __('labels.'.$key, $replace, $locale);
    $money = static fn (\App\Support\Money $m): string => \App\Support\Locale\Formatter::money($m, $locale);
    $phone = static fn (?string $p): string => $p === null ? '' : (\App\Support\PhoneNumber::tryParse($p)?->national() ?? $p);
    $scale = $small ? 0.85 : 1.0;
    $pt = static fn (float $size): string => round($size * $scale, 1).'pt';
@endphp
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: hindsiliguri; color: {{ $t['text'] }}; font-size: {{ $pt(9) }}; line-height: 1.3; }
    table { width: 100%; border-collapse: collapse; }
    .cell { border: 0.8pt solid {{ $t['border'] }}; padding: {{ $small ? '1.6mm' : '2.5mm' }}; vertical-align: top; }
    .cap { color: {{ $t['muted'] }}; font-size: {{ $pt(7.5) }}; }
    .big { font-size: {{ $pt(13) }}; font-weight: bold; }
    .mono { font-family: dejavusansmono; font-size: {{ $pt(11) }}; font-weight: bold; }
    .cod { background: {{ $t['subtle'] }}; font-size: {{ $pt(16) }}; font-weight: bold; text-align: center; }
    .center { text-align: center; }
</style>
</head>
<body>
@foreach ($labels as $i => $label)
    @php
        $order = $label['order'];
        $shipment = $label['shipment'];
        $code = $shipment?->consignment_id ?? $order->number;
        $cod = $shipment !== null ? $shipment->cod_amount : $order->due_total;
        $count = $shipment !== null ? $shipment->item_count : (int) $order->items->sum('quantity');
        $place = collect([$order->shipping_area, $order->shipping_upazila, $order->shipping_district])->filter()->implode(', ');
        $note = $shipment?->note ?? $order->customer_note;
    @endphp
    @if ($i > 0)
        <pagebreak />
    @endif
    <div lang="{{ $locale }}">
    <table>
        <tr>
            <td class="cell" style="width: 58%">
                <div class="cap">{{ $tr('from') }}</div>
                <div style="font-weight: bold">{{ $shop }}</div>
                @if ($settings['show_hotline'] && $hotline)
                    <div class="cap">{{ $tr('hotline_value', ['phone' => $hotline]) }}</div>
                @endif
            </td>
            <td class="cell" style="width: 42%; text-align: right">
                @if ($shipment !== null)
                    <div class="big">{{ $shipment->provider->name }}</div>
                    <div class="cap">{{ $tr('booked') }}: {{ $shipment->booked_at ? \App\Support\Locale\Formatter::date($shipment->booked_at, $locale) : '' }}</div>
                @else
                    <div class="cap">{{ $tr('courier') }}</div>
                    <div style="font-weight: bold">{{ $tr('not_booked') }}</div>
                @endif
            </td>
        </tr>
        @if ($shipment !== null || $settings['show_order_barcode'])
            <tr>
                <td class="cell center" colspan="2">
                    <div class="cap">{{ $shipment !== null ? $tr('consignment') : $tr('order') }}</div>
                    <div><barcode code="{{ $code }}" type="C128B" size="{{ $small ? '0.75' : '0.9' }}" height="{{ $small ? '1.1' : '1.4' }}" /></div>
                    <div class="mono">{{ $code }}</div>
                    @if ($shipment?->tracking_code)
                        <div class="cap">{{ $tr('tracking') }}: <span class="mono" style="font-size: {{ $pt(9) }}">{{ $shipment->tracking_code }}</span></div>
                    @endif
                </td>
            </tr>
        @endif
        <tr>
            <td class="cell" colspan="2">
                <div class="cap">{{ $tr('to') }}</div>
                <div class="big">{{ $order->shipping_name }}</div>
                <div style="font-size: {{ $pt(11) }}; font-weight: bold">{{ $tr('phone') }}: {{ $phone($order->shipping_phone) }}@if ($order->shipping_alt_phone) · {{ $phone($order->shipping_alt_phone) }}@endif</div>
                <div>{{ $order->shipping_address }}</div>
                @if ($place !== '')
                    <div>{{ $place }}</div>
                @endif
                @if ($order->shipping_landmark)
                    <div><b>{{ $tr('landmark') }}:</b> {{ $order->shipping_landmark }}</div>
                @endif
            </td>
        </tr>
        <tr>
            <td class="cell cod" colspan="2">
                @if ($cod->isZero())
                    <span style="font-size: {{ $pt(12) }}">{{ $tr('prepaid') }}</span>
                @else
                    <div class="cap" style="font-weight: normal">{{ $tr('collect') }}</div>
                    {{ $money($cod) }}
                @endif
            </td>
        </tr>
        <tr>
            <td class="cell">
                <div class="cap">{{ $shipment !== null ? $tr('order').' · '.$tr('shipment') : $tr('order') }}</div>
                <div class="mono" style="font-size: {{ $pt(9) }}">{{ $order->number }}</div>
                @if ($shipment !== null)
                    <div class="mono" style="font-size: {{ $pt(9) }}">{{ $shipment->number }}</div>
                @endif
            </td>
            <td class="cell">
                <div>{{ $count === 1 ? $tr('item') : $tr('items', ['count' => $count]) }}</div>
                @if ($settings['show_weight'] && $shipment !== null)
                    <div>{{ $tr('weight') }}: {{ number_format($shipment->weight_grams) }} g</div>
                @endif
            </td>
        </tr>
        @if ($settings['show_items'])
            <tr>
                <td class="cell" colspan="2">
                    @foreach ($order->items as $item)
                        <div>{{ $item->quantity }} × {{ $locale === 'bn' ? ($item->product_name_bn ?? $item->product_name) : $item->product_name }}@if ($item->variant_name) · {{ $item->variant_name }}@endif</div>
                    @endforeach
                </td>
            </tr>
        @endif
        @if ($settings['show_note'] && $note)
            <tr>
                <td class="cell" colspan="2"><b>{{ $tr('note') }}:</b> {{ $note }}</td>
            </tr>
        @endif
    </table>
    </div>
@endforeach
</body>
</html>
