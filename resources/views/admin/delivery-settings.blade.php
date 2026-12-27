@extends('admin.layout')

@section('title', 'ডেলিভারি সেটিং')

@section('content')
@php $in = 'w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-400'; @endphp

<h1 class="text-xl font-bold text-gray-800 mb-1">ডেলিভারি সেটিং</h1>
<p class="text-sm text-gray-500 mb-5">এখানকার চার্জ, সময় ও ফ্রি ডেলিভারি চেকআউট, পণ্যের পেজ ও ডেলিভারি নীতি পেজে একসাথে দেখায়।</p>

@if($errors->any())
<div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded px-4 py-3">
    @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
</div>
@endif

<form action="{{ route('admin.delivery-settings.update') }}" method="POST" class="space-y-5">
    @csrf

    {{-- Free delivery: main switch --}}
    <div class="bg-white rounded shadow px-6 py-5">
        <h2 class="text-sm font-semibold text-gray-600 mb-4">ফ্রি ডেলিভারি</h2>
        <input type="hidden" name="enable_free_delivery" value="0">
        <label class="flex items-start gap-3 cursor-pointer mb-4">
            <input type="checkbox" name="enable_free_delivery" value="1" class="mt-0.5 w-4 h-4 accent-gray-800"
                   @checked(old('enable_free_delivery', $settings->enable_free_delivery))>
            <span>
                <span class="block text-sm font-semibold text-gray-700">ফ্রি ডেলিভারি চালু</span>
                <span class="block text-xs text-gray-500">বন্ধ থাকলে কোনো জোনেই ফ্রি হবে না, নিচের টাকার অঙ্ক শুধু জমা থাকবে।</span>
            </span>
        </label>
        <label class="block text-xs font-semibold text-gray-600 mb-1.5" for="free_delivery_minimum_amount">কত টাকার অর্ডারে ফ্রি হবে (৳)</label>
        <input type="number" name="free_delivery_minimum_amount" id="free_delivery_minimum_amount" min="1" step="1" placeholder="যেমন: 999"
               value="{{ old('free_delivery_minimum_amount', $settings->free_delivery_minimum_amount !== null ? (float) $settings->free_delivery_minimum_amount : '') }}"
               class="{{ $in }} sm:w-64">
        <p class="text-xs text-gray-400 mt-1">পণ্যের মোট দাম এত বা বেশি হলে ডেলিভারি ফ্রি। নিচে কোনো জোনে আলাদা অঙ্ক দিলে সেই জোনে সেটিই চলবে।</p>
    </div>

    {{-- Zones --}}
    <div class="bg-white rounded shadow px-6 py-5">
        <div class="flex items-center justify-between gap-3 mb-4">
            <h2 class="text-sm font-semibold text-gray-600">জোন অনুযায়ী চার্জ ও সময়</h2>
            <a href="{{ route('admin.delivery-zones.index') }}" class="text-xs text-blue-600 underline">জোন যোগ / চালু / বন্ধ</a>
        </div>
        <div class="space-y-4">
            @forelse($zones as $zone)
            <div class="border border-gray-200 rounded-lg p-4 {{ $zone->is_active ? '' : 'opacity-60' }}">
                <p class="text-sm font-bold text-gray-800 mb-3">{{ $zone->zone_name }}
                    @unless($zone->is_active)<span class="text-xs font-normal text-gray-500">(বন্ধ — কাস্টমার দেখে না)</span>@endunless</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5" for="z{{ $zone->id }}c">ডেলিভারি চার্জ (৳)</label>
                        <input type="number" id="z{{ $zone->id }}c" name="zones[{{ $zone->id }}][delivery_charge]" min="0" step="1" required
                               value="{{ old("zones.{$zone->id}.delivery_charge", (float) $zone->delivery_charge) }}" class="{{ $in }}">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5" for="z{{ $zone->id }}d">ডেলিভারির সময় (দিন)</label>
                        <input type="text" id="z{{ $zone->id }}d" name="zones[{{ $zone->id }}][delivery_days]" maxlength="60" placeholder="যেমন: ২–৩"
                               value="{{ old("zones.{$zone->id}.delivery_days", $zone->delivery_days) }}" class="{{ $in }}">
                        @if($zone->is_active && ! $zone->deliveryTimeText())<p class="text-xs text-amber-700 mt-1">⚠ পূরণ করুন। ততদিন পেমেন্ট সেটিং-এর COD সময় দেখাবে।</p>@endif
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5" for="z{{ $zone->id }}f">এই জোনে আলাদা ফ্রি অঙ্ক (৳)</label>
                        <input type="number" id="z{{ $zone->id }}f" name="zones[{{ $zone->id }}][free_delivery_minimum_amount]" min="1" step="1" placeholder="খালি = উপরের অঙ্ক"
                               value="{{ old("zones.{$zone->id}.free_delivery_minimum_amount", $zone->free_delivery_minimum_amount !== null ? (float) $zone->free_delivery_minimum_amount : '') }}" class="{{ $in }}">
                    </div>
                </div>
                <input type="hidden" name="zones[{{ $zone->id }}][free_delivery_enabled]" value="0">
                <label class="mt-3 inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                    <input type="checkbox" name="zones[{{ $zone->id }}][free_delivery_enabled]" value="1" class="w-4 h-4 accent-gray-800"
                           @checked(old("zones.{$zone->id}.free_delivery_enabled", $zone->free_delivery_enabled))>
                    ফ্রি ডেলিভারির অফার এই জোনেও চলবে
                </label>
            </div>
            @empty
            <p class="text-sm text-gray-500">কোনো ডেলিভারি জোন নেই।</p>
            @endforelse
        </div>
    </div>

    {{-- Display --}}
    <div class="bg-white rounded shadow px-6 py-5 space-y-4">
        <h2 class="text-sm font-semibold text-gray-600">কাস্টমারকে দেখানো</h2>
        <input type="hidden" name="product_delivery_info" value="0">
        <label class="flex items-center gap-3 cursor-pointer text-sm text-gray-700">
            <input type="checkbox" name="product_delivery_info" value="1" class="w-4 h-4 accent-gray-800" @checked(old('product_delivery_info', $showOnProduct))>
            পণ্যের পেজে দামের পাশে ডেলিভারি চার্জ দেখান
        </label>
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1.5" for="delivery_note">ডেলিভারি নির্দেশনা <span class="text-gray-400 font-normal">(ঐচ্ছিক; চেকআউট ও ডেলিভারি নীতি পেজে দেখায়)</span></label>
            <textarea name="delivery_note" id="delivery_note" rows="3" maxlength="1000" class="{{ $in }} resize-none">{{ old('delivery_note', $settings->delivery_note) }}</textarea>
        </div>
    </div>

    <button type="submit" class="bg-gray-800 text-white px-6 py-2.5 rounded text-sm font-semibold hover:bg-gray-700 transition-colors">সেটিং সংরক্ষণ করুন</button>
</form>
@endsection
