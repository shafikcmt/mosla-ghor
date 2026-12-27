<?php

namespace App\Http\Controllers;

use App\Models\BdDistrict;
use App\Models\BdDivision;
use App\Models\BdUnion;
use App\Models\BdUpazila;
use App\Models\Combo;
use App\Models\Customer;
use App\Models\DeliveryLocation;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\PaymentSetting;
use App\Models\PriceSetting;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOrder;
use App\Models\WebsiteSetting;
use App\Notifications\GuestOrderAccountCreatedNotification;
use App\Support\GuestWholesaleAccount;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $paymentSettings = PaymentSetting::current();
        $enabledMethods  = $paymentSettings->enabledMethods();

        if (empty($enabledMethods)) {
            $enabledMethods = ['cash_on_delivery'];
        }

        $isManualPayment = in_array($request->input('payment_method'), ['bkash', 'rocket', 'nagad']);

        $isComboOrder = $request->filled('combo_id');

        // Accept 017…/+88017…/88017… (and Bengali digits); store the canonical local form.
        $request->merge([
            'mobile_number'      => Phone::normalize($request->input('mobile_number')) ?? $request->input('mobile_number'),
            'alternative_number' => $request->filled('alternative_number')
                ? (Phone::normalize($request->input('alternative_number')) ?? $request->input('alternative_number'))
                : $request->input('alternative_number'),
        ]);

        $askRegion = \App\Support\StoreSettings::askRegion();
        \App\Support\UploadErrors::guard($request); // a failed screenshot upload → one clear Bangla message (JSON 422)
        $validated = $request->validate([
            'full_name'                => ['required', 'string', 'max:100'],
            'mobile_number'            => ['required', 'string', 'regex:/^01[3-9]\d{8}$/'],
            'alternative_number'       => ['nullable', 'string', 'regex:/^01[3-9]\d{8}$/'],
            'full_address'             => ['required', 'string', 'max:500'],
            'order_note'               => ['nullable', 'string', 'max:500'],
            'customer_email'           => ['nullable', 'email', 'max:150'],
            'bd_division_id'           => [$askRegion ? 'required' : 'nullable', 'required_with:bd_district_id', 'integer', 'exists:bd_divisions,id'],
            'bd_district_id'           => [$askRegion ? 'required' : 'nullable', 'required_with:bd_division_id', 'integer', 'exists:bd_districts,id'],
            'bd_upazila_id'            => ['nullable', 'integer', 'exists:bd_upazilas,id'],
            'bd_union_id'              => ['nullable', 'integer', 'exists:bd_unions,id'],
            'combo_id'                 => ['nullable', 'integer', 'exists:combos,id'],
            'delivery_zone_id'         => ['required', 'integer', 'exists:delivery_zones,id'],
            'delivery_location_id'     => [\App\Support\StoreSettings::askLocation() ? 'required' : 'nullable', 'integer', 'exists:delivery_locations,id'],
            'payment_method'           => ['required', 'string', Rule::in($enabledMethods)],
            'payment_mode'             => ['nullable', Rule::in(['cod', 'instant'])],
            'customer_address_id'      => ['nullable', 'integer', 'exists:customer_addresses,id'],
            'sender_number'            => [$isManualPayment ? 'required' : 'nullable', 'string', 'max:30'],
            'transaction_id'           => [$isManualPayment ? 'required' : 'nullable', 'string', 'max:100'],
            'paid_amount'              => [$isManualPayment ? 'required' : 'nullable', 'numeric', 'min:0'],
            'payment_screenshot'       => ['bail', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'items'            => [$isComboOrder ? 'nullable' : 'required', 'array', 'min:1', 'max:20'],
            'items.*.price_id' => ['required_with:items', 'integer', 'exists:product_prices,id'],
            'items.*.qty'      => ['nullable', 'integer', 'min:1', 'max:'.\App\Services\CheckoutService::MAX_PACKS_PER_LINE],
        ], [
            'mobile_number.regex'          => 'সঠিক মোবাইল নম্বর দিন। যেমন: 01700000000',
            'alternative_number.regex'     => 'সঠিক বিকল্প নম্বর দিন। যেমন: 01700000000',
            'delivery_zone_id.required'    => 'ডেলিভারি জোন বেছে নিন।',
            'delivery_location_id.required' => 'ডেলিভারি এলাকা বেছে নিন।',
            'payment_method.in'            => 'একটি বৈধ পেমেন্ট পদ্ধতি বেছে নিন।',
            'sender_number.required'       => 'সেন্ডার নম্বর দিন।',
            'transaction_id.required'      => 'ট্রানজেকশন আইডি দিন।',
            'paid_amount.required'         => 'পেমেন্ট করা পরিমাণ দিন।',
            'bd_division_id.required'      => 'বিভাগ বেছে নিন।',
            'bd_district_id.required'      => 'জেলা বেছে নিন।',
            'full_name.required'           => 'নাম লিখুন।',
            'mobile_number.required'       => 'মোবাইল নম্বর দিন।',
            'full_address.required'        => 'পূর্ণ ঠিকানা লিখুন।',
            'items.required'               => 'কমপক্ষে একটি পণ্য যোগ করুন।',
            'items.min'                    => 'কমপক্ষে একটি পণ্য যোগ করুন।',
            'items.max'                    => 'সর্বোচ্চ ২০টি পণ্য যোগ করা যাবে।',
        ] + \App\Support\UploadErrors::imageMessages(['payment_screenshot']), ['payment_screenshot' => 'পেমেন্ট স্ক্রিনশট']);

        // ── Verify BD address hierarchy (prevents tampered IDs from DevTools) ────
        // Region is optional unless the checkout asks for it (Admin → চেকআউট ও স্টোর তথ্য).
        $hasRegion  = ! empty($validated['bd_division_id']);
        $bdDivision = $hasRegion ? BdDivision::where('id', (int) $validated['bd_division_id'])
            ->where('is_active', true)->first() : null;
        if ($hasRegion && ! $bdDivision) {
            return response()->json(['message' => 'বিভাগ পাওয়া যায়নি।', 'errors' => ['bd_division_id' => ['বিভাগ পাওয়া যায়নি।']]], 422);
        }

        $bdDistrict = $hasRegion ? BdDistrict::where('id', (int) $validated['bd_district_id'])
            ->where('division_id', $bdDivision->id)
            ->where('is_active', true)->first() : null;
        if ($hasRegion && ! $bdDistrict) {
            return response()->json(['message' => 'জেলা পাওয়া যায়নি বা বিভাগের সাথে মিলছে না।', 'errors' => ['bd_district_id' => ['জেলা পাওয়া যায়নি।']]], 422);
        }

        $bdUpazila = BdUpazila::where('id', $validated['bd_upazila_id'] ?? null)
            ->where('district_id', $bdDistrict?->id)
            ->where('is_active', true)->first();
        if (! empty($validated['bd_upazila_id']) && ! $bdUpazila) {
            return response()->json(['message' => 'উপজেলা পাওয়া যায়নি বা জেলার সাথে মিলছে না।', 'errors' => ['bd_upazila_id' => ['উপজেলা পাওয়া যায়নি।']]], 422);
        }

        $bdUnion = null;
        if (! empty($validated['bd_union_id'])) {
            $bdUnion = BdUnion::where('id', (int) $validated['bd_union_id'])
                ->where('upazila_id', $bdUpazila?->id)
                ->where('is_active', true)->first();
            if (! $bdUpazila || ! $bdUnion) {
                return response()->json(['message' => 'ইউনিয়ন পাওয়া যায়নি বা উপজেলার সাথে মিলছে না।', 'errors' => ['bd_union_id' => ['ইউনিয়ন পাওয়া যায়নি।']]], 422);
            }
        }

        // ── Backend price recalculation (never trust frontend prices) ──────────
        $priceSettings  = PriceSetting::current();
        $subtotal       = 0.0;
        $processedItems = [];
        $orderComboId   = null;
        $orderType      = 'custom';

        if ($isComboOrder) {
            // Fixed combo branch — derive everything from DB
            $combo = Combo::with('items.product')
                ->where('id', (int) $validated['combo_id'])
                ->where('is_active', true)
                ->first();

            if (! $combo) {
                return response()->json([
                    'message' => 'কম্বোটি পাওয়া যায়নি বা নিষ্ক্রিয়।',
                    'errors'  => ['items' => ['কম্বো পাওয়া যায়নি।']],
                ], 422);
            }

            $subtotal     = (float) $combo->sell_price;
            $orderComboId = $combo->id;
            $orderType    = 'fixed_combo';

            foreach ($combo->items as $item) {
                $processedItems[] = [
                    'sell_type'     => $item->sell_type ?? 'retail',
                    'price_id'      => $item->product_price_id,
                    'product_id'    => $item->product_id,
                    'product_name'  => $item->product?->name_bn ?? '',
                    'quantity_gram' => $item->quantity_gram,
                    'unit_price'    => (float) $item->unit_price,
                    'line_total'    => (float) $item->line_total,
                ];
            }
        } else {
            // Custom / single product branch
            foreach ($validated['items'] as $item) {
                $productPrice = ProductPrice::with(['product', 'variant'])
                    ->where('id', (int) $item['price_id'])
                    ->where('is_active', true)
                    ->first();

                if (! $productPrice || ! $productPrice->product?->is_active) {
                    return response()->json([
                        'message' => 'একটি পণ্যের মূল্য পাওয়া যায়নি। পেজ রিফ্রেশ করে আবার চেষ্টা করুন।',
                        'errors'  => ['items' => ['একটি পণ্যের তথ্য পাওয়া যায়নি।']],
                    ], 422);
                }

                // qty = packs of this price (2 × 1kg); unit_price stays the pack price.
                $qty       = max(1, (int) ($item['qty'] ?? 1));
                $unitPrice = (float) $productPrice->final_price;
                $lineTotal = $unitPrice * $qty;
                $subtotal += $lineTotal;

                $vendorId   = $productPrice->product->vendor_id;
                $vendorName = $vendorId
                    ? ($productPrice->product->vendor?->shop_name ?? null)
                    : null;

                $processedItems[] = [
                    'sell_type'     => $productPrice->sell_type,
                    'price_id'      => $productPrice->id,
                    'product_id'    => $productPrice->product->id,
                    'product_name'  => $productPrice->product->name_bn,
                    'variant_name'  => $productPrice->variant?->name,
                    'quantity_gram' => (int) $productPrice->quantity_gram * $qty,
                    'unit_price'    => $unitPrice,
                    'line_total'    => $lineTotal,
                    'vendor_id'     => $vendorId,
                    'vendor_name'   => $vendorName,
                ];
            }

            $orderType = count($processedItems) === 1 ? 'single_product' : 'custom';
        }

        // ── Backend delivery charge — zone/location lookup, never trust frontend ─
        $packagingCost  = (float) $priceSettings->default_packaging_cost;
        $minOrderAmount = (float) $priceSettings->minimum_order_amount;

        $zone = DeliveryZone::where('id', (int) $validated['delivery_zone_id'])
            ->where('is_active', true)
            ->first();

        if (! $zone) {
            return response()->json([
                'message' => 'ডেলিভারি জোন পাওয়া যায়নি বা নিষ্ক্রিয়।',
                'errors'  => ['delivery_zone_id' => ['ডেলিভারি জোন পাওয়া যায়নি।']],
            ], 422);
        }

        $hasLocation = ! empty($validated['delivery_location_id']);
        $location = $hasLocation ? DeliveryLocation::where('id', (int) $validated['delivery_location_id'])
            ->where('zone_id', $zone->id)
            ->where('is_active', true)
            ->first() : null;

        if ($hasLocation && ! $location) {
            return response()->json([
                'message' => 'ডেলিভারি এলাকা পাওয়া যায়নি বা নিষ্ক্রিয়।',
                'errors'  => ['delivery_location_id' => ['ডেলিভারি এলাকা পাওয়া যায়নি।']],
            ], 422);
        }

        $deliveryCharge = $zone->chargeFor($location, $subtotal);

        // ── Payment offer (COD vs Instant prepaid discount) ────────────────────
        $paymentMode       = $validated['payment_mode'] ?? null;
        $paymentDiscount   = 0.0;
        $estimatedDelivery = $zone->deliveryTimeText() ?? $paymentSettings->codDeliveryText();

        if ($paymentMode === 'instant') {
            if (! $paymentSettings->instantAvailable()) {
                return response()->json([
                    'message' => 'মোবাইল পেমেন্ট এখন বন্ধ আছে। ক্যাশ অন ডেলিভারি বেছে নিন।',
                    'errors'  => ['payment_method' => ['মোবাইল পেমেন্ট এখন বন্ধ আছে।']],
                ], 422);
            }
            $paymentDiscount   = $paymentSettings->instantDiscountFor($subtotal);
            $estimatedDelivery = $paymentSettings->instantDeliveryText();
        }

        $grandTotal = $subtotal + $packagingCost + $deliveryCharge - $paymentDiscount;

        // Only link a saved address that belongs to the logged-in customer.
        $customerAddressId = null;
        if (! empty($validated['customer_address_id']) && \Illuminate\Support\Facades\Auth::check()) {
            $customerAddressId = \App\Models\CustomerAddress::where('id', (int) $validated['customer_address_id'])
                ->where('user_id', \Illuminate\Support\Facades\Auth::id())
                ->value('id');
        }

        if (\App\Services\CheckoutService::minimumShortfall($subtotal, $deliveryCharge, $isComboOrder) > 0) {
            return response()->json([
                'message' => 'ন্যূনতম অর্ডার পরিমাণ ৳' . number_format($minOrderAmount, 0) . '।',
                'errors'  => ['items' => ['ন্যূনতম অর্ডার পরিমাণ ৳' . number_format($minOrderAmount, 0) . '। আরো পণ্য যোগ করুন।']],
            ], 422);
        }

        // ── Aggregate required grams per product ────────────────────────────────
        $neededByProduct = [];
        foreach ($processedItems as $item) {
            $pid = $item['product_id'];
            $neededByProduct[$pid] = ($neededByProduct[$pid] ?? 0) + $item['quantity_gram'];
        }

        // Pre-check stock (fast-fail before acquiring locks)
        foreach ($neededByProduct as $productId => $neededGram) {
            $product = Product::find($productId);
            if (! $product || ! $product->hasStockForGrams($neededGram)) {
                $name = $product?->name_bn ?? 'পণ্যটি';
                return response()->json([
                    'message' => 'দুঃখিত, ' . $name . '-এর পর্যাপ্ত স্টক নেই। পেজ রিফ্রেশ করে আবার চেষ্টা করুন।',
                    'errors'  => ['items' => ['পণ্যটির পর্যাপ্ত স্টক নেই।']],
                ], 422);
            }
        }

        // ── Generate unique order number ────────────────────────────────────────
        do {
            $orderNumber = 'MSL-' . date('Ymd') . '-' . strtoupper(Str::random(5));
        } while (Order::where('order_number', $orderNumber)->exists());

        // ── Persist order + items + stock deduction in a transaction ────────────
        try {
            $marketingSource = \App\Support\MarketingSource::fromRequest($request);
            $order = DB::transaction(function () use (
                $marketingSource, $validated, $processedItems, $subtotal, $packagingCost, $deliveryCharge,
                $grandTotal, $orderNumber, $isManualPayment, $orderType, $zone, $location,
                $orderComboId, $bdDivision, $bdDistrict, $bdUpazila, $bdUnion, $neededByProduct,
                $paymentMode, $paymentDiscount, $estimatedDelivery, $customerAddressId
            ) {
                // Re-validate stock with row-level locks to prevent race conditions
                foreach ($neededByProduct as $productId => $neededGram) {
                    $product = Product::lockForUpdate()->find($productId);
                    if (! $product || ! $product->hasStockForGrams($neededGram)) {
                        $name = $product?->name_bn ?? 'পণ্যটি';
                        throw new \RuntimeException($name . '-এর পর্যাপ্ত স্টক নেই। পেজ রিফ্রেশ করে আবার চেষ্টা করুন।');
                    }
                }

                $order = Order::create($marketingSource + [
                    'order_number'          => $orderNumber,
                    'customer_name'         => $validated['full_name'],
                    'mobile_number'         => $validated['mobile_number'],
                    'alternative_number'    => $validated['alternative_number'] ?? null,
                    'full_address'          => $validated['full_address'],
                    'district'              => $zone->zone_name,
                    'area'                  => $location?->location_name ?? '—',
                    'delivery_area'         => $zone->zone_type,
                    'delivery_zone_id'      => $zone->id,
                    'delivery_location_id'  => $location?->id,
                    'delivery_zone_name'    => $zone->zone_name,
                    'delivery_location_name' => $location?->location_name,
                    'order_note'            => $validated['order_note'] ?? null,
                    'order_type'            => $orderType,
                    'subtotal'              => $subtotal,
                    'packaging_cost'        => $packagingCost,
                    'delivery_charge'       => $deliveryCharge,
                    'payment_discount'      => $paymentDiscount,
                    'grand_total'           => $grandTotal,
                    'payment_method'        => $validated['payment_method'],
                    'payment_mode'          => $paymentMode,
                    'estimated_delivery'    => $estimatedDelivery,
                    'customer_address_id'   => $customerAddressId,
                    'sender_number'         => $isManualPayment ? ($validated['sender_number'] ?? null) : null,
                    'transaction_id'        => $isManualPayment ? ($validated['transaction_id'] ?? null) : null,
                    'paid_amount'           => $isManualPayment ? ($validated['paid_amount'] ?? null) : null,
                    'payment_status'        => 'pending',
                    'order_status'          => 'pending',
                    'accepts_marketing'     => false,
                    'combo_id'              => $orderComboId,
                    'bd_division_id'        => $bdDivision?->id,
                    'bd_district_id'        => $bdDistrict?->id,
                    'bd_upazila_id'         => $bdUpazila?->id,
                    'bd_union_id'           => $bdUnion?->id,
                    'division_name'         => $bdDivision?->bn_name,
                    'district_name'         => $bdDistrict?->bn_name,
                    'upazila_name'          => $bdUpazila?->bn_name,
                    'union_name'            => $bdUnion?->bn_name,
                ]);

                foreach ($processedItems as $item) {
                    $order->items()->create($item);
                }

                // Deduct the exact weight through the stock ledger.
                app(\App\Services\StockService::class)->takeForOrder($order, Auth::id());

                return $order;
            });
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors'  => ['items' => [$e->getMessage()]],
            ], 422);
        }

        if ($request->hasFile('payment_screenshot')) {
            $path = \App\Support\ImageOptimizer::store($request->file('payment_screenshot'), 'payment-screenshots', 'payment');
            $order->update(['payment_screenshot' => $path]);
        }

        $this->createVendorOrders($order);
        $this->upsertCustomer($order, $request->boolean('accepts_marketing'));

        // Guest checkout → auto-create a trackable account (User + Customer, keyed
        // by phone), mirroring ProductController::storeEnquiry. upsertCustomer()
        // normally already set customer_id; we only backfill it when still null.
        // The order form captures no email today, so the set-password email is
        // dormant — the success page's WhatsApp self-service button is the primary
        // claim path (see success()).
        if (! Auth::check()) {
            $email = $validated['customer_email'] ?? null; // optional field on the checkout form
            try {
                $account = GuestWholesaleAccount::findOrCreate(
                    $order->customer_name,
                    $order->mobile_number,
                    $email,
                );

                if (empty($order->customer_id) && $account['customer']) {
                    $order->update(['customer_id' => $account['customer']->id]);
                }

                // Only when a NEW account was created AND an email is on file:
                // email the order confirmation + set-password link + PDF invoice.
                if ($account['isNew'] && filled($email) && $account['setPasswordUrl']) {
                    try {
                        $order->ensureTokens(); // PDF link inside the email
                        $account['customer']->notifyNow(
                            new GuestOrderAccountCreatedNotification($order, $account['setPasswordUrl'])
                        );
                    } catch (\Throwable) {
                        // non-critical — never block the order on a mail failure
                    }
                }
            } catch (\Throwable) {
                // non-critical — the order is already placed successfully
            }
        }

        // Clear the multi-step checkout cart once the order is placed.
        $request->session()->forget('checkout');

        // Let the success page offer optional account creation, but only to the
        // browser that actually placed this order (anti-hijack).
        $request->session()->put('claimable_order', $order->order_number);

        // One-time flag: the success page fires the Meta Purchase event only for this browser, once.
        $request->session()->put(\App\Support\MetaPixel::PURCHASE_KEY, $order->order_number);
        \App\Support\Gtm::armPurchase($order); // GTM purchase: same one-time rule, own flag
        $request->session()->forget(\App\Support\MetaPixel::CHECKOUT_KEY); // next cart may fire InitiateCheckout again
        // Server-side copy (Conversions API), same event id — Meta de-duplicates the pair.
        \App\Support\MetaCapi::rememberGuest($order->mobile_number, $order->customer_name, $validated['customer_email'] ?? null);
        \App\Support\MetaCapi::purchase($order, $validated['customer_email'] ?? null);

        return response()->json([
            'success'  => true,
            'redirect' => route('order.success', $order->order_number),
        ]);
    }

    private function createVendorOrders(Order $order): void
    {
        try {
            $vendorTotals = [];

            foreach ($order->items as $item) {
                if (! $item->vendor_id) continue;

                $vendorTotals[$item->vendor_id] = ($vendorTotals[$item->vendor_id] ?? 0.0) + (float) $item->line_total;
            }

            foreach ($vendorTotals as $vendorId => $subtotal) {
                $vendor           = Vendor::find($vendorId);
                $commissionType   = $vendor?->effectiveCommissionType() ?? 'percentage';
                $commissionValue  = $vendor?->effectiveCommissionValue() ?? 0;
                $commissionAmount = $vendor ? $vendor->calculateCommission($subtotal) : 0;
                $payableAmount    = max(0, $subtotal - $commissionAmount);

                VendorOrder::create([
                    'order_id'                  => $order->id,
                    'vendor_id'                 => $vendorId,
                    'subtotal'                  => $subtotal,
                    'commission_type'           => $commissionType,
                    'commission_value_snapshot' => $commissionValue,
                    'commission_amount'         => $commissionAmount,
                    'payable_amount'            => $payableAmount,
                    'status'                    => 'pending',
                ]);
            }
        } catch (\Exception) {
            // Non-critical — order is already placed
        }
    }

    private function upsertCustomer(Order $order, bool $acceptsMarketing): void
    {
        try {
            // A checkout without region fields must not wipe the region we already know.
            $addressData = array_filter([
                'last_division_name' => $order->division_name,
                'last_district_name' => $order->district_name,
                'last_upazila_name'  => $order->upazila_name,
                'last_union_name'    => $order->union_name,
                'last_full_address'  => $order->full_address,
                'last_order_at'      => $order->created_at,
            ], fn ($value) => $value !== null);

            $existing = Customer::where('mobile_number', $order->mobile_number)->first();

            if ($existing) {
                Customer::where('id', $existing->id)->update(array_merge($addressData, [
                    'name'               => $order->customer_name,
                    'alternative_number' => $order->alternative_number ?? $existing->alternative_number,
                    'accepts_marketing'  => $existing->accepts_marketing || $acceptsMarketing,
                    'total_orders'       => DB::raw('total_orders + 1'),
                    'total_spent'        => DB::raw('total_spent + ' . (float) $order->grand_total),
                ]));
                $order->update(['customer_id' => $existing->id, 'accepts_marketing' => $existing->accepts_marketing || $acceptsMarketing]);
            } else {
                $customer = Customer::create(array_merge($addressData, [
                    'name'               => $order->customer_name,
                    'mobile_number'      => $order->mobile_number,
                    'alternative_number' => $order->alternative_number,
                    'total_orders'       => 1,
                    'total_spent'        => (float) $order->grand_total,
                    'accepts_marketing'  => $acceptsMarketing,
                ]));
                $order->update(['customer_id' => $customer->id, 'accepts_marketing' => $acceptsMarketing]);
            }
        } catch (\Exception) {
            // Non-critical — order is already placed successfully
        }
    }

    public function success(string $orderNumber)
    {
        $order = Order::with('items')
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        // Purchase fires once, only in the browser that placed the order (refresh / shared link: nothing).
        if (session(\App\Support\MetaPixel::PURCHASE_KEY) === $order->order_number) {
            session()->forget(\App\Support\MetaPixel::PURCHASE_KEY);
            \App\Support\MetaPixel::purchase($order);
        }

        \App\Support\Gtm::purchaseIfArmed($order); // GTM purchase — once, only in the placing browser

        $whatsappNumber = WebsiteSetting::get('whatsapp_number');
        $siteName       = WebsiteSetting::get('site_name', 'মসলা ঘর');

        // Every guest checkout now auto-creates a login account (see store()), so
        // the phone almost always resolves to a User — but usually with NO password
        // set yet. We offer to claim it via the SINGLE canonical set-password flow
        // (signed link → CustomerAuthController::setPassword), not a second
        // create-account endpoint. Only the browser that placed this order may claim.
        $phone           = Phone::normalize($order->mobile_number);
        $user            = $phone ? User::where('phone', $phone)->where('role', 'customer')->first() : null;
        $phoneRegistered = (bool) $user;
        $isClaimant      = ! Auth::check() && session('claimable_order') === $order->order_number;

        $needsPassword = $isClaimant && $user && ! $user->hasSetPassword();
        $hasPassword   = $user && $user->hasSetPassword();

        // For the claimant who has not set a password: a signed set-password link
        // plus a one-click "save to my own WhatsApp" message carrying that link and
        // the PDF invoice (no server-side WhatsApp send exists yet — this is the
        // correct self-service workaround, not a stopgap).
        $setPasswordUrl  = null;
        $selfWhatsAppUrl = null;
        if ($needsPassword) {
            $order->ensureTokens(); // enables the public PDF invoice link below
            $setPasswordUrl = GuestWholesaleAccount::setPasswordUrlFor($user);

            $wa = Phone::toWa($order->mobile_number);
            if ($wa) {
                $total   = number_format((float) $order->grand_total, 0);
                $pdfUrl  = $order->invoicePdfUrl();
                $message = "🧾 *MoslaMart অর্ডার* #{$order->order_number}\n"
                    . "💰 মোট: *৳{$total}*\n"
                    . "━━━━━━━━━━━━━━━\n"
                    . "🔑 Password সেট করে অর্ডার track করুন:\n{$setPasswordUrl}\n\n"
                    . "🧾 PDF ইনভয়েস ডাউনলোড:\n{$pdfUrl}\n\n"
                    . "— MoslaMart";
                $selfWhatsAppUrl = 'https://wa.me/' . $wa . '?text=' . rawurlencode($message);
            }
        }

        return view('order-success', compact(
            'order', 'whatsappNumber', 'siteName',
            'phoneRegistered', 'hasPassword', 'needsPassword', 'setPasswordUrl', 'selfWhatsAppUrl'
        ));
    }
}
