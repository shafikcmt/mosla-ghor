@extends('admin.layout')

@section('title', 'অর্ডার তালিকা')

@section('content')

@php
    $tabs = [
        'all'       => 'সব',
        'pending'   => 'অপেক্ষায়',
        'paid'      => 'পেইড',
        'delivered' => 'ডেলিভারড',
        'cancelled' => 'বাতিল',
    ];
@endphp

<div x-data="{
        showSingle: false,
        singleAction: '',
        singleNumber: '',
        openSingle(action, number) { this.singleAction = action; this.singleNumber = number; this.showSingle = true; }
     }">

    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <h1 class="text-xl font-bold text-gray-800">অর্ডার তালিকা</h1>
        <div class="flex items-center gap-3">
            <span class="text-sm text-gray-500">মোট: {{ $orders->total() }} টি অর্ডার</span>
            <a href="{{ route('admin.orders.manual.create') }}"
               class="bg-[#14532d] hover:bg-[#0d3520] text-white text-sm font-semibold px-4 py-2 rounded-lg transition-colors">+ ফোন / WhatsApp অর্ডার</a>
        </div>
    </div>

    {{-- Filter tabs + search --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div class="flex flex-wrap gap-1.5">
            @foreach($tabs as $key => $label)
                <a href="{{ route('admin.orders.index', array_filter(['status' => $key === 'all' ? null : $key, 'q' => $search ?: null, 'src' => $src ?: null]) + $dates->params()) }}"
                   class="px-3 py-1.5 rounded text-xs font-medium transition-colors
                          {{ $status === $key ? 'bg-gray-800 text-white' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
                    {{ $label }}
                </a>
            @endforeach
            <a href="{{ route('admin.orders.trash') }}"
               class="px-3 py-1.5 rounded text-xs font-medium bg-white text-red-600 border border-red-200 hover:bg-red-50 transition-colors">
                🗑 মুছে ফেলা অর্ডার
                @if($trashCount > 0)
                    <span class="ml-1 inline-block bg-red-100 text-red-700 rounded px-1.5">{{ $trashCount }}</span>
                @endif
            </a>
        </div>

        <form method="GET" action="{{ route('admin.orders.index') }}" class="flex flex-wrap items-center gap-1.5">
            @if($status !== 'all')<input type="hidden" name="status" value="{{ $status }}">@endif
            <input type="text" name="q" value="{{ $search }}"
                   placeholder="অর্ডার নং / নাম / মোবাইল"
                   class="text-sm border border-gray-300 rounded px-3 py-1.5 w-56 focus:outline-none focus:ring-1 focus:ring-gray-400">
            <input type="text" name="src" value="{{ $src ?? '' }}" placeholder="সোর্স / ক্যাম্পেইন"
                   class="text-sm border border-gray-300 rounded px-3 py-1.5 w-40 focus:outline-none focus:ring-1 focus:ring-gray-400">
            @include('admin.partials.date-filter')
            <button type="submit" class="bg-gray-800 text-white text-xs px-3 py-1.5 rounded hover:bg-gray-700">খুঁজুন</button>
            @if($search || ($src ?? '') || $dates->active())
                <a href="{{ route('admin.orders.index', array_filter(['status' => $status === 'all' ? null : $status])) }}"
                   class="text-xs px-3 py-1.5 rounded border border-gray-200 text-gray-500 hover:bg-gray-50">রিসেট</a>
            @endif
        </form>
    </div>

    <div class="bg-white rounded shadow overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600">অর্ডার নং</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600">ক্রেতা</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600">ধরন</th>
                    <th class="px-4 py-3 text-right font-semibold text-gray-600">মোট (৳)</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600">পেমেন্ট</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600">অবস্থা</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600">সোর্স</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600">তারিখ</th>
                    <th class="px-4 py-3 text-right font-semibold text-gray-600">অ্যাকশন</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($orders as $order)
                <tr data-bulk-id="{{ $order->id }}" @if($order->isDeleteProtected()) data-bulk-warn="{{ $order->order_number }} পেইড / ডেলিভারড" @endif class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-mono text-xs text-gray-700">{{ $order->order_number }}</td>
                    <td class="px-4 py-3">
                        <span class="ad-name" title="{{ $order->customer_name }}">{{ $order->customer_name }}</span>
                        <span class="ad-sub">{{ $order->mobile_number }}</span>
                    </td>
                    <td class="px-4 py-3">
                        @php
                            $typeLabels = ['custom' => 'কাস্টম', 'retail' => 'রিটেইল', 'wholesale' => 'হোলসেল'];
                            $typeColors = ['custom' => 'bg-purple-100 text-purple-700', 'retail' => 'bg-blue-100 text-blue-700', 'wholesale' => 'bg-orange-100 text-orange-700'];
                        @endphp
                        <span class="px-2 py-0.5 rounded text-xs font-medium {{ $typeColors[$order->order_type] ?? 'bg-gray-100 text-gray-600' }}">
                            {{ $typeLabels[$order->order_type] ?? $order->order_type }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-right font-semibold text-gray-800">{{ number_format($order->grand_total, 0) }}</td>
                    <td class="px-4 py-3">
                        @php
                            $methodLabels = ['cash_on_delivery' => 'ক্যাশ অন ডেলিভারি', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'rocket' => 'রকেট'];
                            $pColors = ['pending' => 'bg-yellow-100 text-yellow-700', 'verified' => 'bg-green-100 text-green-700', 'failed' => 'bg-red-100 text-red-700', 'paid' => 'bg-green-100 text-green-700', 'partial' => 'bg-amber-100 text-amber-700'];
                            $pLabels = ['pending' => 'অপেক্ষায়', 'verified' => 'যাচাই হয়েছে', 'failed' => 'ব্যর্থ', 'paid' => 'পরিশোধিত', 'partial' => 'আংশিক'];
                        @endphp
                        <span class="px-2 py-0.5 rounded text-xs font-medium {{ $pColors[$order->payment_status] ?? 'bg-gray-100 text-gray-600' }}">
                            {{ $pLabels[$order->payment_status] ?? $order->payment_status }}
                        </span>
                        <span class="ad-sub">{{ $methodLabels[$order->payment_method] ?? $order->payment_method }}</span>
                    </td>
                    <td class="px-4 py-3">
                        @php
                            $oColors = [
                                'pending'    => 'bg-yellow-100 text-yellow-700',
                                'confirmed'  => 'bg-blue-100 text-blue-700',
                                'processing' => 'bg-indigo-100 text-indigo-700',
                                'shipped'    => 'bg-cyan-100 text-cyan-700',
                                'delivered'  => 'bg-green-100 text-green-700',
                                'cancelled'  => 'bg-red-100 text-red-700',
                            ];
                            $oLabels = [
                                'pending'    => 'অপেক্ষায়',
                                'confirmed'  => 'নিশ্চিত',
                                'processing' => 'প্রসেসিং',
                                'shipped'    => 'শিপড',
                                'delivered'  => 'ডেলিভারড',
                                'cancelled'  => 'বাতিল',
                            ];
                        @endphp
                        <span class="px-2 py-0.5 rounded text-xs font-medium {{ $oColors[$order->order_status] ?? 'bg-gray-100 text-gray-600' }}">
                            {{ $oLabels[$order->order_status] ?? $order->order_status }}
                        </span>
                    </td>
                    <td class="px-4 py-3">@include('admin.partials.source-badge', ['model' => $order])</td>
                    <td class="px-4 py-3 text-gray-500 text-xs whitespace-nowrap">
                        {{ $order->created_at->timezone('Asia/Dhaka')->format('d M Y') }}<br>{{ $order->created_at->timezone('Asia/Dhaka')->format('h:i A') }}
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-end gap-1.5">
                            <a href="{{ route('admin.orders.show', $order) }}"
                               class="inline-block bg-gray-800 text-white text-xs px-3 py-1 rounded hover:bg-gray-700 transition-colors">
                                দেখুন
                            </a>
                            @if($order->order_source === 'admin_manual_order')
                            <a href="{{ route('admin.orders.manual.edit', $order) }}"
                               class="inline-block bg-amber-500 text-white text-xs px-3 py-1 rounded hover:bg-amber-600 transition-colors">
                                এডিট
                            </a>
                            @endif
                            <button type="button"
                                    @click="openSingle('{{ route('admin.orders.destroy', $order) }}', '{{ $order->order_number }}')"
                                    class="inline-block bg-red-600 text-white text-xs px-3 py-1 rounded hover:bg-red-700 transition-colors">
                                মুছুন
                            </button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="px-4 py-8 text-center text-gray-400">কোনো অর্ডার নেই।</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($orders->hasPages())
    <div class="mt-5">
        {{ $orders->links() }}
    </div>
    @endif

    {{-- ── Single delete modal ─────────────────────────────────────────── --}}
    <div x-show="showSingle" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 px-4"
         @keydown.escape.window="showSingle = false">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md" @click.outside="showSingle = false">
            <form :action="singleAction" method="POST">
                @csrf
                @method('DELETE')
                <div class="px-5 py-4 border-b border-gray-100">
                    <h3 class="text-base font-bold text-gray-800">অর্ডার মুছবেন?</h3>
                </div>
                <div class="px-5 py-4 space-y-3">
                    <p class="text-sm text-gray-600">
                        এই অর্ডারটি (<span class="font-mono font-medium" x-text="singleNumber"></span>)
                        Trash এ যাবে, পরে Restore করা যাবে।
                    </p>
                    <div>
                        <label class="block text-xs text-gray-500 mb-1">মুছে ফেলার কারণ (ঐচ্ছিক)</label>
                        <textarea name="delete_reason" rows="2"
                                  class="w-full text-sm border border-gray-300 rounded px-3 py-2 focus:outline-none focus:ring-1 focus:ring-gray-400"
                                  placeholder="যেমন: ডামি / টেস্ট অর্ডার"></textarea>
                    </div>
                </div>
                <div class="px-5 py-3 border-t border-gray-100 flex justify-end gap-2">
                    <button type="button" @click="showSingle = false"
                            class="px-4 py-1.5 text-sm rounded border border-gray-200 text-gray-600 hover:bg-gray-50">বাতিল</button>
                    <button type="submit"
                            class="px-4 py-1.5 text-sm rounded bg-red-600 text-white hover:bg-red-700">Trash এ পাঠান</button>
                </div>
            </form>
        </div>
    </div>

</div>

@include('admin.partials.bulk-bar', ['list' => 'orders'])
@endsection
