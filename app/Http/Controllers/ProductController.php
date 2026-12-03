<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductReview;
use App\Models\WholesaleEnquiry;
use App\Notifications\EnquiryReceivedNotification;
use App\Notifications\GuestAccountCreatedNotification;
use App\Support\GuestWholesaleAccount;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProductController extends Controller
{
    /** Public, SEO-friendly RETAIL product detail page (/products/{slug}). */
    public function show(Request $request, Product $product)
    {
        // Honor an explicit wholesale mode (?mode=wholesale / ?tab=wholesale|paykari)
        // and always show wholesale-only products in the enquiry layout.
        if ($product->isPubliclyLive()) {
            $keep = http_build_query($request->except(['mode', 'tab']));
            $qs = $keep !== '' ? '?'.$keep : '';
            // Wholesale-only product: its home is /wholesale/products/{slug} (no duplicate retail URL).
            if ($product->isWholesale()) {
                return redirect()->to(route('customer.wholesale.products.show', $product->slug).$qs, 301);
            }
            // ?mode=wholesale on a retail-only product used to 404 — send it to the retail page.
            if ($this->wantsWholesaleMode($request) && ! $product->show_in_wholesale && $product->show_in_retail) {
                return redirect()->to(route('products.show', $product->slug).$qs, 301);
            }
        }
        $wholesale = $this->wantsWholesaleMode($request) || $product->isWholesale();
        return $this->renderDetail($product, $wholesale);
    }

    /** True when the request explicitly asks for wholesale/paykari mode. */
    protected function wantsWholesaleMode(Request $request): bool
    {
        $mode = strtolower((string) ($request->query('mode') ?? $request->query('tab') ?? ''));
        return in_array($mode, ['wholesale', 'paykari'], true);
    }

    /** Public WHOLESALE product detail page (/wholesale/products/{slug}) — price hidden, enquiry-only. */
    public function showWholesale(Request $request, Product $product)
    {
        // Retail-only product opened on the wholesale URL → its retail page, not a 404.
        if ($product->isPubliclyLive() && ! $product->show_in_wholesale && $product->show_in_retail) {
            $keep = http_build_query($request->except(['mode', 'tab']));
            return redirect()->to(route('products.show', $product->slug).($keep !== '' ? '?'.$keep : ''), 301);
        }
        return $this->renderDetail($product, true);
    }

    /** Shared detail renderer. $wholesaleView forces the price-hidden, enquiry-only layout. */
    protected function renderDetail(Product $product, bool $wholesaleView)
    {
        // Only active products are visible; vendor products must be approved.
        abort_unless(
            $product->is_active
                && ($wholesaleView ? $product->show_in_wholesale : $product->show_in_retail)
                && (is_null($product->vendor_id) || $product->approval_status === 'approved'),
            404
        );

        $product->load([
            'vendor',
            'tags',
            'category.parent',
            'activeRetailPrices',
            'activeWholesalePrices',
            'activeVariants.activePrices',
        ]);

        $retailPrices    = $product->activeRetailPrices;
        $wholesalePrices = $product->activeWholesalePrices;

        // Related products: same category first, then fall back to the latest.
        // Related products must be published in the requested sales channel.
        $relatedWholesale = $wholesaleView || $product->isWholesale();
        $relatedBase = function () use ($product, $relatedWholesale) {
            $q = Product::active()
                ->where('id', '!=', $product->id)
                ->with(['category', 'activeRetailPrices']);
            $q->where($relatedWholesale ? 'show_in_wholesale' : 'show_in_retail', true);
            return $q;
        };

        $relatedProducts = $product->category_id
            ? $relatedBase()->where('category_id', $product->category_id)->limit(8)->get()
            : collect();
        if ($relatedProducts->isEmpty()) {
            $relatedProducts = $relatedBase()->latest('id')->limit(8)->get();
        }

        $reviews     = $product->approvedReviews()->get();
        $avgRating   = $product->averageRating();
        $reviewCount = $reviews->count();

        return view('storefront.product-detail', compact(
            'product', 'retailPrices', 'wholesalePrices', 'relatedProducts', 'relatedWholesale',
            'reviews', 'avgRating', 'reviewCount', 'wholesaleView'
        ));
    }

    /** Public wholesale enquiry bag — manage multiple products and submit one enquiry. */
    public function enquiryBag()
    {
        return view('storefront.enquiry-bag');
    }

    /**
     * Active variants for a set of product IDs (used by the enquiry-bag page to
     * render a per-row variant dropdown). Returns { productId: [{id,name}, …] }.
     */
    public function variantsLookup(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('ids')))
            ->map(fn($v) => (int) trim($v))
            ->filter()
            ->unique()
            ->take(50)
            ->values();

        if ($ids->isEmpty()) {
            return response()->json([]);
        }

        $variants = \App\Models\ProductVariant::whereIn('product_id', $ids)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'product_id', 'name']);

        $map = $variants->groupBy('product_id')->map(
            fn($group) => $group->map(fn($v) => ['id' => $v->id, 'name' => $v->name])->values()
        );

        return response()->json($map);
    }

    /**
     * Active retail pack sizes for the given products (JSON), so the cart drawer can offer a
     * pack-size dropdown on any page. Shape: { productId: { base: [pack…], variants: { variantId: [pack…] } } }
     */
    public function cartPacks(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('ids')))
            ->map(fn ($v) => (int) trim($v))->filter()->unique()->take(20)->values();
        if ($ids->isEmpty()) {
            return response()->json((object) []);
        }

        $prices = \App\Models\ProductPrice::query()
            ->whereIn('product_id', $ids)
            ->where('sell_type', 'retail')
            ->where('is_active', true)
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->orderBy('quantity_gram')
            ->get(['id', 'product_id', 'product_variant_id', 'label', 'quantity_gram', 'final_price']);

        $out = [];
        foreach ($prices as $pr) {
            $pack = ['id' => $pr->id, 'label' => $pr->label, 'quantity_gram' => (int) $pr->quantity_gram, 'final_price' => (float) $pr->final_price];
            $entry = $out[$pr->product_id] ?? ['base' => [], 'variants' => (object) []];
            if ($pr->product_variant_id) {
                $variants = (array) $entry['variants'];
                $variants[$pr->product_variant_id][] = $pack;
                $entry['variants'] = (object) $variants;
            } else {
                $entry['base'][] = $pack;
            }
            $out[$pr->product_id] = $entry;
        }

        return response()->json((object) $out)->header('Cache-Control', 'private, max-age=60');
    }

    /** Public review submission — guest or logged-in. Starts as pending. */
    public function storeReview(Request $request, Product $product)
    {
        abort_unless($product->is_active, 404);

        $isCustomer = Auth::check() && Auth::user()->role === 'customer';

        \App\Support\UploadErrors::guard($request, ['image' => 'রিভিউয়ের ছবি']);
        $validated = $request->validate([
            'rating'           => ['required', 'integer', 'min:1', 'max:5'],
            'comment'          => ['required', 'string', 'max:2000'],
            'customer_name'    => [$isCustomer ? 'nullable' : 'required', 'string', 'max:100'],
            'customer_contact' => ['nullable', 'string', 'max:100'],
            'image'            => ['bail', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], \App\Support\UploadErrors::imageMessages(['image']), ['image' => 'রিভিউয়ের ছবি']);

        $name = $isCustomer
            ? (Auth::user()->name ?: $request->input('customer_name'))
            : $request->input('customer_name');

        $imagePath = null;
        if ($request->hasFile('image')) {
            $path      = \App\Support\ImageOptimizer::store($request->file('image'), 'reviews', 'review');
            $imagePath = 'storage/' . $path;
        }

        ProductReview::create([
            'product_id'       => $product->id,
            'user_id'          => $isCustomer ? Auth::id() : null,
            'customer_name'    => $name,
            'customer_contact' => $request->input('customer_contact') ?: null,
            'rating'           => $validated['rating'],
            'comment'          => $validated['comment'],
            'image'            => $imagePath,
            'is_approved'      => false,
        ]);

        return redirect()
            ->to(route('products.show', $product->slug) . '#reviews')
            ->with('success', 'আপনার রিভিউ জমা হয়েছে। অনুমোদনের পর প্রকাশিত হবে। ধন্যবাদ!');
    }

    /**
     * Public wholesale enquiry — guest or logged-in. No forced login.
     * Customer contact stays admin-only (vendors never see phone). Reuses the
     * existing enquiry → quote → chat → admin-approval system unchanged.
     */
    public function storeEnquiry(Request $request, Product $product)
    {
        abort_unless($product->is_active, 404);

        $validated = $request->validate([
            'customer_name'      => ['required', 'string', 'max:100'],
            'customer_phone'     => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{6,20}$/'],
            // Optional: the quick enquiry popup asks only name + phone + quantity.
            'delivery_location'  => ['nullable', 'string', 'max:255'],
            'quantity_kg'        => ['required', 'numeric', 'min:0.01'],
            'quantity_unit'      => ['nullable', 'in:kg,gram,bag,carton,piece,packet,ton'],
            'business_type'      => ['nullable', 'in:shop,restaurant,dealer,retailer,other'],
            'product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'customer_whatsapp'  => ['nullable', 'string', 'max:20'],
            'customer_email'     => ['nullable', 'email', 'max:150'],
            'message'            => ['nullable', 'string', 'max:1000'],
            'contact_channel'    => ['nullable', 'in:form,whatsapp,call'],
        ], [
            'customer_phone.regex' => 'সঠিক ফোন নম্বর দিন।',
        ]);

        // Resolve the selected variant — only an active variant of THIS product counts.
        $variant = ! empty($validated['product_variant_id'])
            ? $product->activeVariants()->find($validated['product_variant_id'])
            : null;

        // Enforce the product's Minimum Order Quantity, if set.
        if ($product->min_order_quantity && (float) $validated['quantity_kg'] < (float) $product->min_order_quantity) {
            $unit = $product->min_order_unit ?: 'kg';
            $qty  = rtrim(rtrim(number_format((float) $product->min_order_quantity, 2, '.', ''), '0'), '.');
            $error = "এই পণ্যের জন্য সর্বনিম্ন অর্ডার পরিমাণ {$qty} {$unit}।";

            if ($request->expectsJson()) {
                return response()->json(['message' => $error, 'errors' => ['quantity_kg' => [$error]]], 422);
            }

            return back()
                ->withInput()
                ->withErrors(['quantity_kg' => $error]);
        }

        // Link to the customer record when logged in. For guests, auto-create a
        // trackable account (User + Customer, keyed by phone) so the enquiry has
        // a real customer_id from the start — this also fixes the null
        // customer_id that broke quote creation for guest enquiries.
        $loggedIn = Auth::check() && Auth::user()->role === 'customer';
        $customer = $loggedIn ? Auth::user()->customer : null;
        $account  = null;

        // Google/Facebook login that skipped the mobile step: adopt the typed phone
        // when no other login owns it, so the enquiry lands in THIS account.
        if ($loggedIn && ! $customer && empty(Auth::user()->phone)) {
            $phone = \App\Support\Phone::normalize($validated['customer_phone']);
            if ($phone && ! \App\Models\User::where('phone', $phone)->exists()
                && ! \App\Models\Customer::where('mobile_number', $phone)->exists()) {
                Auth::user()->update(['phone' => $phone]);
                $customer = \App\Models\Customer::create([
                    'name' => $validated['customer_name'], 'mobile_number' => $phone,
                    'email' => Auth::user()->email, 'is_active' => true,
                ]);
            }
        }

        if (! $customer) {
            $account  = GuestWholesaleAccount::findOrCreate(
                $validated['customer_name'],
                $validated['customer_phone'],
                $validated['customer_email'] ?? null,
            );
            $customer = $account['customer'];
        }

        $enquiry = WholesaleEnquiry::create(\App\Support\MarketingSource::fromRequest($request) + [
            'customer_id'        => $customer?->id,
            'product_id'         => $product->id,
            'product_variant_id' => $variant?->id,
            'vendor_id'          => $product->vendor_id,
            'quantity_kg'        => $validated['quantity_kg'],
            'quantity_unit'      => $validated['quantity_unit'] ?? ($product->min_order_unit ?: 'kg'),
            'delivery_location'  => $validated['delivery_location'] ?? '',
            'business_type'      => $validated['business_type'] ?? 'other',
            'contact_channel'    => $validated['contact_channel'] ?? 'form',
            'message'            => $validated['message'] ?? null,
            'customer_name'      => $validated['customer_name'],
            'customer_phone'     => $validated['customer_phone'],
            'customer_whatsapp'  => $validated['customer_whatsapp'] ?? null,
            'customer_email'     => $validated['customer_email'] ?? null,
            'product_name'       => $product->name_bn ?: $product->name_en,
            'variant_name'       => $variant?->name,
            'status'             => 'pending',
        ]);

        // Meta Pixel Lead on the next page (platform per scope + this product's vendor).
        \App\Support\MetaPixel::leadForProduct($product, 'lead-'.$enquiry->id);
        \App\Support\Gtm::flash('contact_form_submit', ['form_type' => 'wholesale_enquiry']); // GTM: next page
        \App\Support\MetaCapi::leadForProduct($product, 'lead-'.$enquiry->id, [
            'phone' => $validated['customer_phone'], 'email' => $validated['customer_email'] ?? null,
            'name' => $validated['customer_name'], 'external_id' => $customer?->id,
        ]);

        // Alerts: admin + assigned supplier; confirmation to the customer.
        Notify::admins(new EnquiryReceivedNotification($enquiry, 'admin'));
        Notify::vendor($product->vendor, new EnquiryReceivedNotification($enquiry, 'vendor'));
        Notify::customer($customer, new EnquiryReceivedNotification($enquiry, 'customer'));

        // New guest account + email given → email a "set your password to track
        // this enquiry" link. WhatsApp is never sent from the server (manual
        // click-to-send only). Non-blocking.
        if ($account && $account['isNew'] && ! empty($validated['customer_email']) && $account['setPasswordUrl']) {
            try {
                $customer->notifyNow(new GuestAccountCreatedNotification($account['setPasswordUrl']));
            } catch (\Throwable) {
                // non-critical — never block the enquiry on a mail failure
            }
        }

        $msg = 'আপনার enquiry successfully submit হয়েছে। MoslaMart team/supplier quote দিয়ে জানাবে।';
        if (! $loggedIn) {
            $msg .= ($account && $account['isNew'] && ! empty($validated['customer_email']))
                ? ' আপনার email-এ password সেট করার লিংক পাঠানো হয়েছে — enquiry track করতে পারবেন।'
                : ' একই ফোন নম্বরে password সেট করে পরে enquiry status দেখতে পারবেন।';
        }

        // Quick enquiry popup (fetch) → JSON; the page stays where the buyer was.
        if ($request->expectsJson()) {
            return response()->json([
                'ok'         => true,
                'message'    => $msg,
                'enquiry_id' => $enquiry->id,
                // WhatsApp / call is unlocked only after the lead (qty ≥ MOQ + contact) is saved.
                'contact'    => $this->wholesaleContactLinks($enquiry),
            ], 201);
        }

        // Return to whichever page the enquiry was sent from (wholesale stays on its URL).
        $backRoute = $request->boolean('from_wholesale') ? 'customer.wholesale.products.show' : 'products.show';

        return redirect()
            ->to(route($backRoute, $product->slug) . '#enquiry')
            ->with('success', $msg);
    }

    /** wa.me (pre-filled with the enquiry) + tel: links for the site's WhatsApp number. */
    private function wholesaleContactLinks(WholesaleEnquiry $enquiry): ?array
    {
        $digits = preg_replace('/\D+/', '', \App\Models\WebsiteSetting::get('whatsapp_number'));
        if ($digits === '') {
            return null;
        }
        $intl = str_starts_with($digits, '0') ? '88'.$digits : $digits;
        $qty  = rtrim(rtrim(number_format((float) $enquiry->quantity_kg, 2, '.', ''), '0'), '.');
        $text = "আসসালামু আলাইকুম, পাইকারি enquiry #{$enquiry->id}\n"
            ."পণ্য: {$enquiry->product_name}".($enquiry->variant_name ? " ({$enquiry->variant_name})" : '')."\n"
            ."পরিমাণ: {$qty} {$enquiry->quantity_unit}\n"
            ."নাম: {$enquiry->customer_name}, মোবাইল: {$enquiry->customer_phone}";

        return [
            'whatsapp' => 'https://wa.me/'.$intl.'?text='.rawurlencode($text),
            'tel'      => 'tel:+'.$intl,
        ];
    }
}
