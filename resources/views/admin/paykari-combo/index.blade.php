@extends('admin.layout')

@section('title', 'পাইকারি কম্বো এনকোয়ারি')

@section('content')
<div>

    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-xl font-bold text-gray-800">পাইকারি কম্বো এনকোয়ারি</h1>
            <p class="text-gray-500 text-sm mt-1">ক্রেতারা একসাথে কয়েকটি পণ্যের যে পাইকারি এনকোয়ারি পাঠিয়েছেন।</p>
        </div>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">#</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">ক্রেতা</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">পণ্য</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">ঠিকানা</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">ভেন্ডর</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">সোর্স</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">স্ট্যাটাস</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">তারিখ</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($enquiries as $enq)
                <tr data-bulk-id="{{ $enq->id }}" class="hover:bg-gray-50 transition-colors">
                    <td class="px-5 py-3 font-mono text-gray-400 text-xs">#{{ $enq->id }}</td>
                    <td class="px-5 py-3">
                        <div class="font-semibold text-gray-800">{{ $enq->customer_name }}</div>
                        <div class="text-gray-400 text-xs">{{ $enq->customer_phone }}</div>
                    </td>
                    <td class="px-5 py-3">
                        <div class="text-gray-700">
                            @foreach($enq->items->take(2) as $item)
                                <span class="text-xs">{{ $item->productLabel() }} ({{ $item->quantity_kg }}kg)</span><br>
                            @endforeach
                            @if($enq->items->count() > 2)
                            <span class="text-gray-400 text-xs">+ {{ $enq->items->count() - 2 }}টি আরও</span>
                            @endif
                        </div>
                    </td>
                    <td class="px-5 py-3 text-gray-600 text-xs">{{ $enq->delivery_location }}</td>
                    <td class="px-5 py-3 text-gray-600 text-xs">
                        {{ $enq->vendor?->shop_name ?? '—' }}
                    </td>
                    <td class="px-5 py-3">@include('admin.partials.source-badge', ['model' => $enq])</td>
                    <td class="px-5 py-3">
                        <span class="text-xs px-2 py-0.5 rounded-full font-semibold {{ $enq->statusBadgeClass() }}">
                            {{ $enq->statusLabel() }}
                        </span>
                    </td>
                    <td class="px-5 py-3 text-gray-400 text-xs">{{ $enq->created_at->timezone('Asia/Dhaka')->format('d M Y') }}</td>
                    <td class="px-5 py-3">
                        <a href="{{ route('admin.paykari-combo.show', $enq) }}"
                           class="bg-indigo-600 text-white rounded-lg px-3 py-1.5 font-semibold text-xs">
                            দেখুন
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="px-5 py-10 text-center text-gray-400">কোনো enquiry নেই।</td>
                </tr>
                @endforelse
            </tbody>
        </table>

        @if($enquiries->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">{{ $enquiries->links() }}</div>
        @endif
    </div>

</div>
@include('admin.partials.bulk-bar', ['list' => 'combo-enquiries'])
@endsection
