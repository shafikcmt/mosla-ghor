<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPrice;
use Illuminate\Support\Facades\Log;

/**
 * Google Tag Manager data layer (GA4 recommended e-commerce shapes).
 *
 * GA4 itself is configured inside GTM — this class only (a) says whether/which container to load and
 * (b) builds dataLayer events from REAL application data (orders, products, carts). Nothing here sends
 * personal data: no names, phones, e-mails, addresses, payment details or user ids.
 *
 * Server-built events are queued per request (events()) or flashed to the next page (flash()) and
 * pushed by partials/analytics/gtm-events.blade.php. Browser-only interactions (add_to_cart, search,
 * clicks …) live in public/js/mosla-datalayer.js.
 */
class Gtm
{
    public const CURRENCY = 'BDT';
    public const PURCHASE_KEY = 'gtm_purchase';
    private const NEXT_KEY = 'gtm_next';
    private const CHECKOUT_KEY = 'gtm_checkout';
    private const QUEUE_ATTR = 'gtm.queue';
    private const OFF_ATTR = 'gtm.disabled';

    /** Valid container id (GTM-XXXXXXX) or null when GTM is switched off / misconfigured. */
    public static function containerId(): ?string
    {
        $id = strtoupper(trim((string) config('services.gtm.container_id')));

        return preg_match('/^GTM-[A-Z0-9]{4,12}$/', $id) ? $id : null;
    }

    public static function active(): bool
    {
        return self::containerId() !== null && ! request()->attributes->get(self::OFF_ATTR, false);
    }

    /** No tracking on this page (e.g. maintenance notices that reuse the storefront layout). */
    public static function disableForPage(): void
    {
        request()->attributes->set(self::OFF_ATTR, true);
    }

    /** Non-event page context for GTM variables (merged into the data layer, fires nothing). */
    public static function pageContext(?string $forced = null): array
    {
        return ['page_type' => $forced ?: self::pageType(), 'site_language' => 'bn'];
    }

    public static function pageType(): string
    {
        $request = request();
        $name = (string) $request->route()?->getName();
        if ($request->is('/')) {
            return 'home';
        }

        return match (true) {
            in_array($name, ['products.show', 'customer.wholesale.products.show'], true) => 'product',
            str_starts_with($name, 'checkout.') => 'checkout',
            $name === 'order.success' => 'order_success',
            $name === 'track-order' => 'track_order',
            $name === 'wholesale.enquiry-bag' => 'enquiry_bag',
            $name === 'faq' || str_starts_with($name, 'legal.') => 'content',
            in_array($name, ['customer.login', 'customer.register', 'customer.login.otp', 'customer.login.otp.verify', 'customer.set-password.show', 'customer.social.phone'], true) => 'auth',
            str_starts_with($name, 'customer.') => 'account',
            default => 'other',
        };
    }

    // ── queue ────────────────────────────────────────────────────────────

    /** Queue a plain (non e-commerce) event for this page. */
    public static function push(string $event, array $params = []): void
    {
        self::enqueue(['event' => $event] + $params);
    }

    /** Queue a GA4 e-commerce event ({event, ecommerce:{currency, value, items, …}}). */
    public static function ecommerce(string $event, array $items, ?float $value = null, array $extra = []): void
    {
        if ($items === []) {
            return;
        }
        $ecommerce = ['currency' => self::CURRENCY];
        if ($value !== null) {
            $ecommerce['value'] = round($value, 2);
        }
        self::enqueue(['event' => $event, 'ecommerce' => $ecommerce + $extra + ['items' => array_values($items)]]);
    }

    /** Hold an event for the NEXT rendered page (after a redirect: login, sign_up, form submit). */
    public static function flash(string $event, array $params = []): void
    {
        if (self::containerId() === null) {
            return;
        }
        $next = (array) session(self::NEXT_KEY, []);
        $next[] = ['event' => $event] + $params;
        session([self::NEXT_KEY => array_slice($next, -5)]);
    }

    /** Events for this page: flashed ones from the previous request first, then this request's queue. */
    public static function events(): array
    {
        $flashed = (array) session()->pull(self::NEXT_KEY, []);

        return array_values(array_merge($flashed, (array) request()->attributes->get(self::QUEUE_ATTR, [])));
    }

    private static function enqueue(array $payload): void
    {
        if (self::containerId() === null) {
            return;
        }
        $queue = (array) request()->attributes->get(self::QUEUE_ATTR, []);
        $queue[] = $payload;
        request()->attributes->set(self::QUEUE_ATTR, $queue);
    }

    // ── items ────────────────────────────────────────────────────────────

    /** GA4 item for a product (optionally a specific pack/price). item_id = product id everywhere. */
    public static function productItem(Product $product, ?ProductPrice $pack = null, int $quantity = 1): array
    {
        $price = $pack ? (float) $pack->final_price : null;

        return self::item([
            'item_id' => $product->id,
            'item_name' => $product->display_name,
            'item_category' => $product->cat?->name_bn,
            'item_brand' => $product->brand,
            'item_variant' => $pack?->label,
            'price' => $price,
            'quantity' => $quantity,
        ]);
    }

    /** Drop empty fields, normalise types (GA4 wants string ids, numeric price/quantity). */
    public static function item(array $item): array
    {
        $out = [
            'item_id' => (string) ($item['item_id'] ?? ''),
            'item_name' => trim((string) ($item['item_name'] ?? '')),
        ];
        foreach (['item_brand', 'item_category', 'item_variant'] as $key) {
            if (isset($item[$key]) && trim((string) $item[$key]) !== '') {
                $out[$key] = trim((string) $item[$key]);
            }
        }
        if (isset($item['price']) && $item['price'] !== null) {
            $out['price'] = round((float) $item['price'], 2);
        }
        $out['quantity'] = max(1, (int) ($item['quantity'] ?? 1));

        return $out;
    }

    /** Items from the checkout cart ($items of CheckoutService::resolveItems) or order-shaped rows. */
    public static function itemsFromLines(iterable $lines): array
    {
        $items = [];
        foreach ($lines as $line) {
            $line = is_array($line) ? $line : (array) $line;
            if (empty($line['product_id'])) {
                continue;
            }
            $unit = (float) ($line['unit_price'] ?? 0);
            $total = (float) ($line['line_total'] ?? 0);
            // Packs: explicit qty/quantity first; orders store only unit_price + line_total.
            $qty = (int) ($line['qty'] ?? $line['quantity'] ?? 0);
            if ($qty < 1) {
                $qty = ($unit > 0 && $total > 0) ? (int) round($total / $unit) : 1;
            }
            $items[] = self::item([
                'item_id' => $line['product_id'],
                'item_name' => $line['product_name'] ?? '',
                'item_variant' => $line['label'] ?? ($line['variant_name'] ?? null),
                'price' => $unit > 0 ? $unit : ($qty > 0 ? $total / $qty : 0),
                'quantity' => $qty,
            ]);
        }

        return $items;
    }

    // ── events ───────────────────────────────────────────────────────────

    /** view_item: a product page. Wholesale-only products have no public price → no price/value. */
    public static function viewItem(Product $product, ?ProductPrice $pack = null): void
    {
        self::ecommerce('view_item', [self::productItem($product, $pack)], $pack ? (float) $pack->final_price : null);
    }

    /**
     * begin_checkout: the order-review step. A refresh / back-navigation with an unchanged cart within
     * 30 minutes is ignored (same idea as the Meta pixel); cleared when an order is placed.
     */
    public static function beginCheckout(iterable $lines): void
    {
        $items = self::itemsFromLines($lines);
        if (! $items || self::containerId() === null) {
            return;
        }
        $fingerprint = md5(json_encode(array_map(fn ($i) => [$i['item_id'], $i['quantity'], $i['price'] ?? 0], $items)));
        $seen = session(self::CHECKOUT_KEY);
        if (is_array($seen) && ($seen['fp'] ?? null) === $fingerprint && time() - (int) ($seen['at'] ?? 0) < 1800) {
            return;
        }
        session([self::CHECKOUT_KEY => ['fp' => $fingerprint, 'at' => time()]]);

        self::ecommerce('begin_checkout', $items, array_sum(array_map(fn ($i) => ($i['price'] ?? 0) * $i['quantity'], $items)));
    }

    /** Arm the one-time purchase flag (called when the order is really stored). */
    public static function armPurchase(Order $order): void
    {
        session([self::PURCHASE_KEY => $order->order_number]);
        session()->forget(self::CHECKOUT_KEY);
    }

    /**
     * purchase: only for the browser that just placed this order, once. Real order data:
     * value = what the customer pays for the items (grand total minus delivery, which is sent as
     * `shipping`, so GA4 revenue excludes shipping). No customer details are included.
     */
    public static function purchaseIfArmed(Order $order): void
    {
        if (session(self::PURCHASE_KEY) !== $order->order_number) {
            return;
        }
        session()->forget(self::PURCHASE_KEY);

        try {
            $order->loadMissing('items');
            $items = self::itemsFromLines($order->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'product_name' => $i->product_name, 'variant_name' => $i->variant_name,
                'unit_price' => $i->unit_price, 'line_total' => $i->line_total,
            ])->all());
            if (! $items) {
                return;
            }
            $shipping = (float) $order->delivery_charge;
            $value = max(0.0, (float) $order->grand_total - $shipping);
            self::ecommerce('purchase', $items, $value, [
                'transaction_id' => (string) $order->order_number,
                'shipping' => round($shipping, 2),
            ]);
        } catch (\Throwable $e) {
            Log::warning('GTM purchase event skipped.', ['error' => get_class($e)]);
        }
    }
}
