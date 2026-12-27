<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliverySetting;
use App\Models\DeliveryZone;
use App\Support\StoreSettings;
use App\Models\WebsiteSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** One page for everything customers see about delivery: charge, time and free delivery per zone. */
class DeliverySettingController extends Controller
{
    public function index()
    {
        return view('admin.delivery-settings', [
            'settings' => DeliverySetting::current(),
            'zones'    => DeliveryZone::orderByDesc('is_active')->orderBy('sort_order')->orderBy('zone_name')->get(),
            'showOnProduct' => StoreSettings::on('product_delivery_info'),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'free_delivery_minimum_amount' => 'nullable|numeric|min:1|max:9999999',
            'delivery_note'                => 'nullable|string|max:1000',
            'zones'                        => 'nullable|array',
            'zones.*.delivery_charge'      => 'required|numeric|min:0|max:99999',
            'zones.*.delivery_days'        => 'nullable|string|max:60',
            'zones.*.free_delivery_minimum_amount' => 'nullable|numeric|min:1|max:9999999',
        ], [
            'zones.*.delivery_charge.required' => 'প্রতিটি জোনের ডেলিভারি চার্জ দিন।',
        ]);
        $zones = collect($data['zones'] ?? []);
        $freeOn = $request->boolean('enable_free_delivery');

        // Switched on without any amount would silently do nothing.
        $hasAmount = filled($data['free_delivery_minimum_amount'] ?? null)
            || $zones->contains(fn ($zone, $id) => $request->boolean("zones.$id.free_delivery_enabled") && filled($zone['free_delivery_minimum_amount'] ?? null));
        if ($freeOn && ! $hasAmount) {
            return back()->withInput()->withErrors(['free_delivery_minimum_amount' => 'ফ্রি ডেলিভারি চালু করতে কত টাকার অর্ডারে ফ্রি হবে সেটি দিন।']);
        }

        DB::transaction(function () use ($request, $data, $zones, $freeOn) {
            DeliverySetting::current()->update([
                'free_delivery_minimum_amount' => $data['free_delivery_minimum_amount'] ?? null,
                'enable_free_delivery'         => $freeOn,
                'delivery_note'                => $data['delivery_note'] ?? null,
            ]);
            foreach (DeliveryZone::whereIn('id', $zones->keys())->get() as $zone) {
                $row = $zones[$zone->id];
                $zone->update([
                    'delivery_charge'              => $row['delivery_charge'],
                    'delivery_days'                => $row['delivery_days'] ?? null,
                    'free_delivery_enabled'        => $request->boolean("zones.{$zone->id}.free_delivery_enabled"),
                    'free_delivery_minimum_amount' => $row['free_delivery_minimum_amount'] ?? null,
                ]);
            }
            WebsiteSetting::updateOrCreate(['key' => 'product_delivery_info'], ['value' => $request->boolean('product_delivery_info') ? '1' : '0']);
        });

        return redirect()->route('admin.delivery-settings.index')
            ->with('success', 'ডেলিভারি সেটিং আপডেট হয়েছে।');
    }
}
