<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Support\Gtm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GtmTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const ID = 'GTM-KTWJ5BLD';

    private function product(string $slug = 'cumin', array $attrs = []): Product
    {
        $p = Product::create(array_replace(['name_bn' => 'গোটা জিরা', 'name_en' => 'Cumin', 'slug' => $slug, 'stock' => 10,
            'retail_price_1kg' => 500, 'is_active' => true, 'show_in_retail' => true, 'show_in_wholesale' => false], $attrs));
        $p->syncPrices();

        return $p;
    }

    private function order(Product $product, float $unit, int $qty, float $delivery, float $grand): Order
    {
        $row = ['order_number' => 'MM-GTM-1001', 'customer_name' => 'Secret Customer', 'mobile_number' => '01712345678',
            'full_address' => 'House 7 Secret Road', 'grand_total' => $grand, 'delivery_charge' => $delivery,
            'created_at' => now(), 'updated_at' => now()];
        $id = DB::table('orders')->insertGetId($this->fill('orders', $row));
        DB::table('order_items')->insert($this->fill('order_items', [
            'order_id' => $id, 'product_id' => $product->id, 'product_name' => $product->name_bn, 'variant_name' => '1 কেজি',
            'unit_price' => $unit, 'line_total' => $unit * $qty, 'created_at' => now(), 'updated_at' => now(),
        ]));

        return Order::findOrFail($id);
    }

    private function fill(string $table, array $row): array
    {
        foreach (Schema::getColumns($table) as $c) {
            if ($c['nullable'] || $c['default'] !== null || $c['auto_increment'] || array_key_exists($c['name'], $row)) {
                continue;
            }
            $t = strtolower($c['type_name']);
            $row[$c['name']] = match (true) {
                str_contains($t, 'int'), str_contains($t, 'dec'), str_contains($t, 'num'), str_contains($t, 'real'),
                str_contains($t, 'float'), str_contains($t, 'double') => 0,
                str_contains($t, 'date'), str_contains($t, 'time') => now(),
                default => 'test',
            };
        }

        return $row;
    }

    /** dataLayer events embedded by gtm-events.blade.php (everything pushed after the page context). */
    private function events(string $html): array
    {
        if (! preg_match('#\}\)\((\[.*?\])\);\s*</script>#s', $html, $m)) {
            return [];
        }

        return json_decode($m[1], true) ?? [];
    }

    private function event(string $html, string $name): ?array
    {
        foreach ($this->events($html) as $e) {
            if (($e['event'] ?? null) === $name) {
                return $e;
            }
        }

        return null;
    }

    public function test_official_snippet_is_installed_once_on_public_pages(): void
    {
        $this->product();
        $this->product('wholesale-only', ['show_in_retail' => false, 'show_in_wholesale' => true]);

        foreach (['/', '/products/cumin', '/wholesale/products/wholesale-only', '/faq', '/about', '/privacy-policy', '/track-order',
                  '/wholesale/enquiry-bag', '/login', '/register', '/login/otp', '/this-page-does-not-exist'] as $path) {
            $html = $this->get($path)->getContent();
            $this->assertSame(1, substr_count($html, 'https://www.googletagmanager.com/gtm.js?id='), "gtm.js x1 on $path");
            $this->assertSame(1, substr_count($html, 'https://www.googletagmanager.com/ns.html?id='.self::ID), "noscript x1 on $path");
            $this->assertSame(1, substr_count($html, "'dataLayer','".self::ID."'"), "container id x1 on $path");
            $this->assertStringNotContainsString('gtag(', $html, "no second GA4 install on $path");
        }
    }

    public function test_head_snippet_follows_the_opening_head_and_noscript_follows_the_opening_body(): void
    {
        $html = $this->get('/faq')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<head>\s*<script>window\.dataLayer=window\.dataLayer\|\|\[\];window\.dataLayer\.push\(\{[^<]*\}\);</script>\s*<!-- Google Tag Manager -->#', $html);
        $this->assertMatchesRegularExpression('#<body[^>]*>\s*<!-- Google Tag Manager \(noscript\) -->\s*<noscript><iframe src="https://www\.googletagmanager\.com/ns\.html\?id='.self::ID.'"#', $html);
    }

    public function test_no_gtm_on_admin_vendor_or_maintenance_surfaces_and_no_hardcoded_ga4_id(): void
    {
        foreach (['/admin/login', '/vendor/login'] as $path) {
            $this->assertStringNotContainsString('googletagmanager.com', $this->get($path)->getContent(), $path);
        }
        // GA4 Measurement IDs belong inside GTM only.
        $this->assertDoesNotMatchRegularExpression('/\bG-[A-Z0-9]{8,12}\b/', file_get_contents(resource_path('views/partials/analytics/gtm-head.blade.php')));
        $this->assertStringNotContainsString('gtag', file_get_contents(public_path('js/mosla-datalayer.js')));
    }

    public function test_gtm_can_be_switched_off_and_a_bad_id_is_never_printed(): void
    {
        config(['services.gtm.container_id' => '']);
        $this->assertStringNotContainsString('googletagmanager.com', $this->get('/')->getContent());

        config(['services.gtm.container_id' => '"></script><script>alert(1)</script>']);
        $html = $this->get('/')->getContent();
        $this->assertStringNotContainsString('googletagmanager.com', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
    }

    public function test_page_context_has_no_event_key_so_page_view_is_not_duplicated(): void
    {
        $html = $this->get('/faq')->getContent();
        preg_match('#window\.dataLayer\.push\((\{[^<]*\})\);</script>#', $html, $m);
        $ctx = json_decode($m[1], true);
        $this->assertSame('content', $ctx['page_type']);
        $this->assertArrayNotHasKey('event', $ctx);
        $this->assertStringNotContainsString("event:'page_view'", $html);
        $this->assertNull($this->event($html, 'page_view'));
    }

    public function test_view_item_on_product_page_uses_real_product_and_price(): void
    {
        $this->product();
        $e = $this->event($this->get('/products/cumin')->assertOk()->getContent(), 'view_item');
        $this->assertNotNull($e);
        $this->assertSame('BDT', $e['ecommerce']['currency']);
        $item = $e['ecommerce']['items'][0];
        $this->assertSame((string) Product::where('slug', 'cumin')->value('id'), $item['item_id']);
        $this->assertSame('গোটা জিরা', $item['item_name']);
        $this->assertGreaterThan(0, $item['price']);
        $this->assertSame($item['price'], $e['ecommerce']['value']);
    }

    public function test_wholesale_only_product_view_item_has_no_invented_price(): void
    {
        $this->product('ws', ['show_in_retail' => false, 'show_in_wholesale' => true]);
        $e = $this->event($this->get('/wholesale/products/ws')->assertOk()->getContent(), 'view_item');
        $this->assertNotNull($e);
        $this->assertArrayNotHasKey('price', $e['ecommerce']['items'][0]);
        $this->assertArrayNotHasKey('value', $e['ecommerce']);
    }

    public function test_purchase_uses_real_order_data_fires_once_and_exposes_no_personal_data(): void
    {
        $product = $this->product();
        $order = $this->order($product, 250.0, 2, 60.0, 560.0); // items 500 + delivery 60

        // A stranger opening the success URL (no one-time flag) gets nothing.
        $this->assertNull($this->event($this->get(route('order.success', $order->order_number))->assertOk()->getContent(), 'purchase'));

        $html = $this->withSession([Gtm::PURCHASE_KEY => $order->order_number])
            ->get(route('order.success', $order->order_number))->assertOk()->getContent();
        $e = $this->event($html, 'purchase');
        $this->assertNotNull($e);
        $this->assertSame('MM-GTM-1001', $e['ecommerce']['transaction_id']);
        $this->assertSame('BDT', $e['ecommerce']['currency']);
        $this->assertEquals(500.0, $e['ecommerce']['value']);     // items only
        $this->assertEquals(60.0, $e['ecommerce']['shipping']);   // delivery kept separate
        $item = $e['ecommerce']['items'][0];
        $this->assertSame((string) $product->id, $item['item_id']);
        $this->assertSame(2, $item['quantity']);
        $this->assertEquals(250.0, $item['price']);
        $this->assertSame(1, count(array_filter($this->events($html), fn ($x) => ($x['event'] ?? '') === 'purchase')));

        // PII never reaches the data layer.
        $payload = json_encode($this->events($html), JSON_UNESCAPED_UNICODE);
        foreach (['Secret Customer', '01712345678', 'Secret Road'] as $secret) {
            $this->assertStringNotContainsString($secret, $payload);
        }

        // Refresh: the flag was consumed → no second purchase.
        $this->assertNull($this->event($this->get(route('order.success', $order->order_number))->getContent(), 'purchase'));
    }

    public function test_begin_checkout_helper_builds_ga4_items_and_ignores_unchanged_refresh(): void
    {
        $product = $this->product();
        $lines = [['product_id' => $product->id, 'product_name' => 'গোটা জিরা', 'label' => '500g', 'unit_price' => 300, 'line_total' => 600, 'qty' => 2]];

        $this->get('/'); // boots a request + session
        Gtm::beginCheckout($lines);
        Gtm::beginCheckout($lines); // refresh with the same cart within 30 minutes
        $events = Gtm::events();
        $this->assertCount(1, $events);
        $this->assertSame('begin_checkout', $events[0]['event']);
        $this->assertEquals(600.0, $events[0]['ecommerce']['value']);
        $this->assertSame('500g', $events[0]['ecommerce']['items'][0]['item_variant']);
    }

    public function test_login_sign_up_and_form_events_are_flashed_to_the_next_page_once(): void
    {
        $this->withSession(['gtm_next' => [['event' => 'login', 'method' => 'otp'], ['event' => 'contact_form_submit', 'form_type' => 'wholesale_enquiry']]]);
        $html = $this->get('/faq')->getContent();
        $this->assertSame('otp', $this->event($html, 'login')['method']);
        $this->assertSame('wholesale_enquiry', $this->event($html, 'contact_form_submit')['form_type']);

        $again = $this->get('/faq')->getContent();
        $this->assertNull($this->event($again, 'login'));
        $this->assertNull($this->event($again, 'contact_form_submit'));
    }

    public function test_product_cards_carry_select_item_data_and_the_helper_script_is_loaded(): void
    {
        $this->product();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-ga-id="'.Product::where('slug', 'cumin')->value('id').'"', $html);
        $this->assertStringContainsString('js/mosla-datalayer.js', $html);
        $this->assertSame(1, substr_count($html, 'js/mosla-datalayer.js'));
    }
}
