<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WebsiteSetting;
use App\Support\StoreSettings;
use Illuminate\Http\Request;

/** Checkout form options, order tracking, and the business details shown for trust. */
class StoreSettingController extends Controller
{
    /** Switches on this page (product_delivery_info lives on the delivery page). */
    private const SWITCHES = ['checkout_ask_region', 'checkout_ask_location', 'checkout_note_enabled', 'checkout_email_enabled', 'track_by_phone_enabled'];

    public function index()
    {
        return view('admin.store-settings', ['guestCheckout' => \App\Support\AuthSettings::guestCheckout()]);
    }

    public function update(Request $request)
    {
        $rules = ['business_email' => ['nullable', 'email', 'max:150']];
        foreach (StoreSettings::BUSINESS as $key => [$label, $max]) {
            $rules[$key] ??= ['nullable', 'string', 'max:'.$max];
        }
        $data = $request->validate($rules + [
            'return_shipping_rule' => ['nullable', 'string', 'max:500'],
            'search_placeholder'   => ['nullable', 'string', 'max:60'],
        ], ['business_email.email' => 'সঠিক ইমেইল ঠিকানা দিন।']);

        foreach (self::SWITCHES as $key) {
            $this->save($key, $request->boolean($key) ? '1' : '0');
        }
        foreach ($data as $key => $value) {
            $this->save($key, trim((string) $value));
        }

        return redirect()->route('admin.store-settings.index')->with('success', 'সেটিং সংরক্ষণ হয়েছে।');
    }

    private function save(string $key, string $value): void
    {
        WebsiteSetting::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
