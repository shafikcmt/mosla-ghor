<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorStockMovement;
use App\Notifications\LowStockNotification;
use App\Support\VendorSettings;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for product on-hand changes + the movement ledger.
 *
 * Spice products store on-hand in kg (`products.stock`);
 * vendor unit-managed products use `products.stock_qty`. `Product::onHand()` /
 * `applyOnHand()` abstract that away so this service treats both uniformly.
 */
class StockService
{
    /**
     * Apply a signed delta to a product's on-hand and append a ledger row.
     * Runs in a row-locked transaction to avoid races.
     *
     * @param  array{reference_type?:?string,reference_id?:?int,note?:?string,created_by?:?int,allow_negative?:bool}  $opts
     */
    public function record(Product $product, string $type, float $delta, array $opts = []): VendorStockMovement
    {
        $allowNegative = ($opts['allow_negative'] ?? false) || VendorSettings::stockNegativeAllowed();

        $movement = DB::transaction(function () use ($product, $type, $delta, $opts, $allowNegative) {
            /** @var Product $p */
            $p    = Product::lockForUpdate()->findOrFail($product->id);
            $prev = $p->onHand();
            $new  = $prev + $delta;

            if ($new < 0 && ! $allowNegative) {
                throw new InsufficientStockException('দুঃখিত, ' . ($p->name_bn ?: 'পণ্যটি') . '-এর পর্যাপ্ত স্টক নেই।');
            }

            $p->applyOnHand($new);   // clamps stored value to >= 0
            $p->save();

            $actual = $p->onHand();  // post-clamp value actually stored

            return VendorStockMovement::create([
                'vendor_id'          => $p->vendor_id,
                'product_id'         => $p->id,
                'product_variant_id' => null,
                'type'               => $type,
                'quantity'           => $delta,
                'previous_stock'     => $prev,
                'new_stock'          => $actual,
                'reference_type'     => $opts['reference_type'] ?? null,
                'reference_id'       => $opts['reference_id'] ?? null,
                'note'               => $opts['note'] ?? null,
                'created_by'         => $opts['created_by'] ?? null,
            ]);
        });

        $this->maybeNotifyLowStock($product->fresh(), $delta);

        return $movement;
    }

    public function add(Product $product, float $qty, array $opts = []): VendorStockMovement
    {
        return $this->record($product, 'add', abs($qty), $opts);
    }

    public function reduce(Product $product, float $qty, array $opts = []): VendorStockMovement
    {
        return $this->record($product, 'reduce', -abs($qty), $opts);
    }

    /** Set on-hand to an absolute target (logs the delta as an adjustment). */
    public function adjust(Product $product, float $target, array $opts = []): VendorStockMovement
    {
        $delta = $target - $product->onHand();
        return $this->record($product, 'adjustment', $delta, $opts);
    }

    /**
     * Take an order's stock, once. Does nothing while the order already holds it, so
     * it is safe to call again. Throws (and takes nothing) when a product is short.
     */
    public function takeForOrder(Order $order, ?int $by = null): bool
    {
        return DB::transaction(function () use ($order, $by) {
            $locked = Order::withTrashed()->lockForUpdate()->findOrFail($order->id);
            if ($locked->holdsStock()) {
                return false;
            }
            $this->deductForOrder($order->load('items'), $by);
            $order->forceFill(['stock_deducted_at' => now(), 'stock_restored_at' => null])->save();

            return true;
        });
    }

    /** Give an order's stock back, once. Does nothing when the order holds none. */
    public function returnForOrder(Order $order, string $type = 'cancel', ?int $by = null, ?string $note = null): bool
    {
        return DB::transaction(function () use ($order, $type, $by, $note) {
            $locked = Order::withTrashed()->lockForUpdate()->findOrFail($order->id);
            if (! $locked->holdsStock()) {
                return false;
            }
            $this->restoreForOrder($order->load('items'), $type, $by, $note);
            $order->forceFill(['stock_restored_at' => now()])->save();

            return true;
        });
    }

    /** Deduct stock for every line of an order. Use takeForOrder() unless you track the state yourself. */
    private function deductForOrder(Order $order, ?int $by = null): void
    {
        foreach ($order->items as $item) {
            $product = $item->product_id ? Product::find($item->product_id) : null;
            if (! $product) {
                continue;
            }
            $qty  = $this->itemQuantity($item, $product);
            $note = 'অর্ডার #' . $order->order_number;
            if ($qty === null) {
                // e.g. a quote in "bag" when nobody told us how many kg a bag holds.
                $note .= ' — ' . $item->quantityLabel() . ': একক মেলানো যায়নি, স্টক হাতে ঠিক করুন';
            } elseif ($qty <= 0) {
                continue;
            }
            $this->record($product, 'order', -(float) $qty, [
                'reference_type' => 'order',
                'reference_id'   => $order->id,
                'note'           => \Illuminate\Support\Str::limit($note, 250, ''),
                'created_by'     => $by,
            ]);
        }
    }

    /**
     * Put back exactly what the ledger says this order still holds. Orders placed on
     * the website before stock was kept in grams have no ledger rows: they took whole
     * kg per product from `stock`, so the same whole kg goes back.
     */
    private function restoreForOrder(Order $order, string $type, ?int $by, ?string $note): void
    {
        $movements = VendorStockMovement::where('reference_type', 'order')->where('reference_id', $order->id)->get();
        $note ??= ($type === 'return' ? 'ফেরত' : 'বাতিল') . ' #' . $order->order_number;

        if ($movements->isEmpty()) {
            $grams = $order->items->whereNotNull('product_id')->groupBy('product_id')
                ->map(fn ($items) => (int) $items->sum('quantity_gram'));
            foreach ($grams as $productId => $total) {
                Product::where('id', $productId)->increment('stock', (int) ceil($total / 1000));
            }

            return;
        }

        foreach ($movements->groupBy('product_id') as $productId => $rows) {
            // new - previous is what really moved (rounding and the floor at 0 included).
            $held    = -round($rows->sum(fn ($m) => (float) $m->new_stock - (float) $m->previous_stock), 3);
            $product = $productId ? Product::find($productId) : null;
            if (! $product || $held <= 0) {
                continue;
            }
            $this->record($product, $type, $held, [
                'reference_type' => 'order',
                'reference_id'   => $order->id,
                'note'           => $note,
                'created_by'     => $by,
                'allow_negative' => true,
            ]);
        }
    }

    /**
     * Append a ledger row WITHOUT changing stock — used by the public checkout,
     * which deducts inline and only needs the movement recorded for history.
     */
    public function logOnly(Product $product, string $type, float $delta, float $previous, float $new, array $opts = []): void
    {
        VendorStockMovement::create([
            'vendor_id'          => $product->vendor_id,
            'product_id'         => $product->id,
            'product_variant_id' => null,
            'type'               => $type,
            'quantity'           => $delta,
            'previous_stock'     => $previous,
            'new_stock'          => $new,
            'reference_type'     => $opts['reference_type'] ?? null,
            'reference_id'       => $opts['reference_id'] ?? null,
            'note'               => $opts['note'] ?? null,
            'created_by'         => $opts['created_by'] ?? null,
        ]);
    }

    /** Quantity to move for an order line, in the unit on-hand is kept in. Null = cannot be converted. */
    public function itemQuantity($item, Product $product): ?float
    {
        // Pack line from an admin phone order (3 × "২৫ গ্রাম প্যাক"): quantity counts
        // packs, so use the real weight instead.
        $isPack = $item->price_id && $item->unit && str_ends_with($item->unit, 'প্যাক');
        if ($item->quantity_gram && ($isPack || $item->quantity === null)) {
            return $product->gramsToStock((float) $item->quantity_gram);
        }
        if ($item->quantity === null) {
            return 0.0;
        }

        $qty  = (float) $item->quantity;
        $unit = $this->unitKey($item->unit);
        if ($unit === '' || $unit === $this->unitKey($product->stockUnit())) {
            return $qty;
        }
        // Another unit (wholesale quote in carton / bag / ton): go through its weight.
        $kg = $product->unitInKg($unit);

        return $kg === null ? null : $product->gramsToStock($qty * $kg * 1000);
    }

    private function unitKey(?string $unit): string
    {
        return ['কেজি' => 'kg', 'piece' => 'pcs'][$unit] ?? (string) $unit;
    }

    /** Fire a low-stock notification to the vendor + admins after a reduction. */
    protected function maybeNotifyLowStock(?Product $product, float $delta): void
    {
        if (! $product || $delta >= 0) {
            return;
        }
        $status = $product->stockStatus();
        if ($status === 'in_stock') {
            return;
        }
        try {
            $notification = new LowStockNotification($product);

            if ($product->vendor_id && $product->vendor && $product->vendor->user) {
                $product->vendor->user->notify($notification);
            }
            User::where('is_admin', true)->get()->each->notify($notification);
        } catch (\Throwable) {
            // Non-critical — never let a notification failure break a stock change.
        }
    }
}
