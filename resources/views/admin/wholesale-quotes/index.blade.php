@extends('admin.layout')
@section('title', 'কোটেশন')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <h2 class="text-xl font-bold text-gray-800">কোটেশন (Monitoring)</h2>
    <div class="flex flex-wrap gap-2">
        @foreach(['all' => 'সব', 'sent_to_customer' => 'পাঠানো', 'accepted' => 'গৃহীত', 'converted_to_order' => 'অর্ডার', 'rejected' => 'প্রত্যাখ্যাত'] as $s => $label)
        <a href="{{ route('admin.wholesale.quote.index', ($s !== 'all' ? ['status' => $s] : []) + $dates->params()) }}"
           class="text-xs px-3 py-1.5 rounded-lg border transition-colors
                  {{ request('status', 'all') === $s ? 'bg-indigo-600 text-white border-indigo-600' : 'border-gray-200 text-gray-600 hover:border-indigo-300' }}">
            {{ $label }}
        </a>
        @endforeach
    </div>
</div>

<form method="GET" action="{{ route('admin.wholesale.quote.index') }}" class="flex flex-wrap items-center gap-1.5 mb-4">
    @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
    @include('admin.partials.date-filter')
    <button type="submit" class="bg-gray-800 text-white text-xs px-3 py-1.5 rounded hover:bg-gray-700">ফিল্টার</button>
    @if($dates->active())
    <a href="{{ route('admin.wholesale.quote.index', array_filter(['status' => request('status')])) }}"
       class="text-xs px-3 py-1.5 rounded border border-gray-200 text-gray-500 hover:bg-gray-50">রিসেট</a>
    @endif
    <span class="text-sm text-gray-500">মোট: {{ $quotes->total() }} টি</span>
</form>

@if($quotes->isEmpty())
<div class="bg-white rounded-2xl border border-gray-100 p-12 text-center text-gray-400">
    <p class="text-4xl mb-3">📋</p>
    <p class="text-sm">কোনো কোটেশন পাওয়া যায়নি।</p>
</div>
@else
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b">
            <tr>
                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">#</th>
                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">পণ্য</th>
                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase hidden sm:table-cell">Supplier</th>
                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">ইউনিট মূল্য</th>
                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase hidden md:table-cell">মোট</th>
                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">স্ট্যাটাস</th>
                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase hidden sm:table-cell">তারিখ</th>
                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">কার্যক্রম</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
            @foreach($quotes as $quote)
            @php
                $rowBadge = [
                    'sent_to_customer'   => 'bg-blue-100 text-blue-700',
                    'accepted'           => 'bg-green-100 text-green-700',
                    'converted_to_order' => 'bg-green-100 text-green-700',
                    'rejected'           => 'bg-red-100 text-red-700',
                    'expired'            => 'bg-gray-100 text-gray-600',
                ][$quote->status] ?? 'bg-gray-100 text-gray-600';
            @endphp
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3 text-gray-400 text-xs">#{{ $quote->id }}</td>
                <td class="px-4 py-3 font-medium text-gray-800">{{ $quote->enquiry?->product_name }}</td>
                <td class="px-4 py-3 text-gray-600 hidden sm:table-cell">{{ $quote->vendor?->shop_name ?? $quote->vendor?->owner_name ?? 'মসলামার্ট' }}</td>
                <td class="px-4 py-3 text-[#14532d] font-semibold">৳{{ number_format($quote->unit_price, 2) }}</td>
                <td class="px-4 py-3 text-[#c9a227] font-semibold hidden md:table-cell">৳{{ number_format($quote->grandTotal(), 2) }}</td>
                <td class="px-4 py-3">
                    <span class="text-xs px-2 py-0.5 rounded-full font-medium {{ $rowBadge }}">{{ $quote->statusLabel() }}</span>
                </td>
                <td class="px-4 py-3 text-gray-500 text-xs whitespace-nowrap hidden sm:table-cell">{{ $quote->created_at->timezone('Asia/Dhaka')->format('d M Y') }}</td>
                <td class="px-4 py-3">
                    <a href="{{ route('admin.wholesale.quote.show', $quote->id) }}"
                       class="text-xs bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg transition-colors font-medium">
                        দেখুন
                    </a>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @if($quotes->hasPages())
    <div class="px-4 py-3 border-t">{{ $quotes->links() }}</div>
    @endif
</div>
@endif
@endsection
