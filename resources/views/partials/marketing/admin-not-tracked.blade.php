{{-- Only a logged-in admin sees this: their own test orders are deliberately not sent to Meta. --}}
@if(auth()->user()?->is_admin && \App\Support\MetaPixel::settings()?->pixel_enabled && ! \App\Support\MetaPixel::trackingAllowed())
<div class="no-print" style="max-width:42rem;margin:0 auto 16px;padding:10px 14px;border:1px solid #fcd34d;border-radius:12px;background:#fffbeb;color:#92400e;font-size:13px;line-height:1.6">
    ⚠ আপনি অ্যাডমিন হিসেবে লগইন করা, তাই এই অর্ডারের কোনো ইভেন্ট Meta-তে যাচ্ছে না। Pixel পরীক্ষা করতে লগআউট করুন বা incognito উইন্ডো ব্যবহার করুন। (শুধু অ্যাডমিন এটা দেখেন)
</div>
@endif
