<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\WebsiteSetting;
use App\Services\CourierService;
use App\Services\InsufficientStockException;
use App\Services\StockService;
use App\Support\DateFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private StockService $stock)
    {
    }

    public function index(Request $request)
    {
        $status = $request->query('status', 'all');
        $search = trim((string) $request->query('q', ''));
        $src    = trim((string) $request->query('src', ''));
        $dates  = DateFilter::fromRequest($request);

        $orders = Order::with('selectedCourier')
            ->when($status === 'pending',   fn ($q) => $q->where('order_status', 'pending'))
            ->when($status === 'paid',      fn ($q) => $q->whereIn('payment_status', ['verified', 'paid']))
            ->when($status === 'delivered', fn ($q) => $q->where('order_status', 'delivered'))
            ->when($status === 'cancelled', fn ($q) => $q->where('order_status', 'cancelled'))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('order_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('mobile_number', 'like', "%{$search}%");
                });
            })
            ->when($src !== '', fn ($q) => $q->where(fn ($s) => $s->where('utm_source', $src)->orWhere('utm_campaign', $src)))
            ->tap(fn ($q) => $dates->apply($q))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $trashCount = Order::onlyTrashed()->count();

        return view('admin.orders.index', compact('orders', 'status', 'search', 'src', 'dates', 'trashCount'));
    }

    public function show(Order $order)
    {
        $order->load(['items', 'selectedCourier', 'suggestedCourier', 'zone', 'vendorOrders.vendor', 'vendorOrders.courier', 'vendorOrders.pickupPoint', 'vendorOrders.vendor.pickupPoints']);
        $couriers = Courier::orderBy('name')->get();
        $zones    = DeliveryZone::where('is_active', true)->orderBy('zone_name')->get();

        $courierStatuses = [
            'pending'           => 'অপেক্ষায়',
            'processing'        => 'প্রসেসিং',
            'ready_for_courier' => 'কুরিয়ার প্রস্তুত',
            'sent_to_courier'   => 'কুরিয়ারে পাঠানো',
            'picked_up'         => 'পিক-আপ হয়েছে',
            'in_transit'        => 'ট্রানজিটে',
            'delivered'         => 'ডেলিভারড',
            'returned'          => 'ফেরত এসেছে',
            'cancelled'         => 'বাতিল',
            'failed_delivery'   => 'ডেলিভারি ব্যর্থ',
        ];

        return view('admin.orders.show', compact('order', 'couriers', 'zones', 'courierStatuses'));
    }

    public function invoice(Order $order)
    {
        $order->load(['items', 'selectedCourier']);
        $siteName = WebsiteSetting::get('site_name', 'মসলা ঘর');
        $sitePhone = WebsiteSetting::get('phone', '');

        return view('admin.orders.invoice', compact('order', 'siteName', 'sitePhone'));
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            // paid / partial are set by phone & POS orders; saving the form must be able to keep them.
            'payment_status' => ['required', Rule::in(array_unique(['pending', 'verified', 'failed', $order->payment_status]))],
            'order_status'   => 'required|in:pending,confirmed,processing,shipped,delivered,cancelled',
        ]);

        try {
            $this->changeStatus($order, $request->order_status, $request->payment_status);
        } catch (InsufficientStockException $e) {
            return redirect()->route('admin.orders.show', $order)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'অর্ডার স্ট্যাটাস আপডেট হয়েছে।');
    }

    /**
     * Save an order's statuses and move its stock to match (also used for several orders at once).
     *
     * @throws InsufficientStockException
     */
    public function changeStatus(Order $order, string $orderStatus, string $paymentStatus): void
    {
        // Re-opening a cancelled order takes its stock again (a returned parcel stays returned).
        $reopened = $order->order_status === 'cancelled' && $orderStatus !== 'cancelled'
            && $order->stock_restored_at && $order->courier_status !== 'returned';

        DB::transaction(function () use ($order, $orderStatus, $paymentStatus, $reopened) {
            $order->update(['payment_status' => $paymentStatus, 'order_status' => $orderStatus]);
            if ($orderStatus === 'cancelled') {
                $this->stock->returnForOrder($order, 'cancel', Auth::id());
            } elseif ($reopened) {
                $this->stock->takeForOrder($order, Auth::id());
            }
        });
    }

    public function updateCourier(Request $request, Order $order)
    {
        $data = $request->validate([
            'selected_courier_id'  => 'nullable|exists:couriers,id',
            'delivery_zone_id'     => 'nullable|exists:delivery_zones,id',
            'delivery_charge'      => 'nullable|numeric|min:0',
            'courier_cost'         => 'nullable|numeric|min:0',
            'tracking_id'          => 'nullable|string|max:100',
            'consignment_id'       => 'nullable|string|max:100',
            'courier_status'       => 'nullable|string|max:50',
            'courier_note'         => 'nullable|string|max:1000',
        ]);

        // Courier can be set or cleared.
        $order->selected_courier_id = $data['selected_courier_id'] ?? null;

        // Status only changes when a value is chosen ("— পরিবর্তন না করুন —" sends blank).
        if (! empty($data['courier_status'])) {
            $order->courier_status = $data['courier_status'];
        }

        // Text fields are editable/clearable directly.
        $order->tracking_id    = $data['tracking_id'] ?? null;
        $order->consignment_id = $data['consignment_id'] ?? null;
        $order->courier_note   = $data['courier_note'] ?? null;

        // Manual delivery-charge override (blank field = keep auto/calculated).
        if (isset($data['delivery_charge']) && $data['delivery_charge'] !== null && $data['delivery_charge'] !== '') {
            $order->delivery_charge            = $data['delivery_charge'];
            $order->delivery_charge_overridden = true;
            $order->refreshTotals();
        }

        // Manual courier-cost override (blank field = keep auto/calculated).
        if (isset($data['courier_cost']) && $data['courier_cost'] !== null && $data['courier_cost'] !== '') {
            $order->courier_cost            = $data['courier_cost'];
            $order->courier_cost_overridden = true;
        }

        // Zone change.
        if (! empty($data['delivery_zone_id']) && $data['delivery_zone_id'] != $order->delivery_zone_id) {
            $zone = DeliveryZone::find($data['delivery_zone_id']);
            if ($zone) {
                $order->delivery_zone_id   = $zone->id;
                $order->delivery_zone_name = $zone->zone_name;
                $order->delivery_zone_type = $zone->zone_type;
                $order->zone_overridden    = true;
            }
        }

        // Auto-calculate suggested courier + rate. Manual overrides are preserved.
        $suggestion = app(CourierService::class)->suggestForOrder($order);
        if ($suggestion) {
            $order->suggested_courier_id = $suggestion['courier_id'];

            if (! $order->delivery_charge_overridden) {
                $order->delivery_rate_id = $suggestion['delivery_rate_id'];
                $order->delivery_charge  = $suggestion['customer_delivery_charge'];
                $order->cod_charge       = $suggestion['cod_charge'];
                $order->refreshTotals();
            }

            if (! $order->courier_cost_overridden) {
                $order->courier_cost = $suggestion['courier_cost'];
            }
        }

        $this->saveWithDue($order);

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'কুরিয়ার তথ্য আপডেট হয়েছে।');
    }

    /** Save, moving a changed due on to the vendor's customer balance as well. */
    private function saveWithDue(Order $order): void
    {
        $change = round((float) $order->due_amount - (float) $order->getOriginal('due_amount'), 2);
        DB::transaction(function () use ($order, $change) {
            $order->save();
            if ($change != 0 && $order->vendorCustomer) {
                $order->vendorCustomer->update(['due_balance' => max(0, (float) $order->vendorCustomer->due_balance + $change)]);
            }
        });
    }

    /**
     * Clear manual overrides so charges fall back to auto-calculated rates.
     */
    public function recalculateCourier(Order $order)
    {
        $order->loadMissing('items');
        $order->delivery_charge_overridden = false;
        $order->courier_cost_overridden    = false;

        $suggestion = app(CourierService::class)->suggestForOrder($order);
        if (! $suggestion) {
            $order->save();

            return redirect()->route('admin.orders.show', $order)
                ->with('error', 'অটো হিসাব করা যায়নি — এই জোন/ওজনের জন্য কোনো সক্রিয় ডেলিভারি রেট পাওয়া যায়নি।');
        }

        $order->suggested_courier_id = $suggestion['courier_id'];
        $order->delivery_rate_id     = $suggestion['delivery_rate_id'];
        $order->delivery_charge      = $suggestion['customer_delivery_charge'];
        $order->cod_charge           = $suggestion['cod_charge'];
        $order->courier_cost         = $suggestion['courier_cost'];
        $order->refreshTotals();
        $this->saveWithDue($order);

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'ডেলিভারি চার্জ ও কুরিয়ার খরচ অটো হিসাব করা হয়েছে।');
    }

    public function sendToCourier(Request $request, Order $order)
    {
        $order->loadMissing('items', 'selectedCourier');

        $warnings = app(CourierService::class)->readinessWarnings($order);
        if (! empty($warnings)) {
            return redirect()->route('admin.orders.show', $order)
                ->with('error', 'কুরিয়ারে পাঠানো যায়নি: ' . implode(' ', $warnings));
        }

        // Quote and re-order orders may not have their stock taken yet: take it now.
        if (! $order->stock_deducted_at) {
            try {
                $this->stock->takeForOrder($order, Auth::id());
            } catch (InsufficientStockException $e) {
                return redirect()->route('admin.orders.show', $order)
                    ->with('error', 'কুরিয়ারে পাঠানো যায়নি: ' . $e->getMessage() . ' পণ্যের স্টক ঠিক করে আবার পাঠান।');
            }
        }

        $result = app(CourierService::class)->send(
            $order,
            $request->input('tracking_id'),
            $request->boolean('resend')
        );

        return redirect()->route('admin.orders.show', $order)
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function markDelivered(Order $order)
    {
        $order->update([
            'courier_status' => 'delivered',
            'order_status'   => 'delivered',
            'delivered_at'   => now(),
        ]);

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'অর্ডার ডেলিভারড চিহ্নিত হয়েছে।');
    }

    public function markReturned(Order $order)
    {
        $order->update([
            'courier_status' => 'returned',
            'returned_at'    => now(),
        ]);

        // Auto-restore stock when an order is returned
        $this->stock->returnForOrder($order, 'return', Auth::id());

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'অর্ডার ফেরত চিহ্নিত হয়েছে। স্টক পুনরুদ্ধার হয়েছে।');
    }

    public function restoreStock(Order $order)
    {
        if (! $order->stock_deducted_at) {
            return redirect()->route('admin.orders.show', $order)
                ->with('error', 'এই অর্ডারের স্টক কখনো কাটা হয়নি।');
        }

        if ($order->stock_restored_at) {
            return redirect()->route('admin.orders.show', $order)
                ->with('error', 'স্টক ইতোমধ্যেই পুনরুদ্ধার হয়েছে।');
        }

        $this->stock->returnForOrder($order, 'cancel', Auth::id(), 'স্টক পুনরুদ্ধার #' . $order->order_number);

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'স্টক সফলভাবে পুনরুদ্ধার হয়েছে।');
    }

    /** Trash an order; stock goes back unless the goods already left. */
    private function moveToTrash(Order $order, ?string $reason): void
    {
        $order->forceFill(['deleted_by' => Auth::id(), 'delete_reason' => $reason])->save();
        if (! $order->goodsAreOut()) {
            $this->stock->returnForOrder($order, 'cancel', Auth::id(), 'Trash #' . $order->order_number);
        }
        $order->delete();
    }

    // ── Soft delete / trash management ───────────────────────────────────────

    /**
     * Soft-delete (trash) a single order. Order items are preserved.
     */
    public function destroy(Request $request, Order $order)
    {
        $data = $request->validate([
            'delete_reason' => 'nullable|string|max:500',
        ]);

        DB::transaction(fn () => $this->moveToTrash($order, $data['delete_reason'] ?? null));

        return redirect()->route('admin.orders.index')
            ->with('success', 'অর্ডার সফলভাবে Trash এ পাঠানো হয়েছে।');
    }

    /**
     * Bulk soft-delete selected orders.
     */
    public function bulkDestroy(Request $request)
    {
        $data = $request->validate([
            'ids'           => 'required|array|min:1',
            'ids.*'         => 'integer|exists:orders,id',
            'delete_reason' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($data) {
            Order::whereIn('id', $data['ids'])->get()->each(function (Order $order) use ($data) {
                $this->moveToTrash($order, $data['delete_reason'] ?? null);
            });
        });

        $count = count($data['ids']);

        return redirect()->route('admin.orders.index')
            ->with('success', "{$count} টি অর্ডার সফলভাবে Trash এ পাঠানো হয়েছে।");
    }

    /**
     * Trash page — list soft-deleted orders.
     */
    public function trash(Request $request)
    {
        $search = trim((string) $request->query('q', ''));

        $orders = Order::onlyTrashed()
            ->with(['selectedCourier', 'deletedBy'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('order_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('mobile_number', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('deleted_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.orders.trash', compact('orders', 'search'));
    }

    /**
     * Restore a soft-deleted order back to the active list.
     */
    public function restore($id)
    {
        $order = Order::onlyTrashed()->findOrFail($id);

        try {
            DB::transaction(function () use ($order) {
                $order->restore();
                $order->forceFill(['deleted_by' => null, 'delete_reason' => null])->save();
                // An open order needs the stock that trashing it gave back.
                if ($order->stock_restored_at && $order->order_status !== 'cancelled'
                    && $order->courier_status !== 'returned' && ! $order->goodsAreOut()) {
                    $this->stock->takeForOrder($order, Auth::id());
                }
            });
        } catch (InsufficientStockException $e) {
            return redirect()->route('admin.orders.trash')->with('error', 'Restore করা যায়নি: ' . $e->getMessage());
        }

        return redirect()->route('admin.orders.trash')
            ->with('success', 'অর্ডার সফলভাবে Restore হয়েছে।');
    }

    /**
     * Permanently delete a trashed order. Blocked for paid/delivered/completed
     * orders. Order items are hard-deleted alongside the order.
     */
    public function forceDelete($id)
    {
        if (! Auth::user()->isSuperAdmin()) {
            return redirect()->route('admin.orders.trash')
                ->with('error', 'স্থায়ীভাবে মুছে ফেলার অনুমতি শুধুমাত্র সুপার অ্যাডমিনের রয়েছে।');
        }

        $order = Order::onlyTrashed()->findOrFail($id);

        if ($order->isDeleteProtected()) {
            return redirect()->route('admin.orders.trash')
                ->with('error', 'পেইড / ডেলিভারড অর্ডার স্থায়ীভাবে মুছে ফেলা যাবে না।');
        }

        DB::transaction(function () use ($order) {
            // Orders trashed before trashing gave stock back.
            if (! $order->goodsAreOut()) {
                $this->stock->returnForOrder($order, 'cancel', Auth::id());
            }
            $order->items()->delete();
            $order->forceDelete();
        });

        return redirect()->route('admin.orders.trash')
            ->with('success', 'অর্ডার স্থায়ীভাবে মুছে ফেলা হয়েছে।');
    }
}
