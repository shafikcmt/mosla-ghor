{{-- Marked placeholder: rendered only for a signed-in admin, never for customers. --}}
@if(\App\Support\StoreSettings::viewerIsAdmin())
<p class="mt-2 rounded-lg border border-dashed border-amber-500 bg-amber-50 px-3 py-2 text-xs text-amber-900">⚠ [পূরণ করুন] {{ $todo }} — <a href="{{ $todoUrl }}" class="underline font-semibold">অ্যাডমিনে লিখুন</a>। এই বক্স শুধু অ্যাডমিন দেখেন।</p>
@endif
