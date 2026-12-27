{{-- Delivery address form (guest or new address). Expects $prefill, $activeZones.
     Cascade + zone/location behaviour is wired by the page script (see review.blade). --}}
<form action="{{ route('checkout.address.store') }}" method="POST" class="space-y-4" id="checkout-address-form">
    @csrf

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 rounded-xl p-3 text-sm text-red-700">
        <ul class="list-disc list-inside space-y-1">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
            <label class="block text-[#14532d] text-xs font-semibold mb-1">নাম <span class="text-red-400">*</span></label>
            <input type="text" name="name" maxlength="100" autocomplete="name" value="{{ old('name', $prefill['name'] ?? '') }}" required
                   class="w-full border border-green-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#14532d]">
        </div>
        <div>
            <label class="block text-[#14532d] text-xs font-semibold mb-1">মোবাইল নম্বর <span class="text-red-400">*</span></label>
            <input type="tel" inputmode="tel" autocomplete="tel" name="phone" id="ca-phone" value="{{ old('phone', $prefill['phone'] ?? '') }}" placeholder="01XXXXXXXXX" required
                   class="w-full border border-green-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#14532d]">
        </div>
    </div>

    @if($askRegion)
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
            <label class="block text-[#14532d] text-xs font-semibold mb-1">বিভাগ <span class="text-red-400">*</span></label>
            <select name="bd_division_id" id="ca-division" required
                    class="w-full border border-green-200 rounded-xl px-3 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-[#14532d]">
                <option value="">বিভাগ বেছে নিন</option>
            </select>
        </div>
        <div>
            <label class="block text-[#14532d] text-xs font-semibold mb-1">জেলা <span class="text-red-400">*</span></label>
            <select name="bd_district_id" id="ca-district" required
                    class="w-full border border-green-200 rounded-xl px-3 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-[#14532d]">
                <option value="">জেলা বেছে নিন</option>
            </select>
        </div>
    </div>
    @endif

    <div>
        <label class="block text-[#14532d] text-xs font-semibold mb-1">পূর্ণ ঠিকানা <span class="text-red-400">*</span></label>
        <textarea name="full_address" rows="3" maxlength="500" autocomplete="street-address" required
                  placeholder="বাড়ি/রোড, গ্রাম/এলাকা, থানা/উপজেলা, জেলা"
                  class="w-full border border-green-200 rounded-xl px-4 py-2.5 text-sm resize-none focus:outline-none focus:ring-2 focus:ring-[#14532d]">{{ old('full_address', $prefill['full_address'] ?? '') }}</textarea>
    </div>

    {{-- Delivery zone --}}
    <div>
        <label class="block text-[#14532d] text-xs font-semibold mb-2">ডেলিভারি জোন <span class="text-red-400">*</span></label>
        @if($activeZones->isEmpty())
            <p class="text-gray-400 text-sm">কোনো ডেলিভারি জোন পাওয়া যায়নি।</p>
        @else
        <div class="grid grid-cols-2 gap-2">
            @foreach($activeZones as $zone)
            <label class="block cursor-pointer">
                <input type="radio" name="delivery_zone_id" value="{{ $zone->id }}" class="sr-only ca-zone" required>
                <div class="ca-zone-card border-2 border-green-200 rounded-xl px-3 py-2.5 text-center bg-white hover:border-[#14532d]">
                    <div class="text-sm font-bold text-[#14532d]">{{ $zone->zone_name }}</div>
                    <div class="text-xs text-gray-500">ডেলিভারি ৳{{ number_format($zone->delivery_charge, 0) }}</div>
                    @if($zone->deliveryTimeText())<div class="text-[11px] text-gray-400">{{ $zone->deliveryTimeText() }}</div>@endif
                    @if($zone->freeDeliveryFrom() !== null)<div class="text-[11px] text-green-700 font-semibold">৳{{ number_format($zone->freeDeliveryFrom(), 0) }}+ অর্ডারে ফ্রি</div>@endif
                </div>
            </label>
            @endforeach
        </div>
        @endif
    </div>

    @if($deliveryNote !== '')<p class="text-xs text-gray-500">{{ $deliveryNote }}</p>@endif

    @if($askLocation)
    {{-- Location (filtered by zone) --}}
    <div id="ca-location-wrap" style="display:none">
        <label class="block text-[#14532d] text-xs font-semibold mb-1">এলাকা <span class="text-red-400">*</span></label>
        <select name="delivery_location_id" id="ca-location"
                class="w-full border border-green-200 rounded-xl px-3 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-[#14532d]">
            <option value="">এলাকা বেছে নিন</option>
        </select>
    </div>

    @endif

    @if(\App\Support\StoreSettings::on('checkout_note_enabled'))
    <div>
        <label for="ca-note" class="block text-[#14532d] text-xs font-semibold mb-1">নোট <span class="text-gray-400 font-normal">(ঐচ্ছিক)</span></label>
        <textarea name="order_note" id="ca-note" rows="2" maxlength="500" placeholder="যেমন: বিকেল ৫টার পর ডেলিভারি দিন"
                  class="w-full border border-green-200 rounded-xl px-4 py-2.5 text-sm resize-none focus:outline-none focus:ring-2 focus:ring-[#14532d]">{{ old('order_note', $orderNote) }}</textarea>
    </div>
    @endif

    <div class="pt-1">
        <button type="submit" class="w-full bg-[#14532d] hover:bg-[#166534] text-white font-bold px-6 py-3.5 rounded-xl transition-colors shadow">
            এগিয়ে যান →
        </button>
    </div>
</form>
