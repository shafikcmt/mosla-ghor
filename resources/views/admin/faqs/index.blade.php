@extends('admin.layout')

@section('title', 'FAQ তালিকা')

@section('content')

<div class="flex items-center justify-between mb-5">
    <h1 class="text-xl font-bold text-gray-800">FAQ</h1>
    <a href="{{ route('admin.faqs.create') }}"
       class="bg-gray-800 text-white text-sm px-4 py-2 rounded hover:bg-gray-700 transition-colors">
        + নতুন FAQ
    </a>
</div>

@if($faqs->isEmpty())
    <div class="bg-white rounded shadow px-6 py-10 text-center text-gray-400">
        কোনো FAQ নেই।
        <a href="{{ route('admin.faqs.create') }}" class="text-gray-700 underline ml-1">যোগ করুন</a>
    </div>
@else
<div class="bg-white rounded shadow overflow-hidden">
    <table class="w-full text-sm">
        <thead class="border-b border-gray-200">
            <tr>
                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">প্রশ্ন</th>
                <th class="px-5 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide w-16">ক্রম</th>
                <th class="px-5 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide w-24">স্ট্যাটাস</th>
                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase tracking-wide w-32">অ্যাকশন</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @foreach($faqs as $faq)
            <tr data-bulk-id="{{ $faq->id }}" class="hover:bg-gray-50">
                <td class="px-5 py-3">
                    <div class="font-medium text-gray-800 leading-snug">{{ Str::limit($faq->question, 80) }}</div>
                    <div class="text-xs text-gray-400 mt-0.5 leading-snug">{{ Str::limit($faq->answer, 100) }}</div>
                </td>
                <td class="px-5 py-3 text-center text-gray-400">{{ $faq->sort_order }}</td>
                <td class="px-5 py-3 text-center">
                    <form action="{{ route('admin.faqs.toggle', $faq) }}" method="POST">
                        @csrf
                        <button type="submit"
                                class="px-2.5 py-1 rounded text-xs font-medium transition-colors
                                       {{ $faq->is_active ? 'bg-green-100 text-green-700 hover:bg-green-200' : 'bg-red-100 text-red-600 hover:bg-red-200' }}">
                            {{ $faq->is_active ? 'সক্রিয়' : 'নিষ্ক্রিয়' }}
                        </button>
                    </form>
                </td>
                <td class="px-5 py-3 text-right">
                    <div class="flex items-center justify-end gap-3">
                        <a href="{{ route('admin.faqs.edit', $faq) }}"
                           class="text-xs text-gray-600 hover:underline">সম্পাদনা</a>
                        <form action="{{ route('admin.faqs.destroy', $faq) }}" method="POST"
                              onsubmit="return confirm('FAQ মুছে ফেলবেন?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-xs text-red-500 hover:underline">মুছুন</button>
                        </form>
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif

@include('admin.partials.bulk-bar', ['list' => 'faqs'])
@endsection
