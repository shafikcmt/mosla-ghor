@php
    $editing = $product?->exists ?? false;
    $prefix = $editorRole . '.products.';
    $retailPrices = $retailPrices ?? collect();
    // "Add another product" shortcuts: admins always; vendors only when they may add products.
    $canAddNew = $editorRole === 'admin' || \App\Http\Controllers\Vendor\ProductController::canAddProducts();
    $peSaved = session('pe_saved');
@endphp
<link rel="stylesheet" href="{{ asset('css/product-editor.css') }}?v=20261229">
<div class="pe" data-product-editor data-upload-url="{{ route($prefix.'uploads') }}">
    <header class="pe-heading">
        <div>
            <a href="{{ route($prefix.'index') }}" class="pe-back">← পণ্য তালিকা</a>
            <h1>{{ $editing ? 'পণ্য সম্পাদনা' : 'নতুন পণ্য' }}</h1>
            <p>{{ $editing ? $product->name_bn : 'তথ্য, ছবি ও বিক্রয়ের মাধ্যম এক জায়গায় সাজান।' }}</p>
        </div>
        @if($editing)
        <div class="pe-heading-actions">
            <span class="pe-status {{ str_starts_with($product->publicationStatus(), 'প্রকাশিত') ? '' : 'is-off' }}">{{ $product->publicationStatus() }}</span>
            @if($product->is_active && (!$product->vendor_id || $product->approval_status === 'approved') && ($product->show_in_retail || $product->show_in_wholesale))
            <a class="pe-button pe-secondary" href="{{ $product->publicUrl($product->isWholesale() ? 'wholesale' : 'retail') }}" target="_blank" rel="noopener">ওয়েবসাইটে দেখুন ↗</a>
            @endif
            @if($canAddNew)<a href="{{ route($prefix.'create') }}" class="pe-button pe-secondary" data-pe-new>+ নতুন পণ্য</a>@endif
        </div>
        @endif
    </header>
    @if(is_array($peSaved) && ! $editing)
    <div class="pe-saved" role="status">
        “{{ $peSaved['name'] ?? '' }}” সংরক্ষিত হয়েছে।
        @if(! empty($peSaved['edit_url']))<a href="{{ $peSaved['edit_url'] }}">সম্পাদনা করুন</a>@endif
    </div>
    @endif
    @if($editing && session('success') && $canAddNew)
    <p class="pe-saved-next"><a href="{{ route($prefix.'create') }}" data-pe-new>+ আরেকটি নতুন পণ্য</a></p>
    @endif
    @if(session('pe_note'))
    <p class="pe-note" role="status">{{ session('pe_note') }}</p>
    @endif
    @if($errors->any())
    <div class="pe-errors" role="alert" tabindex="-1">
        <strong>সংরক্ষণ হয়নি। নিচের তথ্যগুলো ঠিক করুন।</strong>
        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        <p>নিরাপত্তার জন্য নতুন ফাইলগুলো আবার বেছে নিন। আগের সংরক্ষিত ছবি অক্ষত আছে।</p>
    </div>
    @endif
    <form id="product-editor-form" action="{{ $editing ? route($prefix.'update', $product) : route($prefix.'store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @if($editing) @method('PUT') @endif
        {{-- Build of the code that rendered this form (detects tabs opened before a deploy). --}}
        <input type="hidden" name="_build" value="{{ \App\Support\BuildInfo::commit() }}">
        {{-- Sticky toolbar: section links + save buttons are always in reach. --}}
        <div class="pe-actions">
            <nav class="pe-nav" aria-label="পণ্য ফর্মের বিভাগ">
                @foreach(['basic'=>'তথ্য', 'pricing'=>'দাম ও স্টক', 'packs'=>'প্যাক', 'wholesale'=>'পাইকারি', 'media'=>'ছবি', 'variants'=>'ভ্যারিয়েন্ট', 'seo'=>'SEO'] as $anchor=>$label)
                <a href="#pe-{{ $anchor }}" @if($anchor === 'packs') data-channel-section="retail" @elseif($anchor === 'wholesale') data-channel-section="wholesale" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            {{-- Primary first in the DOM so pressing Enter keeps today's behaviour. --}}
            <button type="submit" class="pe-button pe-primary" data-pe-submit>{{ $editing ? 'পরিবর্তন সংরক্ষণ' : 'পণ্য তৈরি করুন' }}</button>
            @if($canAddNew)
            <button type="submit" name="after_save" value="new" class="pe-button pe-secondary" data-pe-submit>সংরক্ষণ করে নতুন পণ্য যোগ করুন</button>
            @endif
        </div>
        @include($editorRole.'.products._form')
    </form>
    @if($editing)
    <details class="pe-danger">
        <summary>পণ্য মুছে ফেলার অপশন</summary>
        <form method="POST" action="{{ route($prefix.'destroy', $product) }}" onsubmit="return confirm('পণ্যটি স্থায়ীভাবে মুছে ফেলবেন? প্রকাশ বন্ধ করতে সক্রিয় অপশন বন্ধ করতে পারেন।')">
            @csrf @method('DELETE')
            <p>শুধু ওয়েবসাইট থেকে সরাতে পণ্যটি নিষ্ক্রিয় করুন।</p>
            <button class="pe-button pe-secondary" type="submit">পণ্য মুছুন</button>
        </form>
    </details>
    @endif
</div>
<script src="{{ asset('js/product-editor.js') }}?v=20261229" defer></script>
