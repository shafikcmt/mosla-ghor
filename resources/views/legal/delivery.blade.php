@extends('legal.layout')
@section('title', 'Delivery Policy')
@section('meta_description', $siteName.' — ডেলিভারি, কুরিয়ার ও পেমেন্ট সংক্রান্ত তথ্য')
@section('head')
    <link rel="canonical" href="{{ route('legal.delivery') }}">
@endsection
@section('legal_title', 'ডেলিভারি নীতি')
@section('legal_title_en', 'Delivery Policy')

@section('legal_body')
@php
    $dpSettings = \App\Models\DeliverySetting::current();
    $dpZones    = \App\Models\DeliveryZone::active()->orderBy('sort_order')->orderBy('zone_name')->get();
    $dpFallback = \App\Models\PaymentSetting::current()->codDeliveryText();
    $dpMissing  = $dpZones->filter(fn ($z) => ! $z->deliveryTimeText());
@endphp
@if($dpZones->isNotEmpty())
<section id="delivery-charges">
    <h2>ডেলিভারি চার্জ ও সময় / Charges and delivery time</h2>
    <table class="w-full text-left border border-gray-200">
        <thead class="bg-[#f0faf4] text-[#14532d]"><tr><th class="px-3 py-2">এলাকা</th><th class="px-3 py-2">চার্জ</th><th class="px-3 py-2">আনুমানিক সময়</th></tr></thead>
        <tbody>
            @foreach($dpZones as $z)
            <tr class="border-t border-gray-200"><td class="px-3 py-2">{{ $z->zone_name }}</td><td class="px-3 py-2 font-semibold">৳{{ number_format($z->delivery_charge, 0) }}</td><td class="px-3 py-2">{{ $z->deliveryTimeText() ?? $dpFallback }}</td></tr>
            @endforeach
        </tbody>
    </table>
    @foreach($dpZones as $z)
        @if(($dpFree = $z->freeDeliveryFrom($dpSettings)) !== null)
        <p class="mt-2 text-green-700 font-semibold">{{ $z->zone_name }}: ৳{{ number_format($dpFree, 0) }} বা বেশি টাকার অর্ডারে ডেলিভারি ফ্রি।</p>
        @endif
    @endforeach
    @if(filled($dpSettings->delivery_note))<p class="mt-2">{{ $dpSettings->delivery_note }}</p>@endif
    @if($dpMissing->isNotEmpty())
    @include('partials.storefront.admin-todo', ['todo' => 'ডেলিভারির দিন: '.$dpMissing->pluck('zone_name')->implode(', '), 'todoUrl' => route('admin.delivery-settings.index')])
    @endif
</section>
@endif

<section>
    <h2>ডেলিভারি / Delivery</h2>
    <ul>
        <li>সারা বাংলাদেশে কুরিয়ারের মাধ্যমে ডেলিভারি দেওয়া হয়। অর্ডার দেওয়ার আগে চেকআউটে মোট চার্জ দেখানো হয়।
            <span class="en">We deliver across Bangladesh by courier. The total charge is shown at checkout before you place the order.</span></li>
        <li>অর্ডার কনফার্ম হলে আমরা ফোন বা WhatsApp-এ জানাই; কুরিয়ারে দেওয়ার পর ট্র্যাকিং আপডেট পাবেন।
            <span class="en">We confirm by phone or WhatsApp and share tracking once the parcel is with the courier.</span></li>
        <li>ভুল ঠিকানা বা ফোন বন্ধ থাকলে ডেলিভারি দেরি বা বাতিল হতে পারে। কুরিয়ারের কারণে অনিবার্য দেরি হতে পারে।
            <span class="en">A wrong address or unreachable phone can delay or cancel delivery; courier delays are sometimes unavoidable.</span></li>
    </ul>
</section>

<section>
    <h2>পেমেন্ট / Payment</h2>
    <ul>
        <li>ক্যাশ অন ডেলিভারি, bKash, Nagad, Rocket বা ব্যাংক ট্রান্সফার — চেকআউটে যে মাধ্যমগুলো দেখানো হয় সেগুলো ব্যবহার করা যায়।
            <span class="en">Cash on delivery, bKash, Nagad, Rocket or bank transfer — whichever are offered at checkout.</span></li>
        <li>পণ্য হাতে পেয়ে দেখে নিন; সমস্যা থাকলে <a href="{{ route('legal.refund') }}">রিটার্ন ও রিফান্ড নীতি</a> দেখুন।
            <span class="en">Check your parcel on receipt; for problems see our Return &amp; Refund Policy.</span></li>
    </ul>
</section>

<section>
    <h2>অর্ডার ট্র্যাক / Track your order</h2>
    <p><a href="{{ route('track-order') }}">অর্ডার ট্র্যাক করুন</a> — {{ \App\Support\StoreSettings::on('track_by_phone_enabled') ? 'মোবাইল নম্বর দিয়ে।' : 'অর্ডার নম্বর ও মোবাইল নম্বর দিয়ে।' }}</p>
</section>
@endsection
