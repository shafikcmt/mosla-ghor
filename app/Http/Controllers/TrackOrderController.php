<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\Phone;
use App\Support\StoreSettings;
use Illuminate\Http\Request;

class TrackOrderController extends Controller
{
    /** Phone-only lookups show recent orders only. */
    private const RECENT_DAYS = 90;
    private const RECENT_LIMIT = 5;

    public function index()
    {
        return $this->page(false);
    }

    /**
     * Order number + phone → full status of that order.
     * Phone only (when allowed in admin) → status of recent orders. Anyone can type a phone
     * number, so those results never include the name, address, items, courier tracking or the
     * full order number (which would open the order receipt).
     */
    public function track(Request $request)
    {
        $phoneOnly = StoreSettings::on('track_by_phone_enabled');
        $data = $request->validate([
            'order_number' => [$phoneOnly ? 'nullable' : 'required', 'string', 'max:50'],
            'phone'        => ['required', 'string', 'max:30', function ($attribute, $value, $fail) {
                if (! preg_match('/^01[3-9]\d{8}$/', (string) Phone::normalize($value))) {
                    $fail('সঠিক মোবাইল নম্বর দিন। যেমন: 01700000000');
                }
            }],
        ], [
            'order_number.required' => 'অর্ডার নম্বর দিন।',
            'phone.required'        => 'মোবাইল নম্বর দিন।',
        ]);

        $phone = Phone::normalize($data['phone']);
        $number = strtoupper(trim((string) ($data['order_number'] ?? '')));
        $query = Order::whereIn('mobile_number', array_unique([$phone, trim($data['phone'])]))->with('selectedCourier');

        if ($number !== '') {
            return $this->page(true, $query->whereIn('order_number', array_unique([$number, trim($data['order_number'])]))->first());
        }

        return $this->page(true, null, $query->where('created_at', '>=', now()->subDays(self::RECENT_DAYS))
            ->latest('id')->limit(self::RECENT_LIMIT)->get());
    }

    private function page(bool $searched, ?Order $order = null, $recent = null)
    {
        return view('track-order', [
            'searched'  => $searched,
            'order'     => $order,
            'recent'    => $recent ?? collect(),
            'phoneOnly' => StoreSettings::on('track_by_phone_enabled'),
        ]);
    }
}
