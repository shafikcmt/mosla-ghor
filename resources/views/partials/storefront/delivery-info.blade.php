{{-- Delivery charge, time and any free-delivery offer near the price (Admin → ডেলিভারি সেটিং). --}}
@php $diZones = \App\Support\StoreSettings::on('product_delivery_info') ? \App\Models\DeliveryZone::active()->orderBy('sort_order')->orderBy('zone_name')->get() : collect(); @endphp
@if($diZones->isNotEmpty())
@php
    $diSettings = \App\Models\DeliverySetting::current();
    $diFree = $diZones->mapWithKeys(fn ($z) => [$z->id => $z->freeDeliveryFrom($diSettings)]);
    $diSame = $diFree->unique()->count() === 1 ? $diFree->first() : null;
@endphp
<div id="pd-delivery" class="mt-4 rounded-xl border border-green-100 bg-[#f0faf4] px-4 py-3 text-sm text-gray-700">
    <p class="font-semibold text-[#14532d] mb-1">🚚 ডেলিভারি চার্জ</p>
    @foreach($diZones as $z)
    <p>{{ $z->zone_name }}: <b>৳{{ number_format($z->delivery_charge, 0) }}</b>@if($z->deliveryTimeText())<span class="text-gray-500"> · {{ $z->deliveryTimeText() }}</span>@endif
        @if($diSame === null && $diFree[$z->id] !== null)<span class="text-green-700 font-semibold"> · ৳{{ number_format($diFree[$z->id], 0) }}+ ফ্রি</span>@endif</p>
    @endforeach
    @if(($diMin = (float) \App\Models\PriceSetting::current()->minimum_order_amount) > 0)<p class="mt-1 text-gray-600">ন্যূনতম অর্ডার: <b>৳{{ number_format($diMin, 0) }}</b> (ডেলিভারিসহ মোট)</p>@endif
    @if($diSame !== null)<p class="mt-1 text-green-700 font-semibold">৳{{ number_format($diSame, 0) }}+ অর্ডারে ফ্রি ডেলিভারি</p>@endif
</div>
@endif
