<?php

namespace App\Support;

use App\Models\WebsiteSetting;
use Illuminate\Support\Facades\Auth;

/**
 * Admin-controlled checkout options and business details (Admin → চেকআউট ও স্টোর তথ্য).
 * Business details have no made-up defaults: while one is empty, visitors see nothing and a
 * signed-in admin sees a marked reminder in its place.
 */
class StoreSettings
{
    /** key => default. */
    public const BOOLS = [
        'checkout_ask_region'     => '0', // বিভাগ + জেলা
        'checkout_ask_location'   => '0', // ডেলিভারি এলাকা
        'checkout_note_enabled'   => '1',
        'checkout_email_enabled'  => '1',
        'track_by_phone_enabled'  => '1',
        'product_delivery_info'   => '1',
    ];

    /** key => [label, max length]. */
    public const BUSINESS = [
        'business_address'     => ['ব্যবসার ঠিকানা', 300],
        'business_email'       => ['ইমেইল', 150],
        'business_hours'       => ['খোলা থাকার সময়', 150],
        'trade_license_number' => ['ট্রেড লাইসেন্স নম্বর', 100],
    ];

    public static function on(string $key): bool
    {
        return filter_var(WebsiteSetting::get($key, self::BOOLS[$key] ?? '0'), FILTER_VALIDATE_BOOLEAN);
    }

    public static function askRegion(): bool { return self::on('checkout_ask_region'); }
    public static function askLocation(): bool { return self::on('checkout_ask_location'); }

    public static function text(string $key): string
    {
        return trim(WebsiteSetting::get($key));
    }

    /** Filled business details for visitors: label => value. */
    public static function business(): array
    {
        $rows = [];
        foreach (self::BUSINESS as $key => [$label]) {
            if (($value = self::text($key)) !== '') {
                $rows[$key] = ['label' => $label, 'value' => $value];
            }
        }

        return $rows;
    }

    /** Labels still empty — only for a signed-in admin. */
    public static function missingBusiness(): array
    {
        return self::viewerIsAdmin()
            ? collect(self::BUSINESS)->filter(fn ($v, $key) => self::text($key) === '')->map(fn ($v) => $v[0])->values()->all()
            : [];
    }

    public static function viewerIsAdmin(): bool
    {
        return (bool) Auth::user()?->is_admin;
    }

    public static function searchPlaceholder(): string
    {
        return self::text('search_placeholder') ?: 'মসলা, বাদাম, খেজুর খুঁজুন…';
    }
}
