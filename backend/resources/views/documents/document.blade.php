@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $address = collect([$agency->address_line1, $agency->address_line2, trim(($agency->city ?? '').' '.($agency->state ?? '').' '.($agency->postal_code ?? '')), $agency->country_code])->filter()->implode(', ');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }} {{ $number }}</title>
<style>
    @page { margin: 28mm 16mm 22mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1e293b; }
    header { position: fixed; top: -20mm; left: 0; right: 0; height: 16mm; }
    footer { position: fixed; bottom: -14mm; left: 0; right: 0; height: 10mm; font-size: 8px; color: #64748b; text-align: center; }
    .bar { height: 3px; background: {{ $brandColor }}; margin-bottom: 6px; }
    .agency-name { font-size: 15px; font-weight: bold; color: {{ $brandColor }}; }
    .muted { color: #64748b; }
    h1 { font-size: 18px; margin: 0 0 2px 0; color: #0f172a; }
    table { width: 100%; border-collapse: collapse; }
    .cols td { vertical-align: top; width: 50%; padding: 0; }
    .box { border: 1px solid #e2e8f0; border-radius: 4px; padding: 8px 10px; }
    .label { font-size: 8px; text-transform: uppercase; letter-spacing: .05em; color: #64748b; margin-bottom: 2px; }
    .items th { text-align: left; font-size: 8px; text-transform: uppercase; color: #64748b; border-bottom: 1px solid #cbd5e1; padding: 6px 4px; }
    .items td { padding: 6px 4px; border-bottom: 1px solid #f1f5f9; }
    .num { text-align: right; white-space: nowrap; }
    .totals td { padding: 3px 4px; }
    .grand td { font-weight: bold; font-size: 12px; border-top: 1px solid #0f172a; padding-top: 6px; }
    .notice { margin-top: 14px; padding: 8px 10px; background: #f8fafc; border-left: 3px solid {{ $brandColor }}; }
    .pre { white-space: pre-line; }
</style>
</head>
<body>
<header>
    <div class="bar"></div>
    <table><tr>
        <td>
            @if ($logo)<img src="{{ $logo }}" alt="" style="max-height: 12mm; max-width: 50mm;">@else<span class="agency-name">{{ $agency->name }}</span>@endif
        </td>
        <td class="num muted">{{ $title }} {{ $number }}</td>
    </tr></table>
</header>
<footer>
    {{ $agency->legal_name ?: $agency->name }}@if ($agency->registration_number) · Reg. no. {{ $agency->registration_number }}@endif
    @if ($agency->email) · {{ $agency->email }}@endif @if ($agency->phone) · {{ $agency->phone }}@endif
    · Generated {{ $generatedAt->format('j M Y, H:i') }} ({{ $generatedAt->getTimezone()->getName() }})
</footer>

<table class="cols"><tr>
    <td>
        <h1>{{ $title }}</h1>
        <div class="muted">No. {{ $number }} · {{ \Illuminate\Support\Carbon::parse($date)->format('j M Y') }}</div>
        @if ($type !== 'confirmation')<div class="muted">Booking {{ $booking->reference }}</div>@endif
    </td>
    <td class="num">
        <div class="agency-name">{{ $agency->name }}</div>
        @if ($address)<div class="muted">{{ $address }}</div>@endif
        @if ($agency->email)<div class="muted">{{ $agency->email }}</div>@endif
        @if ($agency->phone)<div class="muted">{{ $agency->phone }}</div>@endif
    </td>
</tr></table>

<table class="cols" style="margin-top: 14px;"><tr>
    <td style="padding-right: 6px;">
        <div class="box">
            <div class="label">Customer</div>
            <div><strong>{{ $booking->contact_name }}</strong></div>
            <div>{{ $booking->contact_email }}</div>
            @if ($booking->contact_phone)<div>{{ $booking->contact_phone }}</div>@endif
        </div>
    </td>
    <td style="padding-left: 6px;">
        <div class="box">
            <div class="label">Trip</div>
            <div><strong>{{ $booking->package_title ?? ucwords(str_replace('_', ' ', $booking->service_key)) }}</strong></div>
            @if ($booking->destination_text)<div>{{ $booking->destination_text }}</div>@endif
            <div>
                {{ $booking->travel_date ? $booking->travel_date->format('j M Y') : 'Dates to be confirmed' }}@if ($booking->return_date) – {{ $booking->return_date->format('j M Y') }}@endif
                · {{ $booking->adults }} adult(s)@if ($booking->children), {{ $booking->children }} child(ren)@endif @if ($booking->infants), {{ $booking->infants }} infant(s)@endif
            </div>
        </div>
    </td>
</tr></table>

@if (! empty($meta))
<table style="margin-top: 10px;">
    @foreach ($meta as $k => $v)
        <tr><td class="muted" style="width: 35%; padding: 2px 0;">{{ $k }}</td><td style="padding: 2px 0;">{{ $v }}</td></tr>
    @endforeach
</table>
@endif

@if ($type === 'confirmation')
    <div class="notice"><strong>{{ $agency->name }} has confirmed this booking.</strong></div>

    <div class="label" style="margin-top: 14px;">Travellers</div>
    <table class="items">
        <thead><tr><th>Name</th><th>Type</th></tr></thead>
        <tbody>
        @forelse ($travellers as $t)
            <tr><td>{{ $t['name'] }}@if ($t['lead']) <span class="muted">(lead traveller)</span>@endif</td><td>{{ $t['type'] }}</td></tr>
        @empty
            <tr><td colspan="2" class="muted">Traveller names have not been added yet.</td></tr>
        @endforelse
        </tbody>
    </table>

    <div class="label" style="margin-top: 14px;">Supplier references</div>
    <table class="items">
        <thead><tr><th>For</th><th>Reference</th><th>Note</th></tr></thead>
        <tbody>
        @forelse ($supplierReferences as $r)
            <tr><td>{{ $r['label'] }}</td><td><strong>{{ $r['reference'] }}</strong></td><td>{{ $r['note'] ?? '' }}</td></tr>
        @empty
            <tr><td colspan="3" class="muted">None recorded yet.</td></tr>
        @endforelse
        </tbody>
    </table>

    @if (! empty($itinerary))
        <div class="label" style="margin-top: 14px;">Itinerary</div>
        <table class="items">
            <tbody>
            @foreach ($itinerary as $d)
                <tr>
                    <td style="width: 12%; vertical-align: top;"><strong>Day {{ $d['day'] }}</strong></td>
                    <td>
                        <strong>{{ $d['title'] }}</strong>
                        @if ($d['description'])<div class="pre">{{ $d['description'] }}</div>@endif
                        @if ($d['meals'] || $d['accommodation'])<div class="muted">{{ collect([$d['meals'] ? 'Meals: '.(is_array($d['meals']) ? implode(', ', $d['meals']) : $d['meals']) : null, $d['accommodation'] ? 'Stay: '.$d['accommodation'] : null])->filter()->implode(' · ') }}</div>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <table class="totals" style="margin-top: 14px; width: 55%; margin-left: 45%;">
        <tr><td class="muted">Booking total</td><td class="num">{{ $currency }} {{ $fmt($totals['total']) }}</td></tr>
        <tr><td class="muted">Paid</td><td class="num">{{ $fmt($paid) }}</td></tr>
        @if ($refunded)<tr><td class="muted">Refunded</td><td class="num">{{ $fmt($refunded) }}</td></tr>@endif
        <tr class="grand"><td>Balance due</td><td class="num">{{ $currency }} {{ $fmt($outstanding) }}</td></tr>
    </table>
@else
<table class="items" style="margin-top: 14px;">
    <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount ({{ $currency }})</th></tr></thead>
    <tbody>
    @forelse ($items as $item)
        <tr><td>{{ $item['description'] }}</td><td class="num">{{ $item['quantity'] }}</td><td class="num">{{ $fmt($item['unit_price']) }}</td><td class="num">{{ $fmt($item['amount']) }}</td></tr>
    @empty
        <tr><td colspan="4" class="muted">No itemised lines.</td></tr>
    @endforelse
    </tbody>
</table>

<table class="totals" style="margin-top: 6px; width: 55%; margin-left: 45%;">
    @foreach (['subtotal' => 'Subtotal', 'taxes' => 'Taxes', 'fees' => 'Fees'] as $key => $label)
        @isset($totals[$key])<tr><td class="muted">{{ $label }}</td><td class="num">{{ $fmt($totals[$key]) }}</td></tr>@endisset
    @endforeach
    @if (isset($totals['discount']) && (float) $totals['discount'] > 0)<tr><td class="muted">Discount</td><td class="num">-{{ $fmt($totals['discount']) }}</td></tr>@endif
    <tr class="grand"><td>{{ $type === 'receipt' ? 'Amount paid' : 'Total' }}</td><td class="num">{{ $currency }} {{ $fmt($totals['total']) }}</td></tr>
    @isset($paid)
        <tr><td class="muted">Paid</td><td class="num">{{ $fmt($paid) }}</td></tr>
        @if ($refunded)<tr><td class="muted">Refunded</td><td class="num">{{ $fmt($refunded) }}</td></tr>@endif
        <tr><td><strong>Outstanding</strong></td><td class="num"><strong>{{ $currency }} {{ $fmt($outstanding) }}</strong></td></tr>
    @endisset
</table>
@endif

@if (! empty($payments))
    <div class="label" style="margin-top: 14px;">Payments received</div>
    <table class="items">
        <thead><tr><th>Date</th><th>Receipt</th><th>Method</th><th class="num">Amount ({{ $currency }})</th></tr></thead>
        <tbody>
        @foreach ($payments as $p)
            <tr><td>{{ $p['date'] }}</td><td>{{ $p['reference'] }}</td><td>{{ $p['method'] }}</td><td class="num">{{ $fmt($p['amount']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif

@if (! empty($bank))
    <div class="notice"><div class="label">How to pay by bank transfer</div><div class="pre">{{ $bank }}</div></div>
@endif
@if (! empty($notes))
    <div class="notice"><div class="label">Notes</div><div class="pre">{{ $notes }}</div></div>
@endif
@if (! empty($terms))
    <div style="margin-top: 14px;"><div class="label">Terms and conditions</div><div class="pre muted">{{ $terms }}</div></div>
@endif
@if (! empty($footnote))
    <p class="muted" style="margin-top: 14px;">{{ $footnote }}</p>
@endif
</body>
</html>
