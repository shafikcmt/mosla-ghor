<!DOCTYPE html>
<html lang="bn">
<head>
    @include('partials.analytics.gtm-head')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.storefront.seo', ['pageTitle' => trim($__env->yieldContent('title')), 'fullTitle' => trim($__env->yieldContent('seo_title')), 'pageDescription' => trim($__env->yieldContent('meta_description'))])

    @include('partials.tw3-compat')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Serif+Bengali:wght@400;600;700&family=Noto+Sans+Bengali:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --green-deep : #0f3d22;
            --green-main : #14532d;
            --green-mid  : #166534;
            --gold       : #c9a227;
            --gold-light : #e2bb45;
            --cream      : #fef9ee;
        }
        body           { font-family: 'Noto Sans Bengali', sans-serif; background: var(--cream); color: #1c1917; }
        .font-serif-bn { font-family: 'Noto Serif Bengali', serif; }
        .gold-rule     { height: 1px; background: linear-gradient(90deg, transparent, var(--gold), transparent); }
        .btn-gold {
            background: linear-gradient(135deg, var(--gold) 0%, var(--gold-light) 50%, var(--gold) 100%);
            background-size: 200% auto;
            transition: background-position .4s ease, box-shadow .2s;
        }
        .btn-gold:hover { background-position: right center; box-shadow: 0 8px 24px rgba(201,162,39,.45); }

        /* Leave room for the app-like mobile bottom navigation (lg:hidden). */
        @media (max-width: 1023px) { body { padding-bottom: calc(74px + env(safe-area-inset-bottom)); } }
    </style>

    @include('partials.storefront.product-media-assets')
    @yield('head')
    @include('partials.storefront.site-meta-tags')
    @include('partials.marketing.pixel-head')
</head>
<body class="min-h-screen flex flex-col">
@include('partials.analytics.gtm-body')

{{-- Header (shared, responsive storefront navbar) --}}
@include('partials.storefront.navbar')

{{-- Main --}}
<main class="flex-1 w-full">
    <div class="max-w-6xl mx-auto px-4 py-6">

        {{-- Flash messages --}}
        @if(session('success'))
        <div class="mb-4 bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-lg text-sm">
            {{ session('success') }}
        </div>
        @endif
        @if(session('error'))
        <div class="mb-4 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg text-sm">
            {{ session('error') }}
        </div>
        @endif
        @if($errors->any())
        <div class="mb-4 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg text-sm">
            <ul class="space-y-0.5">@foreach($errors->all() as $e)<li>• {{ $e }}</li>@endforeach</ul>
        </div>
        @endif

        @yield('content')
    </div>
</main>

{{-- Footer --}}
<footer class="bg-[#0f3d22] text-green-200 mt-10">
    <div class="gold-rule"></div>
    <div class="max-w-6xl mx-auto px-4 py-6 text-center text-xs space-y-3">
        <div class="flex flex-wrap justify-center gap-4 text-green-300">
            <a href="/" class="hover:text-[#c9a227] transition-colors">হোম</a>
            <a href="/#products" class="hover:text-[#c9a227] transition-colors">পণ্য</a>
            <a href="{{ route('faq') }}" class="hover:text-[#c9a227] transition-colors">সাধারণ প্রশ্নোত্তর</a>
            <a href="/#contact" class="hover:text-[#c9a227] transition-colors">যোগাযোগ</a>
            <a href="{{ route('legal.privacy') }}" class="hover:text-[#c9a227] transition-colors">গোপনীয়তা নীতি</a>
            <a href="{{ route('legal.terms') }}" class="hover:text-[#c9a227] transition-colors">শর্তাবলি</a>
            <a href="{{ route('legal.refund') }}" class="hover:text-[#c9a227] transition-colors">রিটার্ন ও রিফান্ড</a>
            <a href="{{ route('legal.delivery') }}" class="hover:text-[#c9a227] transition-colors">ডেলিভারি নীতি</a>
            <a href="{{ route('legal.about') }}" class="hover:text-[#c9a227] transition-colors">আমাদের সম্পর্কে</a>
        </div>
        <div>© {{ date('Y') }} {{ $siteName }} — খাঁটি মশলার আস্থার দোকান।</div>
    </div>
</footer>

{{-- Toast container --}}
<div id="ms-toast" class="fixed top-4 left-1/2 -translate-x-1/2 z-[200] hidden bg-[#14532d] text-white text-sm px-4 py-2.5 rounded-xl shadow-lg"></div>

{{-- Shared Mini-Cart drawer + enquiry-bag store (works for guests across pages).
     Float button suppressed — the mobile bottom nav already exposes the bag. --}}
@php($msHideFloat = true)
@include('partials.mini-cart')
@include('partials.storefront.quick-enquiry-modal')

{{-- App-like mobile/tablet bottom navigation --}}
@include('partials.bottom-nav')

@yield('scripts')
@include('partials.marketing.pixel-events')
<script src="{{ asset('js/image-resize.js') }}?v=20260930" {{ \App\Support\ServerLimits::scriptAttributes() }} defer></script>
@include('partials.analytics.gtm-events')
</body>
</html>
