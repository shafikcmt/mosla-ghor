<!DOCTYPE html>
<html lang="bn">
<head>
    @include('partials.analytics.gtm-head', ['gtmPageType' => 'not_found'])
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>পেজ পাওয়া যায়নি — মসলামার্ট</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 min-h-screen flex items-center justify-center p-4">
@include('partials.analytics.gtm-body')
<div class="w-full max-w-md text-center">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-8">
        <div class="text-6xl font-black text-gray-200 mb-2">404</div>
        <h1 class="text-xl font-bold text-gray-800 mb-2">পেজ পাওয়া যায়নি</h1>
        <p class="text-gray-500 text-sm mb-6">আপনি যে পেজটি খুঁজছেন তা পাওয়া যাচ্ছে না।</p>
        <a href="{{ url('/') }}"
           class="inline-block bg-[#14532d] hover:bg-[#166534] text-white font-semibold px-6 py-2.5 rounded-xl text-sm transition-colors">
            হোম পেজে যান
        </a>
    </div>
</div>
</body>
</html>
