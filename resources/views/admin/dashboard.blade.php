@extends('admin.layout')

@section('title', 'ড্যাশবোর্ড')

@section('content')

@php
    $money = fn ($n) => '৳' . number_format($n, 0);
    $kpis = [
        ['আজকের অর্ডার', $stats['today_orders'], 'cart', null],
        ['আজকের বিক্রয় (বাতিল বাদে)', $money($stats['today_sales']), 'cash', null],
        ['মোট অর্ডার', $stats['total_orders'], 'clip', route('admin.orders.index')],
        ['মোট বিক্রয় (বাতিল বাদে)', $money($stats['total_sales']), 'chart', null],
    ];
    $kpiIcons = [
        'cart'  => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.3 2.3c-.6.6-.2 1.7.7 1.7H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
        'cash'  => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z',
        'clip'  => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2',
        'chart' => 'M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z',
    ];
    $flow = [
        ['অপেক্ষায়', 'pending', '#d97706'], ['নিশ্চিত', 'confirmed', '#2563eb'], ['প্রসেসিং', 'processing', '#4f46e5'],
        ['শিপড', 'shipped', '#0891b2'], ['ডেলিভারড', 'delivered', '#15803d'], ['বাতিল', 'cancelled', '#dc2626'],
    ];
@endphp

<div class="ad-hero">
    <div>
        <h1>ড্যাশবোর্ড</h1>
        <p>স্বাগতম, {{ auth()->user()->name }} · {{ now('Asia/Dhaka')->format('d M Y') }}</p>
    </div>
    <div class="ad-hero-actions">
        <a href="{{ route('admin.orders.manual.create') }}" class="ad-btn-light">+ ফোন / WhatsApp অর্ডার</a>
        <a href="{{ route('admin.products.create') }}" class="ad-btn-ghost">+ নতুন পণ্য</a>
    </div>
</div>

<div class="ad-kpis">
    @foreach($kpis as [$label, $value, $icon, $url])
    <{{ $url ? 'a href='.$url : 'div' }} class="ad-kpi">
        <span class="ad-kpi-icon"><svg fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $kpiIcons[$icon] }}"/></svg></span>
        <span><small>{{ $label }}</small><strong>{{ $value }}</strong></span>
    </{{ $url ? 'a' : 'div' }}>
    @endforeach
</div>

<section class="ad-panel">
    <h2>অর্ডারের অবস্থা</h2>
    <div class="ad-flow">
        @foreach($flow as [$label, $key, $color])
        <div style="--c:{{ $color }}"><strong>{{ $stats[$key] }}</strong><span>{{ $label }}</span></div>
        @endforeach
    </div>
</section>

<div class="ad-cols">
<div class="ad-main">
{{-- ── Recent orders ───────────────────────────────────────────────── --}}
<div class="bg-white rounded shadow-sm border border-gray-100 overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
        <p class="text-sm font-semibold text-gray-700">সাম্প্রতিক অর্ডার (সর্বশেষ ১০টি)</p>
        <a href="{{ route('admin.orders.index') }}" class="text-xs text-gray-500 hover:underline">সব দেখুন →</a>
    </div>

    @if($recentOrders->isEmpty())
        <p class="px-5 py-8 text-center text-gray-400 text-sm">কোনো অর্ডার নেই।</p>
    @else
    @php
        $oColors = [
            'pending'    => 'bg-yellow-100 text-yellow-700',
            'confirmed'  => 'bg-blue-100   text-blue-700',
            'processing' => 'bg-indigo-100 text-indigo-700',
            'shipped'    => 'bg-cyan-100   text-cyan-700',
            'delivered'  => 'bg-green-100  text-green-700',
            'cancelled'  => 'bg-red-100    text-red-700',
        ];
        $oLabels = [
            'pending'    => 'অপেক্ষায়',
            'confirmed'  => 'নিশ্চিত',
            'processing' => 'প্রসেসিং',
            'shipped'    => 'শিপড',
            'delivered'  => 'ডেলিভারড',
            'cancelled'  => 'বাতিল',
        ];
        $pColors = ['pending' => 'bg-yellow-100 text-yellow-700', 'verified' => 'bg-green-100 text-green-700', 'failed' => 'bg-red-100 text-red-700', 'paid' => 'bg-green-100 text-green-700', 'partial' => 'bg-amber-100 text-amber-700'];
        $pLabels = ['pending' => 'অপেক্ষায়', 'verified' => 'যাচাই', 'failed' => 'ব্যর্থ', 'paid' => 'পরিশোধিত', 'partial' => 'আংশিক'];
    @endphp
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-100">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">অর্ডার নং</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">গ্রাহক</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase tracking-wide">মোট</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide">পেমেন্ট</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide">স্ট্যাটাস</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide">তারিখ</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @foreach($recentOrders as $order)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-mono text-xs text-gray-600">{{ $order->order_number }}</td>
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-800 text-xs">{{ $order->customer_name }}</div>
                        <div class="text-gray-400 text-xs">{{ $order->mobile_number }}</div>
                    </td>
                    <td class="px-4 py-3 text-right font-bold text-gray-800 text-xs">৳{{ number_format($order->grand_total, 0) }}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="px-2 py-0.5 rounded text-xs font-medium {{ $pColors[$order->payment_status] ?? 'bg-gray-100 text-gray-600' }}">
                            {{ $pLabels[$order->payment_status] ?? $order->payment_status }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-center">
                        <span class="px-2 py-0.5 rounded text-xs font-medium {{ $oColors[$order->order_status] ?? 'bg-gray-100 text-gray-600' }}">
                            {{ $oLabels[$order->order_status] ?? $order->order_status }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-center text-xs text-gray-400">{{ $order->created_at->timezone('Asia/Dhaka')->format('d M, h:i A') }}</td>
                    <td class="px-4 py-3 text-right">
                        <a href="{{ route('admin.orders.show', $order) }}"
                           class="text-xs text-gray-600 hover:underline">দেখুন</a>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
</div>
<aside class="ad-side">
    @isset($enquiryStats)
    <section class="ad-panel">
        <h2>পাইকারি</h2>
        @foreach([
            ['নতুন এনকোয়ারি', $enquiryStats['new_enquiries'], route('admin.wholesale.enquiry.index', ['status' => 'pending'])],
            ['পাঠানো কোটেশন', $enquiryStats['new_quotes'], route('admin.wholesale.quote.index', ['status' => 'sent_to_customer'])],
            ['নতুন বার্তা', $enquiryStats['new_messages'], route('admin.wholesale.chat.index')],
            ['নিশ্চিত অর্ডার', $enquiryStats['confirmed_orders'], route('admin.wholesale.quote.index', ['status' => 'converted_to_order'])],
        ] as [$label, $count, $url])
        <a href="{{ $url }}" class="ad-row"><span>{{ $label }}</span><strong @class(['is-on' => $count > 0])>{{ $count }}</strong></a>
        @endforeach
    </section>
    @endisset
    <section class="ad-panel">
        <h2>দোকান</h2>
        <a href="{{ route('admin.products.index') }}" class="ad-row"><span>সক্রিয় পণ্য</span><strong>{{ $stats['active_products'] }} / {{ $stats['total_products'] }}</strong></a>
        <a href="{{ route('admin.combos.index') }}" class="ad-row"><span>সক্রিয় কম্বো</span><strong>{{ $stats['active_combos'] }} / {{ $stats['total_combos'] }}</strong></a>
    </section>
    <section class="ad-panel">
        <h2>দ্রুত লিংক</h2>
        <div class="ad-links">
            @foreach([
                ['প্রাইস বোর্ড', route('admin.price-board.index')],
                ['পেমেন্ট সেটিং', route('admin.payment-settings.index')],
                ['ডেলিভারি সেটিং', route('admin.delivery-settings.index')],
                ['ডেলিভারি জোন', route('admin.delivery-zones.index')],
                ['FAQ', route('admin.faqs.index')],
                ['রিভিউ', route('admin.reviews.index')],
                ['ওয়েব সেটিং', route('admin.website-settings.index')],
            ] as [$label, $url])
            <a href="{{ $url }}">{{ $label }}</a>
            @endforeach
        </div>
    </section>
</aside>
</div>

@endsection
