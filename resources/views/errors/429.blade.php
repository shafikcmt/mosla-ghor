<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>একটু অপেক্ষা করুন</title>
    @include('partials.tw3-compat')
</head>
<body class="bg-gray-50 min-h-screen flex items-center justify-center p-4">
<div class="w-full max-w-md text-center">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-8">
        <div class="text-5xl mb-4">⏳</div>
        <h1 class="text-2xl font-bold text-gray-800 mb-2">একটু অপেক্ষা করুন</h1>
        <p class="text-gray-600 mb-2">অল্প সময়ে অনেকবার চেষ্টা হয়েছে।</p>
        <p class="text-gray-500 text-sm mb-6">এক মিনিট পর আবার চেষ্টা করুন।</p>
        <div class="flex gap-3 justify-center">
            <button onclick="history.back()"
                    class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-6 py-2.5 rounded-xl text-sm transition-colors">
                ← ফিরে যান
            </button>
            <a href="{{ url('/') }}"
               class="border border-gray-200 text-gray-600 hover:bg-gray-50 font-semibold px-6 py-2.5 rounded-xl text-sm transition-colors">
                হোম পেজ
            </a>
        </div>
    </div>
</div>
</body>
</html>
