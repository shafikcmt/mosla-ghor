<?php

namespace App\Http\Controllers;

use App\Models\BdDistrict;
use App\Models\BdDivision;
use App\Models\CustomerAddress;
use App\Models\DeliverySetting;
use App\Models\DeliveryZone;
use App\Models\PaymentSetting;
use App\Models\User;
use App\Services\CheckoutException;
use App\Services\CheckoutService;
use App\Support\Phone;
use App\Support\StoreSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckoutController extends Controller
{
    public function __construct(private CheckoutService $checkout)
    {
    }

    /** Box-builder hands the cart here; we stash it in the session and go to Review. */
    public function start(Request $request)
    {
        $validated = $request->validate([
            'combo_id'   => ['nullable', 'integer', 'exists:combos,id'],
            'items'      => ['nullable', 'array', 'max:20'],
            'items.*'    => ['integer', 'exists:product_prices,id'],
            // Packs per line (parallel to items[]); missing = 1.
            'qty'        => ['nullable', 'array'],
            'qty.*'      => ['nullable', 'integer', 'min:1', 'max:'.CheckoutService::MAX_PACKS_PER_LINE],
        ]);

        $comboId  = $validated['combo_id'] ?? null;
        // The session keeps one price id per pack (2 × 1kg = the id twice);
        // CheckoutService::resolveItems folds repeats back into one line.
        $priceIds = [];
        foreach (array_values($validated['items'] ?? []) as $i => $priceId) {
            $qty = (int) (array_values($validated['qty'] ?? [])[$i] ?? 1);
            for ($n = 0; $n < max(1, $qty); $n++) {
                $priceIds[] = (int) $priceId;
            }
        }

        if (! $comboId && empty($priceIds)) {
            return redirect('/#combo-builder')->with('error', 'কমপক্ষে একটি পণ্য যোগ করুন।');
        }

        // Validate the cart up-front so Review never shows a broken state.
        try {
            $this->checkout->resolveItems($comboId, $priceIds);
        } catch (CheckoutException $e) {
            return redirect('/#combo-builder')->with('error', $e->getMessage());
        }

        session(['checkout' => [
            'combo_id'   => $comboId,
            'price_ids'  => $priceIds,
            'address_id' => session('checkout.address_id'),
            // Keep what the visitor already typed when they change the cart.
            'guest_address' => session('checkout.guest_address'),
            'order_note'    => session('checkout.order_note'),
        ]]);

        // Guest checkout off: the cart is now safe in the session; sign in (or register) and land on Review.
        if (\App\Support\AuthSettings::guestBlocked('checkout')) {
            $toRegister = $request->input('auth_intent') === 'register' && \App\Support\AuthSettings::customerRegistrationEnabled();
            return redirect()->to($toRegister
                ? \App\Support\AuthSettings::registerUrl('/checkout/review')
                : \App\Support\AuthSettings::loginUrl('/checkout/review'))
                ->with('error', 'অর্ডার করতে লগইন করুন।');
        }

        return redirect()->route('checkout.review');
    }

    public function review(Request $request)
    {
        $cart = $this->cartOrFail();
        if ($cart instanceof \Illuminate\Http\RedirectResponse) {
            return $cart;
        }

        try {
            $resolved = $this->checkout->resolveItems($cart['combo_id'] ?? null, $cart['price_ids'] ?? []);
        } catch (CheckoutException $e) {
            return redirect('/#combo-builder')->with('error', $e->getMessage());
        }

        $address       = $this->resolveAddress();
        $savedAddresses = Auth::check()
            ? CustomerAddress::where('user_id', Auth::id())->orderByDesc('is_default')->get()
            : collect();

        $charge = null;
        if ($address && $address->isCheckoutReady()) {
            try {
                $charge = $this->checkout->resolveCharge(
                    (int) $address->delivery_zone_id,
                    $address->delivery_location_id ? (int) $address->delivery_location_id : null,
                    $resolved['subtotal']
                );
            } catch (CheckoutException) {
                $charge = null; // stale zone/location → fall back to the form
            }
        }

        $activeZones = DeliveryZone::active()->with('activeLocations')->orderBy('sort_order')->orderBy('zone_name')->get();

        return view('checkout.review', [
            'items'          => $resolved['items'],
            'subtotal'       => $resolved['subtotal'],
            'address'        => ($address && $address->isCheckoutReady()) ? $address : null,
            'savedAddresses' => $savedAddresses,
            'charge'         => $charge,
            'packaging'      => $charge['packaging'] ?? 0,
            'packagingCost'  => (float) \App\Models\PriceSetting::current()->default_packaging_cost,
            'activeZones'    => $activeZones,
            'minimumOrder'   => empty($cart['combo_id']) ? (float) \App\Models\PriceSetting::current()->minimum_order_amount : 0.0,
            'zonesForJs'     => $this->zonesForJs($activeZones),
            'bdDivisions'    => BdDivision::where('is_active', true)->orderBy('bn_name')->get(['id', 'bn_name']),
            'bdDistricts'    => BdDistrict::where('is_active', true)->orderBy('bn_name')->get(['id', 'division_id', 'bn_name']),
            'prefill'        => $this->addressPrefill(),
            'askRegion'      => StoreSettings::askRegion(),
            'askLocation'    => StoreSettings::askLocation(),
            'orderNote'      => (string) session('checkout.order_note'),
            'deliveryNote'   => trim((string) DeliverySetting::current()->delivery_note),
        ]);
    }

    /**
     * Privacy-safe check used during guest checkout: does this phone already have a
     * customer login? Returns ONLY a boolean — never any saved name/address.
     */
    public function checkPhone(Request $request)
    {
        $phone = Phone::normalize($request->input('phone'));

        return response()->json([
            'registered' => $phone
                ? User::where('phone', $phone)->where('role', 'customer')->exists()
                : false,
        ]);
    }

    /** Save a new address (logged-in → DB; guest → session) and return to Review. */
    public function storeAddress(Request $request)
    {
        $askRegion = StoreSettings::askRegion();
        // Accept 017…/+88017…/88017… and store the canonical local form.
        $request->merge(['phone' => Phone::normalize($request->input('phone')) ?? $request->input('phone')]);

        $data = $request->validate([
            'name'                 => ['required', 'string', 'max:100'],
            'phone'                => ['required', 'string', 'regex:/^01[3-9]\d{8}$/'],
            'full_address'         => ['required', 'string', 'max:500'],
            'bd_division_id'       => [$askRegion ? 'required' : 'nullable', 'integer', 'exists:bd_divisions,id'],
            'bd_district_id'       => [$askRegion ? 'required' : 'nullable', 'required_with:bd_division_id', 'integer', 'exists:bd_districts,id'],
            'bd_upazila_id'        => ['nullable', 'integer', 'exists:bd_upazilas,id'],
            'bd_union_id'          => ['nullable', 'integer', 'exists:bd_unions,id'],
            'delivery_zone_id'     => ['required', 'integer', 'exists:delivery_zones,id'],
            'delivery_location_id' => [StoreSettings::askLocation() ? 'required' : 'nullable', 'integer', 'exists:delivery_locations,id'],
            'label'                => ['nullable', 'string', 'max:50'],
            'order_note'           => ['nullable', 'string', 'max:500'],
        ], [
            'name.required'                 => 'নাম লিখুন।',
            'phone.required'                => 'ফোন নম্বর দিন।',
            'phone.regex'                   => 'সঠিক মোবাইল নম্বর দিন। যেমন: 01700000000',
            'full_address.required'         => 'পূর্ণ ঠিকানা লিখুন।',
            'bd_division_id.required'       => 'বিভাগ বেছে নিন।',
            'bd_district_id.required'       => 'জেলা বেছে নিন।',
            'delivery_zone_id.required'     => 'ডেলিভারি জোন বেছে নিন।',
            'delivery_location_id.required' => 'ডেলিভারি এলাকা বেছে নিন।',
        ]);

        // Verify hierarchy + zone/location, capture region names for display.
        try {
            $bd = empty($data['bd_division_id'])
                ? ['division' => null, 'district' => null, 'upazila' => null, 'union' => null]
                : $this->checkout->verifyBdHierarchy(
                    (int) $data['bd_division_id'], (int) $data['bd_district_id'],
                    $data['bd_upazila_id'] ?? null, $data['bd_union_id'] ?? null
                );
            $zoneInfo = $this->checkout->resolveCharge(
                (int) $data['delivery_zone_id'], ! empty($data['delivery_location_id']) ? (int) $data['delivery_location_id'] : null, 0
            );
        } catch (CheckoutException $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        $payload = [
            'label'                => ($data['label'] ?? null) ?: 'বাড়ি',
            'name'                 => $data['name'],
            'phone'                => $data['phone'],
            'full_address'         => $data['full_address'],
            'division_name'        => $bd['division']?->bn_name,
            'district_name'        => $bd['district']?->bn_name,
            'upazila_name'         => $bd['upazila']?->bn_name,
            'union_name'           => $bd['union']?->bn_name,
            'delivery_zone_id'     => $zoneInfo['zone']->id,
            'delivery_location_id' => $zoneInfo['location']?->id,
            'delivery_area'        => $zoneInfo['zone']->zone_type,
            'bd_division_id'       => $bd['division']?->id,
            'bd_district_id'       => $bd['district']?->id,
            'bd_upazila_id'        => $bd['upazila']?->id,
            'bd_union_id'          => $bd['union']?->id,
        ];

        if (Auth::check()) {
            // Reuse an identical saved address instead of creating a duplicate.
            $existing = CustomerAddress::findDuplicateFor(Auth::id(), $payload);
            if ($existing) {
                $existing->update($payload); // refresh zone/region; keep its is_default
                $address = $existing;
            } else {
                // First address (or none default yet) becomes the default automatically.
                $hasDefault = CustomerAddress::where('user_id', Auth::id())->where('is_default', true)->exists();
                $address = CustomerAddress::create(array_merge($payload, [
                    'user_id'    => Auth::id(),
                    'is_default' => ! $hasDefault,
                ]));
            }
            $this->setCartAddress($address->id);
        } else {
            session(['checkout.guest_address' => $payload]);
            \App\Support\MetaCapi::rememberGuest($payload['phone'] ?? null, $payload['name'] ?? null);
        }

        if ($request->has('order_note')) {
            session(['checkout.order_note' => $data['order_note'] ?? null]);
        }

        // Straight on to payment: one page less between the form and the order.
        return redirect()->route(empty(session('checkout.price_ids')) && empty(session('checkout.combo_id'))
            ? 'checkout.review' : 'checkout.payment');
    }

    /** Pick a different saved address (logged-in only). */
    public function selectAddress(CustomerAddress $address)
    {
        abort_unless(Auth::check() && $address->user_id === Auth::id(), 403);
        $this->setCartAddress($address->id);

        return redirect()->route('checkout.review');
    }

    public function payment(Request $request)
    {
        $cart = $this->cartOrFail();
        if ($cart instanceof \Illuminate\Http\RedirectResponse) {
            return $cart;
        }

        try {
            $resolved = $this->checkout->resolveItems($cart['combo_id'] ?? null, $cart['price_ids'] ?? []);
        } catch (CheckoutException $e) {
            return redirect('/#combo-builder')->with('error', $e->getMessage());
        }

        $address = $this->resolveAddress();
        if (! $address || ! $address->isCheckoutReady()) {
            return redirect()->route('checkout.review')->with('error', 'প্রথমে ডেলিভারি ঠিকানা নির্বাচন করুন।');
        }

        try {
            $charge = $this->checkout->resolveCharge(
                (int) $address->delivery_zone_id,
                $address->delivery_location_id ? (int) $address->delivery_location_id : null,
                $resolved['subtotal']
            );
        } catch (CheckoutException $e) {
            return redirect()->route('checkout.review')->with('error', $e->getMessage());
        }

        if (CheckoutService::minimumShortfall($resolved['subtotal'], $charge['delivery_charge'], ! empty($cart['combo_id'])) > 0) {
            return redirect()->route('checkout.review'); // the notice there says how much is missing
        }

        $settings        = PaymentSetting::current();
        $subtotal        = $resolved['subtotal'];
        $deliveryCharge  = $charge['delivery_charge'];
        $packaging       = $charge['packaging'];
        $instantDiscount = $settings->instantDiscountFor($subtotal);

        return view('checkout.payment', [
            'items'           => $resolved['items'],
            'comboId'         => $resolved['combo_id'],
            'subtotal'        => $subtotal,
            'packaging'       => $packaging,
            'deliveryCharge'  => $deliveryCharge,
            'instantDiscount' => $instantDiscount,
            'address'         => $address,
            'settings'        => $settings,
            'zone'            => $charge['zone'],
            'freeFrom'        => $charge['zone']->freeDeliveryFrom(),
            'orderNote'       => (string) session('checkout.order_note'),
        ]);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /** @return array|\Illuminate\Http\RedirectResponse */
    private function cartOrFail()
    {
        $cart = session('checkout');
        if (! is_array($cart) || (empty($cart['combo_id']) && empty($cart['price_ids']))) {
            return redirect('/#combo-builder')->with('error', 'আপনার কার্ট খালি। প্রথমে পণ্য যোগ করুন।');
        }
        return $cart;
    }

    /** Compact zones+locations array for the address-form client JS. */
    private function zonesForJs($activeZones): array
    {
        return $activeZones->map(fn($z) => [
            'id'              => $z->id,
            'zone_name'       => $z->zone_name,
            'delivery_charge' => (float) $z->delivery_charge,
            'free_from'       => $z->freeDeliveryFrom(),
            'locations'       => $z->activeLocations->map(fn($l) => [
                'id'              => $l->id,
                'location_name'   => $l->location_name,
                'delivery_charge' => $l->delivery_charge !== null ? (float) $l->delivery_charge : null,
            ])->values()->all(),
        ])->values()->all();
    }

    private function setCartAddress(int $addressId): void
    {
        $cart = session('checkout', []);
        $cart['address_id'] = $addressId;
        session(['checkout' => $cart]);
    }

    /** Resolve the address in play: chosen saved → default → guest session. */
    private function resolveAddress(): ?CustomerAddress
    {
        if (Auth::check()) {
            $chosenId = session('checkout.address_id');
            if ($chosenId) {
                $a = CustomerAddress::where('user_id', Auth::id())->find($chosenId);
                if ($a) {
                    return $a;
                }
            }

            // Prefer a checkout-ready address (default first, then any ready one) so a
            // legacy default that lacks a delivery zone never forces re-entering the form.
            $addresses = CustomerAddress::where('user_id', Auth::id())
                ->orderByDesc('is_default')->get();

            return $addresses->firstWhere(fn ($a) => $a->isCheckoutReady())
                ?? $addresses->first();
        }

        $guest = session('checkout.guest_address');
        return is_array($guest) ? (new CustomerAddress($guest)) : null;
    }

    /** Prefill the address form from the logged-in profile (so name/phone aren't retyped). */
    private function addressPrefill(): array
    {
        if (! Auth::check()) {
            $g = session('checkout.guest_address', []);
            return is_array($g) ? $g : [];
        }

        $user     = Auth::user();
        $customer = $user->customer;

        return [
            'name'         => $user->name,
            'phone'        => $user->phone,
            'full_address' => $customer?->last_full_address,
        ];
    }
}
