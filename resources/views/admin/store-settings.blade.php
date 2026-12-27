@extends('admin.layout')

@section('title', 'চেকআউট ও স্টোর তথ্য')

@section('content')
@php
    use App\Support\StoreSettings;
    $in = 'w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-400';
    $switches = [
        'checkout_note_enabled'  => ['নোট লেখার ঘর', 'কাস্টমার ডেলিভারি নিয়ে ছোট নোট লিখতে পারবেন (ঐচ্ছিক)।'],
        'checkout_email_enabled' => ['ইমেইলের ঘর', 'কাস্টমার চাইলে ইমেইল দেবেন, তাতে ইনভয়েস যাবে (ঐচ্ছিক)।'],
        'checkout_ask_region'    => ['বিভাগ ও জেলা আলাদা করে চাইবে', 'চালু করলে এই দুটি ঘর বাধ্যতামূলক হবে। বন্ধ থাকলে ফর্ম ছোট থাকে, জেলা ঠিকানার ঘরে লেখা থাকে।'],
        'checkout_ask_location'  => ['ডেলিভারি এলাকা চাইবে', 'চালু করলে জোনের ভেতরের এলাকা বাছা বাধ্যতামূলক হবে। কোনো এলাকার আলাদা চার্জ থাকলে সেটি শুধু তখনই ধরা হয়।'],
        'track_by_phone_enabled' => ['শুধু মোবাইল নম্বরে অর্ডার ট্র্যাক', 'শুধু তারিখ ও স্ট্যাটাস দেখায়, নাম বা ঠিকানা দেখায় না। বন্ধ করলে অর্ডার নম্বরও লাগবে।'],
    ];
    $hints = [
        'business_address'     => 'যেমন: দোকান নং, বাজার/রোড, উপজেলা, টাঙ্গাইল',
        'business_email'       => 'যেমন: support@example.com',
        'business_hours'       => 'যেমন: শনি–বৃহস্পতি, সকাল ১০টা – রাত ৮টা',
        'trade_license_number' => 'ট্রেড লাইসেন্সে যেমন লেখা আছে',
    ];
@endphp

<h1 class="text-xl font-bold text-gray-800 mb-5">চেকআউট ও স্টোর তথ্য</h1>

@if($errors->any())
<div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded px-4 py-3">
    @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
</div>
@endif

<form action="{{ route('admin.store-settings.update') }}" method="POST" class="space-y-5">
    @csrf

    <div class="bg-white rounded shadow px-6 py-5 space-y-4">
        <h2 class="text-sm font-semibold text-gray-600">চেকআউট ও ট্র্যাকিং</h2>
        <p class="text-sm {{ $guestCheckout ? 'text-green-700' : 'text-red-600' }}">
            {{ $guestCheckout ? '✓ লগইন ছাড়া অর্ডার চালু আছে।' : '✕ লগইন ছাড়া অর্ডার বন্ধ, বিজ্ঞাপন থেকে আসা নতুন কাস্টমার আটকে যাবে।' }}
            <a href="{{ route('admin.auth-settings.index') }}" class="text-blue-600 underline">লগইন সেটিং থেকে বদলান</a>
        </p>
        @foreach($switches as $key => [$label, $help])
        <input type="hidden" name="{{ $key }}" value="0">
        <label class="flex items-start gap-3 cursor-pointer">
            <input type="checkbox" name="{{ $key }}" value="1" class="mt-0.5 w-4 h-4 accent-gray-800" @checked(old($key, StoreSettings::on($key)))>
            <span>
                <span class="block text-sm font-semibold text-gray-700">{{ $label }}</span>
                <span class="block text-xs text-gray-500">{{ $help }}</span>
            </span>
        </label>
        @endforeach
    </div>

    <div class="bg-white rounded shadow px-6 py-5 space-y-4">
        <div>
            <h2 class="text-sm font-semibold text-gray-600">ব্যবসার তথ্য</h2>
            <p class="text-xs text-gray-500 mt-1">আমাদের সম্পর্কে পেজ ও ফুটারে দেখায়। খালি ঘর কাস্টমার দেখেন না।</p>
        </div>
        @foreach(StoreSettings::BUSINESS as $key => [$label, $max])
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1.5" for="{{ $key }}">{{ $label }}</label>
            <input type="{{ $key === 'business_email' ? 'email' : 'text' }}" name="{{ $key }}" id="{{ $key }}" maxlength="{{ $max }}"
                   value="{{ old($key, StoreSettings::text($key)) }}" placeholder="{{ $hints[$key] }}" class="{{ $in }}">
            @if(StoreSettings::text($key) === '')<p class="text-xs text-amber-700 mt-1">⚠ পূরণ করুন</p>@endif
        </div>
        @endforeach
        <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1.5" for="return_shipping_rule">ফেরত পাঠানোর কুরিয়ার খরচ কে দেবে</label>
            <textarea name="return_shipping_rule" id="return_shipping_rule" rows="2" maxlength="500" placeholder="যেমন: ভুল বা নষ্ট পণ্য হলে খরচ আমরা দিই; অন্য কারণে ফেরত হলে কাস্টমার দেন।"
                      class="{{ $in }} resize-none">{{ old('return_shipping_rule', StoreSettings::text('return_shipping_rule')) }}</textarea>
            <p class="text-xs {{ StoreSettings::text('return_shipping_rule') === '' ? 'text-amber-700' : 'text-gray-400' }} mt-1">{{ StoreSettings::text('return_shipping_rule') === '' ? '⚠ পূরণ করুন। ' : '' }}রিটার্ন ও রিফান্ড পেজে দেখায়।</p>
        </div>
    </div>

    <div class="bg-white rounded shadow px-6 py-5">
        <label class="block text-xs font-semibold text-gray-600 mb-1.5" for="search_placeholder">সার্চ বক্সের লেখা</label>
        <input type="text" name="search_placeholder" id="search_placeholder" maxlength="60" value="{{ old('search_placeholder', StoreSettings::text('search_placeholder')) }}"
               placeholder="মসলা, বাদাম, খেজুর খুঁজুন…" class="{{ $in }}">
    </div>

    <p class="text-sm text-gray-600">আরও সেটিং:
        <a class="text-blue-600 underline" href="{{ route('admin.general-settings.index') }}">ন্যূনতম অর্ডার (এখন ৳{{ number_format(\App\Models\PriceSetting::current()->minimum_order_amount, 0) }})</a> ·
        <a class="text-blue-600 underline" href="{{ route('admin.delivery-settings.index') }}">ডেলিভারি চার্জ ও ফ্রি ডেলিভারি</a> ·
        <a class="text-blue-600 underline" href="{{ route('admin.payment-settings.index') }}">পেমেন্ট মাধ্যম ও ছাড়</a> ·
        <a class="text-blue-600 underline" href="{{ route('admin.website-settings.index') }}">WhatsApp / Messenger লিংক</a></p>

    <button type="submit" class="bg-gray-800 text-white px-6 py-2.5 rounded text-sm font-semibold hover:bg-gray-700 transition-colors">সেটিং সংরক্ষণ করুন</button>
</form>
@endsection
