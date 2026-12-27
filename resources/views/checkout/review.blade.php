@extends('storefront.layout')
@section('title', 'অর্ডার রিভিউ')
@php /* Meta Pixel: split per vendor server-side */ \App\Support\MetaPixel::initiateCheckout($items); \App\Support\Gtm::beginCheckout($items); @endphp

@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">

    @include('partials.marketing.admin-not-tracked')
    @include('checkout.partials.steps', ['active' => 'review'])

    @if(session('error'))
    <div class="mb-4 bg-red-50 border border-red-200 rounded-xl px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>
    @endif
    @if(session('success'))
    <div class="mb-4 bg-green-50 border border-green-200 rounded-xl px-4 py-3 text-sm text-green-700">{{ session('success') }}</div>
    @endif

    {{-- Ordering needs no account; signing in is only a shortcut for returning customers. --}}
    @guest
    @if(\App\Support\AuthSettings::customerLoginPossible())
    <p class="text-xs text-gray-500 mb-3 text-center">অর্ডার করতে অ্যাকাউন্ট লাগবে না। আগে থেকে অ্যাকাউন্ট থাকলে
        <a href="{{ \App\Support\AuthSettings::loginUrl('/checkout/review') }}" class="text-[#14532d] font-semibold underline">লগইন করুন</a>।</p>
    @endif
    @endguest

    @php
        // Tell a too-small order early, not after the whole form. Until a zone is chosen, use the
        // dearest zone so nobody is warned who might still qualify.
        $rvDelivery  = $charge['delivery_charge'] ?? (float) $activeZones->max('delivery_charge');
        $rvShortfall = $minimumOrder > 0 ? \App\Services\CheckoutService::minimumShortfall($subtotal, $rvDelivery) : 0;
    @endphp
    <div id="rv-minimum" class="mb-4 bg-amber-50 border border-amber-300 rounded-xl px-4 py-3 text-sm text-amber-900" @if($rvShortfall <= 0) style="display:none" @endif>
        <p class="font-semibold">ডেলিভারিসহ মোট কমপক্ষে ৳{{ number_format($minimumOrder, 0) }} হলে অর্ডার নেওয়া যাবে।</p>
        <p class="mt-0.5">আর ৳<b id="rv-shortfall">{{ number_format(ceil($rvShortfall), 0) }}</b>-এর পণ্য যোগ করুন।
            <a href="/#products" class="underline font-bold text-[#14532d]">আরও পণ্য যোগ করুন →</a></p>
    </div>

    {{-- ── Delivery address ─────────────────────────────────────────── --}}
    <div id="addr-section" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 mb-4">
        <h2 class="text-base font-bold text-[#14532d] mb-3">ডেলিভারি ঠিকানা</h2>

        @if($address)
            {{-- Saved-address summary card (no form unless the customer asks) --}}
            <div class="border border-green-100 bg-green-50/40 rounded-xl p-4 text-sm">
                <p class="font-bold text-gray-800">{{ $address->name }} <span class="font-normal text-gray-500">· {{ $address->phone }}</span></p>
                <p class="text-gray-600 mt-1">{{ $address->full_address }}</p>
                <p class="text-gray-500 text-xs mt-0.5">{{ $address->placeLine() }}</p>
            </div>

            {{-- Card actions --}}
            <div class="flex flex-wrap gap-2 mt-3">
                @if($charge)
                <a href="{{ route('checkout.payment') }}"
                   class="flex-1 min-w-[160px] text-center bg-[#14532d] hover:bg-[#166534] text-white text-sm font-semibold py-2.5 rounded-xl transition-colors">
                    এই ঠিকানায় ডেলিভারি দিন
                </a>
                @endif
                <button type="button" onclick="msToggle('addr-change')"
                        class="flex-1 min-w-[120px] text-center border border-[#14532d] text-[#14532d] text-sm font-semibold py-2.5 rounded-xl hover:bg-green-50 transition-colors">
                    ঠিকানা পরিবর্তন
                </button>
                <button type="button" onclick="msAddrNew()"
                        class="flex-1 min-w-[120px] text-center border border-gray-300 text-gray-600 text-sm font-semibold py-2.5 rounded-xl hover:bg-gray-50 transition-colors">
                    নতুন ঠিকানা যোগ করুন
                </button>
            </div>

            {{-- Saved-address list (hidden until "ঠিকানা পরিবর্তন") --}}
            <div id="addr-change" class="hidden mt-4 space-y-3">
                @auth
                    @foreach($savedAddresses as $sa)
                    <div class="flex items-center justify-between border rounded-xl px-4 py-3 text-sm {{ $sa->id === $address->id ? 'border-[#14532d] bg-green-50/40' : 'border-gray-200' }}">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-800 truncate">{{ $sa->name }} · {{ $sa->phone }}
                                @if($sa->is_default)<span class="text-[10px] bg-[#14532d] text-white px-1.5 py-0.5 rounded-full ml-1">ডিফল্ট</span>@endif
                            </p>
                            <p class="text-gray-500 text-xs truncate">{{ $sa->full_address }} — {{ $sa->placeLine() }}</p>
                            @unless($sa->isCheckoutReady())<p class="text-amber-600 text-[11px] mt-0.5">⚠ ডেলিভারি এলাকা সেট করা নেই</p>@endunless
                        </div>
                        @if($sa->id === $address->id)
                            <span class="shrink-0 ml-3 text-xs text-[#14532d] font-semibold">✓ নির্বাচিত</span>
                        @elseif($sa->isCheckoutReady())
                        <form action="{{ route('checkout.address.select', $sa->id) }}" method="POST" class="shrink-0 ml-3">
                            @csrf
                            <button class="text-xs bg-[#14532d] text-white px-3 py-1.5 rounded-lg">নির্বাচন</button>
                        </form>
                        @endif
                    </div>
                    @endforeach
                @endauth
                <button type="button" onclick="msAddrNew()" class="text-sm text-[#14532d] font-semibold">+ নতুন ঠিকানা যোগ করুন</button>
            </div>

            {{-- New-address form (sibling → can open from the card or the change panel) --}}
            <div id="addr-new" class="hidden mt-3 border-t border-gray-100 pt-4">
                @include('checkout.partials.address-form')
            </div>
        @else
            {{-- No usable address → show the form directly --}}
            <p class="text-sm text-gray-500 mb-3">ডেলিভারির জন্য আপনার ঠিকানা দিন।</p>
            @include('checkout.partials.address-form')
        @endif
    </div>

    {{-- ── Products ─────────────────────────────────────────────────── --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 mb-4">
        <h2 class="text-base font-bold text-[#14532d] mb-3">পণ্য ({{ count($items) }})</h2>
        <div class="divide-y divide-gray-50">
            @foreach($items as $item)
            <div class="flex items-center gap-3 py-3">
                <div class="w-14 h-14 rounded-lg bg-gray-50 border border-gray-100 shrink-0 overflow-hidden">
                    @if(!empty($item['image']))
                    <img src="{{ asset($item['image']) }}" alt="" class="w-full h-full object-cover">
                    @endif
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-gray-800 truncate">{{ $item['product_name'] }}</p>
                    <p class="text-xs text-gray-400">{{ $item['label'] ?? '' }}@if(($item['qty'] ?? 1) > 1) × {{ $item['qty'] }}@endif{{ !empty($item['variant_name']) ? ' · '.$item['variant_name'] : '' }}</p>
                </div>
                <div class="text-sm font-bold text-[#14532d] shrink-0">৳{{ number_format($item['line_total'], 0) }}</div>
            </div>
            @endforeach
        </div>
    </div>

    {{-- ── Price details ────────────────────────────────────────────── --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 mb-4 text-sm">
        <h2 class="text-base font-bold text-[#14532d] mb-3">মূল্য বিবরণ</h2>
        <div class="space-y-1.5 text-gray-600">
            <div class="flex justify-between"><span>পণ্যের মূল্য</span><span>৳{{ number_format($subtotal, 0) }}</span></div>
            @if($packagingCost > 0)
            <div class="flex justify-between"><span>প্যাকেজিং</span><span>৳{{ number_format($packagingCost, 0) }}</span></div>
            @endif
            <div class="flex justify-between">
                <span>ডেলিভারি চার্জ</span>
                <span id="rv-delivery">{{ $charge ? ($charge['delivery_charge'] > 0 ? '৳'.number_format($charge['delivery_charge'], 0) : 'ফ্রি') : 'জোন বেছে নিলে দেখাবে' }}</span>
            </div>
            <div class="border-t border-gray-100 pt-2 flex justify-between font-bold text-gray-800 text-base">
                <span>মোট</span>
                <span id="rv-total">{{ $charge ? '৳'.number_format($subtotal + $packaging + $charge['delivery_charge'], 0) : '—' }}</span>
            </div>
        </div>
    </div>

    {{-- ── Continue ─────────────────────────────────────────────────── --}}
    @if($address && $charge)
    <a href="{{ route('checkout.payment') }}"
       class="block w-full text-center bg-[#14532d] hover:bg-[#166534] text-white font-bold py-3.5 rounded-xl transition-colors shadow">
        এগিয়ে যান →
    </a>
    @else
    <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-sm text-amber-800 text-center">
        উপরের ফর্মে ঠিকানা দিয়ে “এগিয়ে যান” চাপুন।
    </div>
    @endif

    <a href="/#combo-builder" class="block text-center text-sm text-gray-400 hover:text-gray-600 mt-3">← কার্টে ফিরে যান</a>
</div>
@endsection

@section('scripts')
<script>
const BD_DIVISIONS = @json($askRegion ? $bdDivisions : []);
const BD_DISTRICTS = @json($askRegion ? $bdDistricts : []);
const RV = { subtotal: {{ (float) $subtotal }}, packaging: {{ (float) $packagingCost }}, minimum: {{ $minimumOrder }} };
const CHECKOUT_ZONES = @json($zonesForJs);
@php
    $oldAddr = [
        'division' => old('bd_division_id'),
        'district' => old('bd_district_id'),
        'zone'     => old('delivery_zone_id'),
        'location' => old('delivery_location_id'),
    ];
@endphp
const OLD_ADDR = @json($oldAddr);

// Simple show/hide toggle (no Alpine dependency on this page)
function msToggle(id) {
    const el = document.getElementById(id);
    if (el) el.classList.toggle('hidden');
}

// Reveal the new-address form (from the card or the change panel) and scroll to it.
function msAddrNew() {
    const el = document.getElementById('addr-new');
    if (el) { el.classList.remove('hidden'); el.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
}

(function () {
    const divSel = document.getElementById('ca-division');
    const disSel = document.getElementById('ca-district');
    if (!document.getElementById('checkout-address-form')) return; // no form on this page

    function fill(sel, rows, labelKey, placeholder) {
        sel.innerHTML = '<option value="">' + placeholder + '</option>';
        rows.forEach(r => {
            const o = document.createElement('option');
            o.value = r.id; o.textContent = r[labelKey];
            sel.appendChild(o);
        });
    }

    if (divSel) fill(divSel, BD_DIVISIONS, 'bn_name', 'বিভাগ বেছে নিন');

    if (divSel) divSel.addEventListener('change', function () {
        const rows = BD_DISTRICTS.filter(d => String(d.division_id) === String(this.value));
        fill(disSel, rows, 'bn_name', 'জেলা বেছে নিন');
    });

    // Delivery charge and total follow the chosen zone straight away (the server recomputes them).
    function showTotals(zone, loc) {
        const d = document.getElementById('rv-delivery'), t = document.getElementById('rv-total');
        if (!zone || !d || !t) return;
        const free = zone.free_from !== null && RV.subtotal >= zone.free_from;
        const charge = free ? 0 : (loc && loc.delivery_charge !== null ? loc.delivery_charge : zone.delivery_charge);
        d.textContent = charge > 0 ? '৳' + Math.round(charge).toLocaleString('en-IN') : 'ফ্রি';
        t.textContent = '৳' + Math.round(RV.subtotal + RV.packaging + charge).toLocaleString('en-IN');
        const short = Math.ceil(RV.minimum - RV.subtotal - RV.packaging - charge);
        document.getElementById('rv-minimum').style.display = short > 0 ? '' : 'none';
        document.getElementById('rv-shortfall').textContent = Math.max(0, short).toLocaleString('en-IN');
    }

    // Zone → location
    const locWrap = document.getElementById('ca-location-wrap');
    const locSel  = document.getElementById('ca-location');
    document.querySelectorAll('.ca-zone').forEach(radio => {
        radio.addEventListener('change', function () {
            document.querySelectorAll('.ca-zone-card').forEach(c => { c.classList.remove('border-[#14532d]','bg-green-50/40'); c.classList.add('border-green-200'); });
            const card = this.closest('label').querySelector('.ca-zone-card');
            if (card) { card.classList.remove('border-green-200'); card.classList.add('border-[#14532d]','bg-green-50/40'); }
            const zone = CHECKOUT_ZONES.find(z => String(z.id) === String(this.value));
            showTotals(zone, null);
            if (!locSel) return; // area not asked
            locSel.innerHTML = '<option value="">এলাকা বেছে নিন</option>';
            (zone ? zone.locations : []).forEach(l => {
                const o = document.createElement('option');
                o.value = l.id;
                o.textContent = l.location_name + (l.delivery_charge !== null ? ' (৳' + l.delivery_charge + ')' : '');
                locSel.appendChild(o);
            });
            locWrap.style.display = '';
        });
    });
    if (locSel) locSel.addEventListener('change', function () {
        const zone = CHECKOUT_ZONES.find(z => String(z.id) === String(document.querySelector('.ca-zone:checked')?.value));
        showTotals(zone, zone && zone.locations.find(l => String(l.id) === String(this.value)));
    });

    // Restore old() values after a validation error
    if (divSel && OLD_ADDR.division) {
        divSel.value = OLD_ADDR.division; divSel.dispatchEvent(new Event('change'));
        if (OLD_ADDR.district) { disSel.value = OLD_ADDR.district; disSel.dispatchEvent(new Event('change')); }
    }
    if (OLD_ADDR.zone) {
        const zr = document.querySelector('.ca-zone[value="' + OLD_ADDR.zone + '"]');
        if (zr) { zr.checked = true; zr.dispatchEvent(new Event('change')); if (OLD_ADDR.location && locSel) locSel.value = OLD_ADDR.location; }
    }
})();
</script>
@endsection
