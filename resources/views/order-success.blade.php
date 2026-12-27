<!DOCTYPE html>
<html lang="bn">
<head>
    @include('partials.analytics.gtm-head')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>অর্ডার সম্পন্ন — {{ $siteName }}</title>
    @include('partials.tw3-compat')
    @include('partials.storefront.fonts')
    <style>
        body           { font-family: 'Noto Sans Bengali', sans-serif; background: #fef9ee; }
        .font-serif-bn { font-family: 'Noto Serif Bengali', serif; }
        .gold-rule     { height: 1px; background: linear-gradient(90deg, transparent, #c9a227, transparent); }
        @keyframes checkIn { from { transform: scale(0); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        .check-anim { animation: checkIn .4s cubic-bezier(.34,1.56,.64,1) .1s both; }

        /* Receipt actions: one column on phones, 2×2 on small tablets, one row from 768px. */
        .ra-actions { display: grid; grid-template-columns: 1fr; gap: 12px; }
        .ra-btn {
            display: flex; align-items: center; justify-content: center; gap: 8px;
            min-width: 0; height: 48px; padding: 0 8px; border: 1.5px solid transparent; border-radius: 1rem;
            font: 600 15px/1.4 'Noto Sans Bengali', sans-serif; white-space: nowrap; text-decoration: none; cursor: pointer;
            transition: background-color .15s ease, border-color .15s ease, transform .1s ease;
        }
        .ra-btn svg { width: 18px; height: 18px; flex: none; }
        .ra-btn span { padding-top: 3px; } /* Bangla glyphs sit high in the line box */
        .ra-btn:focus-visible, #ra-copy:focus-visible { outline: 3px solid #c9a227; outline-offset: 2px; }
        .ra-btn:active { transform: scale(.97); }
        .ra-primary { background: #0f3d22; color: #fff; }
        .ra-primary:hover { background: #0a2b18; }
        .ra-whatsapp { background: #25d366; color: #0a2b18; } /* white on this green is under 2:1 */
        .ra-whatsapp:hover { background: #1fbd5a; }
        .ra-outline { background: transparent; border-color: #0f3d22; color: #0f3d22; }
        .ra-outline:hover { background: #e3f1e7; }
        .ra-line { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; column-gap: 6px; margin-top: 12px; font-size: 13px; color: #57534e; }
        .ra-number { position: relative; display: inline-flex; align-items: center; }
        .ra-number strong { color: #0f3d22; }
        #ra-copy { display: inline-flex; align-items: center; justify-content: center; width: 44px; height: 44px; margin-left: 2px; border: 0; border-radius: 12px; background: transparent; color: #0f3d22; cursor: pointer; }
        #ra-copy:hover { background: #e3f1e7; }
        #ra-copy:active { transform: scale(.94); }
        #ra-copy svg { width: 18px; height: 18px; }
        #ra-copied { position: absolute; top: 100%; left: 50%; transform: translateX(-50%); white-space: nowrap; font-weight: 600; color: #14532d; }
        @media (min-width: 640px) {
            .ra-actions { grid-template-columns: 1fr 1fr; }
            .ra-actions > :first-child:nth-last-child(3) { grid-column: 1 / -1; } /* no WhatsApp number set */
        }
        @media (min-width: 768px) {
            .ra-actions { grid-template-columns: none; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); }
            .ra-actions > :first-child:nth-last-child(3) { grid-column: auto; }
            .ra-btn { gap: 5px; padding: 0 4px; font-size: 12px; } /* the longest label only just fits a quarter of the card */
        }
        @media (prefers-reduced-motion: reduce) { .ra-btn { transition: none; } }

        @media print {
            .no-print  { display: none !important; }
            nav, footer { display: none !important; }
            body       { background: white !important; font-family: 'Noto Sans Bengali', sans-serif; }
            .receipt-card {
                box-shadow: none !important;
                border: 1px solid #e5e7eb !important;
                border-radius: 0 !important;
                max-width: 100% !important;
            }
            .receipt-header { background: #1a1a1a !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .receipt-totals { background: #1a1a1a !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            @page { margin: 1.5cm; size: A4 portrait; }
        }
    </style>
    @include('partials.storefront.site-meta-tags')
    @include('partials.marketing.pixel-head')
</head>
<body class="min-h-screen flex flex-col">
@include('partials.analytics.gtm-body')

@php
    $methodLabels = [
        'cash_on_delivery' => 'ক্যাশ অন ডেলিভারি',
        'bkash'            => 'বিকাশ',
        'rocket'           => 'রকেট',
        'nagad'            => 'নগদ',
    ];
    $paymentStatusLabels = [
        'pending'  => 'পেমেন্ট অপেক্ষায়',
        'verified' => 'পেমেন্ট যাচাই হয়েছে',
        'failed'   => 'পেমেন্ট ব্যর্থ',
    ];
    $addressParts = array_filter([
        $order->division_name, $order->district_name,
        $order->upazila_name, $order->union_name,
    ]);
    $whatsappLink = $whatsappNumber
        ? 'https://wa.me/' . \App\Support\Phone::toWa($whatsappNumber) . '?text=' . rawurlencode('আমার অর্ডার নম্বর: ' . $order->order_number . ' — একটু জানাবেন কি?')
        : null;
@endphp

{{-- Minimal nav (hidden on print) --}}
<nav class="no-print bg-[#0f3d22] py-4 px-5 shadow-lg">
    <div class="max-w-3xl mx-auto flex items-center justify-between">
        <a href="/" class="font-serif-bn text-[#c9a227] text-xl font-bold">{{ $siteName }}</a>
        <a href="/" class="text-green-400 hover:text-[#c9a227] text-xs transition-colors">← হোমে ফিরুন</a>
    </div>
</nav>

<main class="flex-1 py-10 px-4">
    @include('partials.marketing.admin-not-tracked')
    <div class="max-w-2xl mx-auto">

        {{-- Success header (hidden on print — replaced by receipt header) --}}
        <div class="no-print text-center mb-8">
            <div class="check-anim w-20 h-20 rounded-full bg-[#14532d] flex items-center justify-center mx-auto mb-5 shadow-xl">
                <svg class="w-10 h-10 text-[#c9a227]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                </svg>
            </div>
            <h1 class="font-serif-bn text-[#14532d] text-3xl md:text-4xl font-bold mb-2">অর্ডার সম্পন্ন হয়েছে!</h1>
            <p class="text-gray-600 text-sm max-w-sm mx-auto">আপনার অর্ডার সফলভাবে গ্রহণ করা হয়েছে। শীঘ্রই কল করে নিশ্চিত করা হবে।</p>
        </div>

        {{-- Flash messages (e.g. account created) --}}
        @if(session('success'))
        <div class="no-print mb-6 bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-xl text-sm text-center">{{ session('success') }}</div>
        @endif
        @if(session('error'))
        <div class="no-print mb-6 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm text-center">{{ session('error') }}</div>
        @endif

        {{-- Claim the auto-created account: set a password via the canonical signed
             link, and/or save the order + tracking link to your own WhatsApp. --}}
        @if(!empty($needsPassword))
        <div class="no-print mb-6 bg-white rounded-2xl border border-[#c9a227]/40 shadow-sm p-5">
            <h2 class="font-serif-bn text-[#14532d] text-lg font-bold mb-1">অর্ডার ট্র্যাক করুন</h2>
            <p class="text-sm text-gray-600 mb-4">
                এই মোবাইল নম্বর <span class="font-semibold">({{ $order->mobile_number }})</span> দিয়ে আপনার একটি অ্যাকাউন্ট তৈরি হয়েছে।
                একটি পাসওয়ার্ড সেট করলে যেকোনো সময় লগইন করে অর্ডার ট্র্যাক করতে পারবেন।
            </p>
            <div class="flex flex-col sm:flex-row gap-3">
                @if(!empty($setPasswordUrl))
                <a href="{{ $setPasswordUrl }}"
                   class="inline-flex items-center justify-center gap-2 bg-[#14532d] hover:bg-[#0d3520] text-white font-semibold px-6 py-2.5 rounded-lg text-sm transition-colors">
                    🔑 পাসওয়ার্ড সেট করুন
                </a>
                @endif
                @if(!empty($selfWhatsAppUrl))
                <a href="{{ $selfWhatsAppUrl }}" target="_blank" rel="noopener"
                   class="inline-flex items-center justify-center gap-2 bg-[#25D366] hover:bg-[#1ebe5d] text-white font-semibold px-6 py-2.5 rounded-lg text-sm transition-colors">
                    💬 WhatsApp-এ পাঠান
                </a>
                @endif
            </div>
            <p class="text-xs text-gray-400 mt-3">“WhatsApp-এ পাঠান”-এ ক্লিক করলে আপনার নিজের নম্বরে অর্ডারের তথ্য, ট্র্যাকিং ও PDF ইনভয়েস লিংক চলে যাবে — সংরক্ষণ করে রাখতে পারবেন।</p>
        </div>
        @elseif(!empty($hasPassword) && !auth()->check())
        <div class="no-print mb-6 bg-white rounded-2xl border border-green-100 shadow-sm p-5 text-center">
            <p class="text-sm text-gray-600 mb-3">এই মোবাইল নম্বরে আপনার একটি অ্যাকাউন্ট আছে। লগইন করে সব অর্ডার ট্র্যাক করুন।</p>
            <a href="{{ route('customer.login') }}?redirect={{ urlencode(route('order.success', $order->order_number, false)) }}"
               class="inline-block bg-[#14532d] hover:bg-[#0d3520] text-white font-semibold px-6 py-2.5 rounded-lg text-sm transition-colors">লগইন করুন</a>
        </div>
        @elseif(auth()->check())
        <div class="no-print mb-6 text-center">
            <a href="{{ route('customer.orders.index') }}" class="inline-block text-sm text-[#14532d] font-semibold underline">আমার অর্ডারসমূহ দেখুন →</a>
        </div>
        @endif

        {{-- Receipt / Order card --}}
        <div class="receipt-card bg-white rounded-2xl shadow-lg border border-green-100 overflow-hidden mb-6">

            {{-- Receipt header --}}
            <div class="receipt-header bg-[#0f3d22] px-6 py-5">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="font-serif-bn text-[#c9a227] font-bold text-lg">{{ $siteName }}</p>
                        <p class="text-green-400 text-xs mt-0.5">অর্ডার রসিদ / Order Receipt</p>
                    </div>
                    <div class="text-right">
                        <p class="font-serif-bn text-[#c9a227] font-bold text-base">{{ $order->order_number }}</p>
                        <p class="text-green-400 text-[10px] mt-0.5">{{ $order->created_at->format('d M Y, h:i A') }}</p>
                    </div>
                </div>
            </div>

            {{-- Customer info --}}
            <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm border-b border-gray-100">
                <div>
                    <div class="text-gray-400 text-[10px] uppercase tracking-wider mb-0.5">নাম</div>
                    <div class="text-gray-800 font-semibold">{{ $order->customer_name }}</div>
                </div>
                <div>
                    <div class="text-gray-400 text-[10px] uppercase tracking-wider mb-0.5">মোবাইল</div>
                    <div class="text-gray-800 font-semibold">{{ $order->mobile_number }}</div>
                </div>
                @if($order->alternative_number)
                <div>
                    <div class="text-gray-400 text-[10px] uppercase tracking-wider mb-0.5">বিকল্প নম্বর</div>
                    <div class="text-gray-800">{{ $order->alternative_number }}</div>
                </div>
                @endif
                @if(count($addressParts))
                <div class="sm:col-span-2">
                    <div class="text-gray-400 text-[10px] uppercase tracking-wider mb-0.5">বিভাগ / জেলা / উপজেলা</div>
                    <div class="text-gray-700">{{ implode(' › ', $addressParts) }}</div>
                </div>
                @endif
                @if($order->delivery_zone_name || $order->delivery_location_name)
                <div class="sm:col-span-2">
                    <div class="text-gray-400 text-[10px] uppercase tracking-wider mb-0.5">ডেলিভারি এলাকা</div>
                    <div class="text-gray-700 font-semibold">
                        {{ implode(', ', array_filter([$order->delivery_location_name, $order->delivery_zone_name])) }}
                    </div>
                </div>
                @endif
                <div class="sm:col-span-2">
                    <div class="text-gray-400 text-[10px] uppercase tracking-wider mb-0.5">বাড়ি / রাস্তা</div>
                    <div class="text-gray-800 font-semibold">{{ $order->full_address }}</div>
                </div>
                @if($order->order_note)
                <div class="sm:col-span-2">
                    <div class="text-gray-400 text-[10px] uppercase tracking-wider mb-0.5">বিশেষ নির্দেশনা</div>
                    <div class="text-gray-600 italic">{{ $order->order_note }}</div>
                </div>
                @endif
            </div>

            {{-- Items table --}}
            <div class="border-b border-gray-100">
                <div class="bg-gray-50 px-6 py-2.5">
                    <h3 class="text-[#14532d] text-[10px] font-bold uppercase tracking-widest">অর্ডার তালিকা</h3>
                </div>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100">
                            <th class="px-6 py-2 text-left text-[10px] text-gray-400 uppercase tracking-wider font-medium">পণ্য</th>
                            <th class="px-6 py-2 text-center text-[10px] text-gray-400 uppercase tracking-wider font-medium">পরিমাণ</th>
                            <th class="px-6 py-2 text-right text-[10px] text-gray-400 uppercase tracking-wider font-medium">মূল্য</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order->items as $item)
                        <tr class="border-b border-gray-50 last:border-0">
                            <td class="px-6 py-3 font-serif-bn text-[#14532d] font-bold">{{ $item->product_name }}</td>
                            <td class="px-6 py-3 text-center text-gray-500 text-xs">
                                @if($item->quantity_gram >= 1000)
                                    {{ $item->quantity_gram / 1000 }} কেজি
                                @else
                                    {{ $item->quantity_gram }} গ্রাম
                                @endif
                            </td>
                            <td class="px-6 py-3 text-right font-bold text-[#c9a227] font-serif-bn">৳{{ number_format($item->unit_price, 0) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Totals --}}
            <div class="receipt-totals bg-[#0f3d22] px-6 py-5 space-y-2">
                <div class="flex justify-between text-sm text-green-400">
                    <span>সাবটোটাল</span>
                    <span>৳{{ number_format($order->subtotal, 0) }}</span>
                </div>
                <div class="flex justify-between text-sm text-green-400">
                    <span>প্যাকেজিং চার্জ</span>
                    <span>৳{{ number_format($order->packaging_cost, 0) }}</span>
                </div>
                <div class="flex justify-between text-sm text-green-400">
                    <span>ডেলিভারি চার্জ</span>
                    <span>{{ $order->delivery_charge > 0 ? '৳'.number_format($order->delivery_charge, 0) : 'ফ্রি' }}</span>
                </div>
                @if($order->cod_charge)
                <div class="flex justify-between text-sm text-green-400">
                    <span>COD চার্জ</span>
                    <span>৳{{ number_format($order->cod_charge, 0) }}</span>
                </div>
                @endif
                @if($order->payment_discount > 0)
                <div class="flex justify-between text-sm text-[#c9a227]">
                    <span>পেমেন্ট ডিসকাউন্ট</span>
                    <span>- ৳{{ number_format($order->payment_discount, 0) }}</span>
                </div>
                @endif
                <div class="gold-rule opacity-30 my-1"></div>
                <div class="flex justify-between font-bold text-[#c9a227] font-serif-bn text-xl">
                    <span>সর্বমোট</span>
                    <span>৳{{ number_format($order->grand_total, 0) }}</span>
                </div>

                <div class="pt-2 space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="text-green-400 text-xs">পেমেন্ট পদ্ধতি:</span>
                        <span class="text-green-300 text-xs font-semibold">{{ $methodLabels[$order->payment_method] ?? $order->payment_method }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-green-400 text-xs">পেমেন্ট স্ট্যাটাস:</span>
                        <span class="text-green-300 text-xs font-semibold">{{ $paymentStatusLabels[$order->payment_status] ?? $order->payment_status }}</span>
                    </div>
                    @if($order->estimated_delivery)
                    <div class="flex items-center gap-2">
                        <span class="text-green-400 text-xs">আনুমানিক ডেলিভারি:</span>
                        <span class="text-green-300 text-xs font-semibold">{{ $order->estimated_delivery }}</span>
                    </div>
                    @endif
                    @if($order->transaction_id)
                    <div class="flex items-center gap-2">
                        <span class="text-green-400 text-xs">TrxID:</span>
                        <span class="text-green-300 text-xs font-mono">{{ $order->transaction_id }}</span>
                    </div>
                    @endif
                </div>
            </div>

            {{-- Print footer (visible only on print) --}}
            <div class="hidden print:block px-6 py-3 bg-gray-50 border-t border-gray-200">
                <p class="text-xs text-gray-400 text-center">প্রিন্ট তারিখ: {{ now()->format('d M Y, h:i A') }} — {{ $siteName }}</p>
            </div>
        </div>

        {{-- Action buttons (hidden on print). Styles: .ra-* in <head>. --}}
        <div class="no-print ra-actions">
            <a href="{{ route('track-order') }}?order_number={{ urlencode($order->order_number) }}" class="ra-btn ra-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                <span>অর্ডার ট্র্যাক করুন</span>
            </a>

            @if($whatsappLink)
            <a href="{{ $whatsappLink }}" target="_blank" rel="noopener" class="ra-btn ra-whatsapp">
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>
                <span>WhatsApp-এ যোগাযোগ</span>
            </a>
            @endif

            <button type="button" onclick="window.print()" class="ra-btn ra-outline">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6"/><rect x="6" y="14" width="12" height="8" rx="1"/></svg>
                <span>রসিদ প্রিন্ট করুন</span>
            </button>

            <a href="/" class="ra-btn ra-outline">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
                <span>হোম পেজে ফিরুন</span>
            </a>
        </div>

        <div class="no-print ra-line">
            <span>এই অর্ডার নম্বরটি সংরক্ষণ করুন:</span>
            <span class="ra-number"><strong id="ra-number">{{ $order->order_number }}</strong>
            <button type="button" id="ra-copy" aria-label="অর্ডার নম্বর কপি করুন" title="কপি করুন">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="8" width="14" height="14" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
            </button>
            <span id="ra-copied" role="status"></span></span>
        </div>
        <script>
        document.getElementById('ra-copy').addEventListener('click', async function () {
            const number = document.getElementById('ra-number'), status = document.getElementById('ra-copied');
            let ok = false;
            try { await navigator.clipboard.writeText(number.textContent); ok = true; } catch (e) {
                // Older or in-app browsers: select the number and use the classic copy command.
                const range = document.createRange(), selection = window.getSelection();
                range.selectNodeContents(number); selection.removeAllRanges(); selection.addRange(range);
                try { ok = document.execCommand('copy'); } catch (e2) {}
                if (ok) selection.removeAllRanges(); // otherwise it stays selected for a manual copy
            }
            status.textContent = ok ? 'কপি হয়েছে' : 'নম্বরটি চেপে ধরে কপি করুন';
            clearTimeout(this.timer);
            this.timer = setTimeout(function () { status.textContent = ''; }, 2500);
        });
        </script>

    </div>
</main>

<footer class="no-print bg-[#0f3d22] py-6 px-5 mt-8">
    <p class="text-center text-green-700 text-xs">&copy; {{ date('Y') }} {{ $siteName }} — সমস্ত অধিকার সংরক্ষিত।</p>
</footer>

@include('partials.marketing.pixel-events')
@include('partials.analytics.gtm-events')
</body>
</html>
