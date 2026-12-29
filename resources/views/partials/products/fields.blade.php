@php
    $retail = (bool) old('show_in_retail', $product?->show_in_retail ?? true);
    $wholesale = (bool) old('show_in_wholesale', $product?->show_in_wholesale ?? false);
@endphp
<div class="pe-layout">
<div class="pe-main">
<section class="pe-card" id="pe-basic">
    <div class="pe-section-title"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 6.25v13m0-13C10.8 5.5 9.2 5 7.5 5S4.2 5.5 3 6.25v13C4.2 18.5 5.8 18 7.5 18s3.3.5 4.5 1.25m0-13C13.2 5.5 14.8 5 16.5 5s3.3.5 4.5 1.25v13C19.8 18.5 18.2 18 16.5 18s-3.3.5-4.5 1.25"/></svg><div><h2>পণ্যের পরিচয়</h2><p>সহজ নাম ও পরিষ্কার বিবরণ দিয়ে শুরু করুন।</p></div></div>
    <div class="pe-grid">
        <label>পণ্যের বাংলা নাম <span class="pe-required">*</span><input name="name_bn" value="{{ old('name_bn', $product?->name_bn) }}" maxlength="255" required autocomplete="off"></label>
        <label>ইংরেজি নাম <span class="pe-hint">ঐচ্ছিক</span><input name="name_en" value="{{ old('name_en', $product?->name_en) }}" maxlength="255"></label>
        <label class="pe-wide">সংক্ষিপ্ত বিবরণ<textarea name="short_description" maxlength="500" rows="2">{{ old('short_description', $product?->short_description) }}</textarea><small>কার্ড ও SEO বিবরণে ব্যবহার হয়। সর্বোচ্চ ৫০০ অক্ষর।</small></label>
        <label class="pe-wide">বিস্তারিত বিবরণ<textarea name="description" rows="4" maxlength="50000">{{ old('description', $product?->description) }}</textarea></label>
    </div>
</section>
<section class="pe-card" id="pe-pricing">
    <div class="pe-section-title"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h.01M7 3h5a2 2 0 011.4.6l7 7a2 2 0 010 2.8l-7 7a2 2 0 01-2.8 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/></svg><div><h2>দাম ও ইনভেন্টরি</h2><p>পণ্যের বর্তমান স্টক ও খুচরা প্যাকের ভিত্তিমূল্য।</p></div></div>
    <div class="pe-grid">
        <fieldset data-channel-section="retail" @if(!$retail) hidden disabled @endif>
            <label>১ কেজির ভিত্তিমূল্য (৳) <span class="pe-required">*</span><input type="number" name="retail_price_1kg" value="{{ old('retail_price_1kg', $product?->retail_price_1kg) }}" step="0.01" min="0.01" max="99999999.99" required><small>এটি থেকে বিদ্যমান নিয়মে খুচরা প্যাকের দাম হিসাব হবে।</small></label>
        </fieldset>
        <label>খুচরা স্টক (কেজি) <span class="pe-required">*</span><input type="number" name="stock" value="{{ old('stock', $product?->stock ?? 0) }}" min="0" step="0.001" max="999999999" required><small>গ্রামও লেখা যায় — ২৫০ গ্রাম = 0.25</small></label>
    </div>
    @if($editorRole === 'vendor' || $product?->vendor_id)
    <details class="pe-details"><summary>অতিরিক্ত ইনভেন্টরি তথ্য</summary>
        <div class="pe-grid pe-grid-3">
            @foreach(['sku'=>'SKU', 'brand'=>'ব্র্যান্ড', 'category'=>'পুরোনো ক্যাটাগরি লেবেল'] as $key=>$label)
            <label>{{ $label }}<input name="{{ $key }}" value="{{ old($key, $product?->{$key}) }}" maxlength="100"></label>
            @endforeach
            <label>ইনভেন্টরি একক<select name="unit">@foreach(\App\Models\Product::UNITS as $unit)<option value="{{ $unit }}" @selected(old('unit', $product?->unit ?? 'kg') === $unit)>{{ $unit }}</option>@endforeach</select></label>
            @foreach(['purchase_price'=>'ক্রয় মূল্য (৳)', 'selling_price'=>'POS বিক্রয় মূল্য (৳)', 'low_stock_threshold'=>'কম স্টকের সীমা'] as $key=>$label)
            <label>{{ $label }}<input type="number" name="{{ $key }}" value="{{ old($key, $product?->{$key}) }}" min="0" step="{{ $key === 'low_stock_threshold' ? '0.001' : '0.01' }}"></label>
            @endforeach
        </div>
        @if($product?->stock_qty !== null)<p>আলাদা ইনভেন্টরি স্টক: {{ $product->stock_qty }} {{ $product->unit }}। এটি স্টক ব্যবস্থাপনা পেজ থেকে বদলান।</p>@endif
    </details>
    @endif
</section>
<fieldset class="pe-card" id="pe-packs" data-channel-section="retail" @if(!$retail) hidden disabled @endif>
    <div class="pe-section-title"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg><div><h2>খুচরা প্যাক সাইজ ও দাম</h2><p>বিক্রয় মাধ্যম বদলালেও আগের প্যাক ও ম্যানুয়াল দাম মুছে যাবে না।</p></div></div>
    @include('partials.products.retail-packs')
</fieldset>
<fieldset class="pe-card" id="pe-wholesale" data-channel-section="wholesale" @if(!$wholesale) hidden disabled @endif>
    <div class="pe-section-title"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6M9 10h.01M15 10h.01"/></svg><div><h2>পাইকারি সেটিং</h2><p>ক্রেতার enquiry ও কোটেশনের জন্য প্রয়োজনীয় তথ্য।</p></div></div>
    <label class="pe-switch"><input type="hidden" name="wholesale_enquiry_enabled" value="0"><input type="checkbox" name="wholesale_enquiry_enabled" value="1" @checked(old('wholesale_enquiry_enabled', $product?->wholesale_enquiry_enabled ?? true))><span>পাইকারি enquiry গ্রহণ করুন</span></label>
    <div class="pe-grid pe-grid-3">
        <label>সর্বনিম্ন অর্ডার (MOQ)<input type="number" name="min_order_quantity" value="{{ old('min_order_quantity', $product?->min_order_quantity) }}" min="0" step="0.01"></label>
        <label>MOQ একক<select name="min_order_unit">@foreach(['kg'=>'কেজি', 'gram'=>'গ্রাম', 'pcs'=>'পিস', 'piece'=>'পিস (পুরোনো)', 'bag'=>'ব্যাগ', 'carton'=>'কার্টন', 'packet'=>'প্যাকেট'] as $unit=>$label)<option value="{{ $unit }}" @selected(old('min_order_unit', $product?->min_order_unit ?? 'kg') === $unit)>{{ $label }}</option>@endforeach</select></label>
        <label>ডেলিভারির সময়<input name="delivery_time" value="{{ old('delivery_time', $product?->delivery_time) }}" maxlength="255" placeholder="যেমন: ৩–৫ দিন"></label>
        <label>পেমেন্টের শর্ত<input name="payment_terms" value="{{ old('payment_terms', $product?->payment_terms) }}" maxlength="255" placeholder="যেমন: ৩০% অগ্রিম"></label>
        <label>পাইকারি দাম (৳ / কেজি) <span class="pe-hint">ঐচ্ছিক</span><input type="number" name="wholesale_price_1kg" value="{{ old('wholesale_price_1kg', $product?->wholesale_price_1kg) }}" min="0" step="0.01" max="99999999.99"><small>ওয়েবসাইটে দেখায় না (পাইকারি enquiry-ভিত্তিক থাকে)। প্রাইস বোর্ড, কোটেশন ও Facebook বটের উত্তরে ব্যবহার হয়।</small></label>
    </div>
    @include('partials.products.unit-conversions')
</fieldset>
<section class="pe-card" id="pe-media">
    <div class="pe-section-title"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16l4.6-4.6a2 2 0 012.8 0L16 16m-2-2l1.6-1.6a2 2 0 012.8 0L20 14M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg><div><h2>পণ্যের ছবি ও ভিডিও</h2><p>নতুন ফাইল না দিলে আগের ছবিই থাকবে। মুছতে হলে আলাদাভাবে নির্বাচন করুন।</p></div></div>
    @include('partials.products.media')
</section>
<section class="pe-card" id="pe-variants">
    <div class="pe-section-title"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h7"/></svg><div><h2>ভ্যারিয়েন্ট <small>ঐচ্ছিক</small></h2><p>ব্র্যান্ড, সাইজ বা গ্রেড—প্রতিটি ধরন আলাদা কার্ডে সাজান।</p></div></div>
    @include('partials.products.variants')
</section>
<section class="pe-card" id="pe-seo">
    <div class="pe-section-title"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg><div><h2>SEO ও ট্যাগ</h2><p>Google ও সোশ্যাল মিডিয়ায় পণ্যটি কীভাবে দেখাবে তা ঠিক করুন।</p></div></div>
    @php
        $seoAutoTitle = $product?->display_name ?: 'পণ্যের নাম';
        $seoAutoDesc = $product ? \Illuminate\Support\Str::limit(strip_tags($product->short_description ?: $product->description ?: $product->display_name), 155) : 'সংক্ষিপ্ত বিবরণ থেকে স্বয়ংক্রিয়ভাবে তৈরি হবে';
        $seoAutoKeywords = $product?->tags->pluck('name')->implode(', ') ?: 'খালি রাখলে ট্যাগগুলো ব্যবহার হবে';
        $seoBaseUrl = url('/products').'/';
        $ogUrl = \App\Support\ProductMedia::url($product?->og_image);
    @endphp
    <div class="pe-seo" data-seo data-site-name="{{ $siteName ?? config('app.name') }}" data-base-url="{{ $seoBaseUrl }}">
        <div class="pe-seo-fields">
    <label>পণ্যের লিংক (Slug)<input name="slug" value="{{ old('slug', $product?->slug) }}" maxlength="255" placeholder="যেমন: whole-cumin"><small>{{ $product ? 'আগের লিংক ঠিক রাখতে প্রয়োজন ছাড়া বদলাবেন না।' : 'খালি রাখলে নাম থেকে একটি লিংক তৈরি হবে।' }}</small></label>
    @php $tagValues = old('tags', $product?->tags->pluck('name')->all() ?? []); @endphp
    <label for="pe-tags">Product Tags</label>
    <textarea id="pe-tags" name="tags" rows="2" data-tag-source placeholder="জিরা, মসলা, Cumin, Whole Spice">{{ is_array($tagValues) ? implode(', ', $tagValues) : $tagValues }}</textarea>
    <div class="pe-tag-editor" data-tags hidden>
        <div data-tag-list class="pe-tag-list" aria-label="যোগ করা ট্যাগ"></div>
        <label class="pe-sr-only" for="pe-tag-input">নতুন ট্যাগ</label>
        <input id="pe-tag-input" data-tag-input placeholder="ট্যাগ লিখে Enter বা কমা চাপুন" autocomplete="off" maxlength="80">
        <button type="button" class="pe-button pe-secondary" data-tag-add>যোগ করুন</button>
    </div>
    <small>সর্বোচ্চ ২০টি ট্যাগ, প্রতিটি ৮০ অক্ষর। একই ট্যাগ একবারই সংরক্ষণ হবে।</small>
        <label>Meta Title
            <input name="meta_title" value="{{ old('meta_title', $product?->meta_title) }}" maxlength="70" placeholder="{{ $seoAutoTitle }}" data-seo-count="60">
            <small><span data-seo-counter>০</span>/৬০ অক্ষর প্রস্তাবিত · দিলে এটিই পুরো পেজ টাইটেল হবে</small>
        </label>
        <label>Meta Description
            <textarea name="meta_description" rows="3" maxlength="170" placeholder="{{ $seoAutoDesc }}" data-seo-count="155">{{ old('meta_description', $product?->meta_description) }}</textarea>
            <small><span data-seo-counter>০</span>/১৫৫ অক্ষর প্রস্তাবিত</small>
        </label>
        <label>Meta Keywords
            <input name="meta_keywords" value="{{ old('meta_keywords', $product?->meta_keywords) }}" maxlength="255" placeholder="{{ $seoAutoKeywords }}">
            <small>কমা দিয়ে লিখুন। খালি রাখলে ট্যাগগুলো ব্যবহার হবে।</small>
        </label>
        </div>
        <div class="pe-seo-side">
        <div class="pe-serp" aria-label="Google সার্চ প্রিভিউ">
            <small class="pe-serp-label">Google-এ যেমন দেখাবে</small>
            <span class="pe-serp-url" data-serp-url>{{ $seoBaseUrl }}{{ $product?->slug }}</span>
            <span class="pe-serp-title" data-serp-title>{{ $product?->meta_title ?: $seoAutoTitle.' — '.($siteName ?? config('app.name')) }}</span>
            <span class="pe-serp-desc" data-serp-desc>{{ $product?->meta_description ?: $seoAutoDesc }}</span>
        </div>
        <div data-media-preview>
            <h3>Social Share ছবি</h3>
            <img data-preview src="{{ $ogUrl }}" alt="বর্তমান Social Share ছবি" class="pe-og-preview" @if(!$ogUrl) hidden @endif>
            @if($ogUrl)
            <label class="pe-check pe-remove"><input type="checkbox" name="remove_og_image" value="1" @checked(old('remove_og_image'))> বর্তমান ছবি মুছুন</label>
            @endif
            <label>ছবি {{ $ogUrl ? 'বদলান' : 'যোগ করুন' }}<input type="file" name="og_image_file" accept="image/jpeg,image/png,image/webp" data-preview-input data-async-upload="og" data-token-name="og_image_token" {{ \App\Support\ImageOptimizer::inputAttributes('og') }}></label>
@include('partials.products.upload-tokens', ['name' => 'og_image_token', 'oldKey' => 'og_image_token', 'kind' => 'og'])
            <small>Facebook/WhatsApp-এ শেয়ার করলে দেখাবে। নিজে থেকে 1200×630 JPEG হবে · JPG / PNG / WebP · সর্বোচ্চ ১০ MB। খালি রাখলে মূল ছবি ব্যবহার হবে।</small>
            <label>শেয়ার ছবির বিবরণ (alt) <span class="pe-hint">ঐচ্ছিক</span><input name="og_image_alt" maxlength="255" value="{{ old('og_image_alt', $product?->og_image_alt) }}" placeholder="খালি রাখলে মূল ছবির বিবরণ / পণ্যের নাম"></label>
        </div>
        </div>
        @if($editorRole === 'admin')
        <details class="pe-details" @if(old('canonical_url', $product?->canonical_url) || old('meta_robots', $product?->meta_robots)) open @endif>
            <summary>Advanced (শুধু অ্যাডমিন)</summary>
            <div class="pe-grid">
                <label>Canonical URL
                    <input type="url" name="canonical_url" value="{{ old('canonical_url', $product?->canonical_url) }}" maxlength="255" placeholder="{{ $product ? $product->seoCanonical() : $seoBaseUrl.'…' }}">
                    <small>ডুপ্লিকেট পেজ না থাকলে খালি রাখুন।</small>
                </label>
                <label>Robots
                    <select name="meta_robots">
                        <option value="">ডিফল্ট (সার্চে দেখাবে)</option>
                        @foreach(\App\Models\Product::META_ROBOTS as $robots)
                        <option value="{{ $robots }}" @selected(old('meta_robots', $product?->meta_robots) === $robots)>{{ $robots }}</option>
                        @endforeach
                    </select>
                    <small>noindex দিলে পণ্যটি Google সার্চে দেখাবে না।</small>
                </label>
            </div>
        </details>
        @endif
    </div>
    <p class="pe-note">যে ঘর খালি রাখবেন, সেটির মান পণ্যের নাম, বিবরণ, ট্যাগ ও ছবি থেকে স্বয়ংক্রিয়ভাবে তৈরি হবে।</p>
</section>
</div>
<aside class="pe-side" aria-label="প্রকাশ ও বিক্রয় মাধ্যম">
    <div class="pe-card pe-preview" data-live-preview>
        @php $previewUrl = \App\Support\ProductMedia::url($product?->main_image); @endphp
        <div class="pe-preview-img"><img data-live-img src="{{ $previewUrl }}" alt="" @if(!$previewUrl) hidden @endif><span>ছবি নেই</span></div>
        <div>
            <strong data-live-name>{{ $product?->name_bn ?: 'পণ্যের নাম' }}</strong>
            <span data-live-price></span>
        </div>
    </div>
    <section class="pe-card" id="pe-publishing">
        <h2>প্রকাশের অবস্থা</h2>
        <label class="pe-switch"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product?->is_active ?? true))><span>পণ্য সক্রিয় রাখুন<small>বন্ধ করলে ওয়েবসাইটে দেখাবে না</small></span></label>
        @if($editorRole === 'admin' && $product?->vendor_id)
        <label>Vendor পণ্যের অনুমোদন<select name="approval_status">@foreach(['pending'=>'অপেক্ষায়', 'approved'=>'অনুমোদিত', 'rejected'=>'অনুমোদিত নয়'] as $value=>$label)<option value="{{ $value }}" @selected(old('approval_status', $product->approval_status) === $value)>{{ $label }}</option>@endforeach</select></label>
        @elseif($editorRole === 'vendor')
        <p class="pe-note">পণ্য পেন্ডিং থাকলে অ্যাডমিনকে অনুমোদনের অনুরোধ করুন। শুধু সক্রিয় করলেই অনুমোদন হয় না।</p>
        @endif
    </section>
    <section class="pe-card" id="pe-channels">
        <h2>কোথায় বিক্রি করবেন?</h2>
        <label class="pe-switch"><input type="hidden" name="show_in_retail" value="0"><input type="checkbox" name="show_in_retail" value="1" data-channel="retail" @checked($retail)><span>খুচরা বিক্রয়<small>প্যাকের দাম, কার্ট ও সরাসরি অর্ডার</small></span></label>
        <label class="pe-switch"><input type="hidden" name="show_in_wholesale" value="0"><input type="checkbox" name="show_in_wholesale" value="1" data-channel="wholesale" @checked($wholesale)><span>পাইকারি বিক্রয়<small>পরিমাণ, enquiry ও কোটেশন</small></span></label>
        <p class="pe-channel-message" role="status" aria-live="polite"></p>
    </section>
    <section class="pe-card" id="pe-category">
        @include('partials.category-select', ['selected' => $product?->category_id])
    </section>
</aside>
</div>
