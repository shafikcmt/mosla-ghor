<?php

namespace Tests\Feature;

use App\Models\{DeliverySetting, DeliveryZone, Order, PaymentSetting, Product, User, WebsiteSetting};
use App\Support\{MessengerLink, MetaCapi, ProductText, StoreSettings, Thumb};
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Ordering without an account, plus the admin switches that shape it. */
class GuestCheckoutTest extends TestCase
{
    private DeliveryZone $zone;
    private int $priceId;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->zone = DeliveryZone::create(['zone_name' => 'ঢাকা সিটি', 'zone_type' => 'inside_dhaka', 'delivery_charge' => 80, 'is_active' => true]);
        $this->zone->locations()->create(['location_name' => 'City', 'is_active' => true]);
        $this->product = Product::create(['name_bn' => 'জিরা', 'slug' => 'jira', 'unit' => 'kg', 'stock' => 100, 'retail_price_1kg' => 500, 'is_active' => true, 'show_in_retail' => true,
            'description' => "## উপকারিতা\n**খাঁটি** জিরা\n- এক\n- দুই <script>alert(1)</script>"]);
        $this->product->syncPrices();
        $this->priceId = (int) $this->product->prices()->where('sell_type', 'retail')->where('quantity_gram', 1000)->value('id');
    }

    private function form(array $extra = []): array
    {
        return $extra + ['name' => 'করিম', 'phone' => '+880 1712-345678', 'full_address' => 'বাড়ি ১২, মির্জাপুর, টাঙ্গাইল',
            'delivery_zone_id' => $this->zone->id, 'order_note' => 'বিকেলে দিন'];
    }

    private function start(): void
    {
        $this->post(route('checkout.start'), ['items' => [$this->priceId]])->assertRedirect(route('checkout.review'));
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_admin' => true]);
    }

    public function test_guest_orders_with_only_name_phone_address_and_zone(): void
    {
        $this->start();
        $this->get(route('checkout.review'))->assertOk()->assertSee('name="order_note"', false)
            ->assertDontSee('id="ca-division"', false)->assertDontSee('id="ca-location"', false)
            ->assertDontSee('কিভাবে অর্ডার করবেন');
        $this->post(route('checkout.address.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect(route('checkout.payment'));

        $html = $this->get(route('checkout.payment'))->assertOk()->assertSee('ক্যাশ অন ডেলিভারি')->assertSee('বিকেলে দিন')->getContent();
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8">'.$html);
        $payload = ['items' => [['price_id' => $this->priceId, 'qty' => 1]]];
        foreach ((new \DOMXPath($doc))->query('//form//input[@type="hidden"]|//form//textarea') as $el) {
            if ($el->getAttribute('name') && ! str_contains($el->getAttribute('name'), '[')) {
                $payload[$el->getAttribute('name')] = $el->tagName === 'textarea' ? $el->textContent : $el->getAttribute('value');
            }
        }
        $this->postJson(route('order.store'), ['payment_method' => 'cash_on_delivery'] + $payload)->assertSuccessful();

        $order = Order::firstOrFail();
        $this->assertGuest();
        $this->assertSame('01712345678', $order->mobile_number);
        $this->assertSame('বিকেলে দিন', $order->order_note);
        $this->assertEquals(80, $order->delivery_charge);
        $this->get(route('order.success', $order->order_number))->assertOk()->assertSee('মির্জাপুর')->assertSee('অর্ডার ট্র্যাক করুন');
    }

    public function test_guest_order_sends_one_server_purchase_with_the_browser_event_id(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['events_received' => 1])]);
        config(['services.meta.capi_access_token' => 'ENV-TOKEN']);
        \App\Models\MarketingSetting::current()->fill(['pixel_enabled' => true, 'pixel_ids' => ['123456789012345'], 'capi_enabled' => true])->save();
        $this->start();
        $this->post(route('checkout.address.store'), $this->form());
        $this->postJson(route('order.store'), ['full_name' => 'করিম', 'mobile_number' => '01712345678', 'full_address' => 'মির্জাপুর',
            'delivery_zone_id' => $this->zone->id, 'payment_method' => 'cash_on_delivery', 'items' => [['price_id' => $this->priceId]]])->assertSuccessful();
        $order = Order::firstOrFail();
        $html = $this->get(route('order.success', $order->order_number))->getContent();
        preg_match('/MoslaPixelConfig = (.*?);<\/script>/s', $html, $m);
        $browser = collect(json_decode($m[1], true)['queue'])->where('name', 'Purchase')->values();
        $server = collect(\Illuminate\Support\Facades\Http::recorded())->flatMap(function ($pair) {
            $data = $pair[0]['data'] ?? [];

            return is_string($data) ? json_decode($data, true) : $data;
        })->where('event_name', 'Purchase')->unique('event_id')->values(); // tests replay after-response jobs
        $this->assertCount(1, $browser);
        $this->assertCount(1, $server);
        $this->assertSame($order->order_number, $browser[0]['eventID']);
        $this->assertSame($order->order_number, $server[0]['event_id']);
        $this->assertEquals(580, $server[0]['custom_data']['value']);
        $this->assertSame('BDT', $server[0]['custom_data']['currency']);
        $this->assertSame(1, $server[0]['custom_data']['num_items']);
        $this->assertSame('product', $server[0]['custom_data']['content_type']);
        $this->assertSame([hash('sha256', '8801712345678')], $server[0]['user_data']['ph']);
        $this->assertSame([hash('sha256', 'করিম')], $server[0]['user_data']['fn']);

        // Refresh: no second Purchase.
        preg_match('/MoslaPixelConfig = (.*?);<\/script>/s', $this->get(route('order.success', $order->order_number))->getContent(), $m);
        $this->assertNotContains('Purchase', array_column(json_decode($m[1], true)['queue'], 'name'));

        // The same guest is matched on later pages, hashed only.
        $home = $this->get('/')->getContent();
        $this->assertStringContainsString(hash('sha256', '8801712345678'), $home);
        $this->assertStringNotContainsString('01712345678', $home);
    }

    public function test_guest_is_unknown_before_the_form_and_admin_is_told_events_are_off(): void
    {
        \App\Models\MarketingSetting::current()->fill(['pixel_enabled' => true, 'pixel_ids' => ['123456789012345'], 'track_admin_users' => false])->save();
        $this->start();
        $this->get(route('checkout.review'))->assertSee('"name":"InitiateCheckout"', false)->assertDontSee('"ph":', false)->assertDontSee('ইভেন্ট Meta-তে যাচ্ছে না');
        $this->post(route('checkout.address.store'), $this->form());
        $this->get(route('checkout.payment'))->assertSee('"ph":', false);
        $this->actingAs($this->admin())->get(route('checkout.review'))->assertDontSee('MoslaPixelConfig', false)->assertSee('ইভেন্ট Meta-তে যাচ্ছে না');
    }

    public function test_minimum_order_is_told_before_the_form_not_after_it(): void
    {
        \App\Models\PriceSetting::current()->fill(['minimum_order_amount' => 700, 'default_packaging_cost' => 0])->save();
        $this->start(); // 500 + 80 delivery
        $this->get(route('checkout.review'))->assertOk()->assertSee('৳700')->assertSee('id="rv-shortfall">120<', false);
        $this->post(route('checkout.address.store'), $this->form());
        $this->get(route('checkout.payment'))->assertRedirect(route('checkout.review'));
        $this->get(route('products.show', 'jira'))->assertSee('ন্যূনতম অর্ডার');
        \App\Models\PriceSetting::current()->fill(['minimum_order_amount' => 580])->save();
        $this->get(route('checkout.payment'))->assertOk();
    }

    public function test_bad_mobile_numbers_are_refused(): void
    {
        $this->start();
        foreach (['0171234567', '01212345678', '02123456789', 'abc', '017123456789'] as $phone) {
            $this->postJson(route('checkout.address.store'), $this->form(['phone' => $phone]))->assertJsonValidationErrors('phone');
            $this->postJson(route('order.store'), ['full_name' => 'x', 'mobile_number' => $phone, 'full_address' => 'y',
                'delivery_zone_id' => $this->zone->id, 'payment_method' => 'cash_on_delivery', 'items' => [['price_id' => $this->priceId]]])
                ->assertJsonValidationErrors('mobile_number');
        }
        $this->assertSame(0, Order::count());
    }

    public function test_logged_in_customer_still_orders_and_keeps_known_region(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer', 'phone' => '01712345678']));
        $this->start();
        $this->post(route('checkout.address.store'), $this->form())->assertRedirect(route('checkout.payment'));
        $this->postJson(route('order.store'), ['full_name' => 'করিম', 'mobile_number' => '01712345678', 'full_address' => 'মির্জাপুর',
            'delivery_zone_id' => $this->zone->id, 'payment_method' => 'cash_on_delivery', 'items' => [['price_id' => $this->priceId]]])->assertSuccessful();
        $this->get(route('customer.orders.index'))->assertOk()->assertSee(Order::firstOrFail()->order_number);
    }

    public function test_tracking_by_phone_shows_status_without_personal_details(): void
    {
        $order = Order::forceCreate(['order_number' => 'MG-20261227-AB12', 'customer_name' => 'গোপন নাম', 'mobile_number' => '01712345678',
            'full_address' => 'গোপন ঠিকানা', 'district' => 'ঢাকা', 'area' => '—', 'subtotal' => 500, 'delivery_charge' => 80, 'grand_total' => 580,
            'payment_method' => 'cash_on_delivery', 'order_status' => 'shipped']);
        $this->post(route('track-order'), ['phone' => '+8801712345678'])->assertOk()->assertSee('কুরিয়ারে')
            ->assertDontSee($order->order_number)->assertDontSee('গোপন নাম')->assertDontSee('গোপন ঠিকানা');
        $this->post(route('track-order'), ['phone' => '01712345678', 'order_number' => 'mg-20261227-ab12'])->assertOk()->assertSee($order->order_number);
        $this->post(route('track-order'), ['phone' => '01812345678', 'order_number' => $order->order_number])->assertOk()->assertSee('অর্ডার পাওয়া যায়নি');

        WebsiteSetting::updateOrCreate(['key' => 'track_by_phone_enabled'], ['value' => '0']);
        $this->post(route('track-order'), ['phone' => '01712345678'])->assertSessionHasErrors('order_number');
    }

    public function test_free_delivery_is_off_by_default_and_follows_the_admin_page(): void
    {
        $this->assertFalse((bool) DeliverySetting::current()->enable_free_delivery);
        $this->actingAs($this->admin());
        $zoneRow = ['delivery_charge' => 90, 'delivery_days' => '২–৩', 'free_delivery_enabled' => 1, 'free_delivery_minimum_amount' => ''];
        // Switched on without an amount: refused.
        $this->post(route('admin.delivery-settings.update'), ['enable_free_delivery' => 1, 'zones' => [$this->zone->id => $zoneRow]])->assertSessionHasErrors('free_delivery_minimum_amount');
        $this->post(route('admin.delivery-settings.update'), ['enable_free_delivery' => 1, 'free_delivery_minimum_amount' => 999, 'product_delivery_info' => 1,
            'zones' => [$this->zone->id => $zoneRow]])->assertSessionHasNoErrors();
        $zone = $this->zone->fresh();
        $this->assertSame(90.0, $zone->chargeFor(null, 998));
        $this->assertSame(0.0, $zone->chargeFor(null, 999));
        $this->get(route('legal.delivery'))->assertOk()->assertSee('৳90')->assertSee('২–৩ দিন')->assertSee('৳999');
        $this->get(route('products.show', 'jira'))->assertOk()->assertSee('pd-delivery', false)->assertSee('৳90')->assertSee('৳999+ অর্ডারে ফ্রি ডেলিভারি');
        // One zone opted out.
        $zone->update(['free_delivery_enabled' => false]);
        $this->assertSame(90.0, $zone->fresh()->chargeFor(null, 5000));
        $this->get(route('admin.delivery-settings.index'))->assertOk()->assertSee('ঢাকা সিটি');
    }

    public function test_store_settings_page_controls_forms_and_business_details(): void
    {
        $this->get(route('legal.about'))->assertOk()->assertDontSee('পূরণ করুন');
        $this->actingAs($this->admin());
        $this->get(route('legal.about'))->assertOk()->assertSee('পূরণ করুন');
        $this->get(route('legal.refund'))->assertOk()->assertSee('ফেরত পাঠানোর কুরিয়ার খরচ');
        $this->get(route('admin.store-settings.index'))->assertOk();
        $this->post(route('admin.store-settings.update'), ['checkout_ask_region' => 1, 'track_by_phone_enabled' => 1, 'business_address' => 'বড় বাজার, টাঙ্গাইল',
            'business_email' => 'help@example.com', 'business_hours' => 'সকাল ১০টা – রাত ৮টা', 'trade_license_number' => 'TL-1',
            'return_shipping_rule' => 'নষ্ট পণ্য হলে খরচ আমাদের', 'search_placeholder' => 'কিছু খুঁজুন'])->assertSessionHasNoErrors();
        $this->assertTrue(StoreSettings::askRegion());
        $this->assertFalse(StoreSettings::on('checkout_note_enabled'));
        auth()->logout();
        $this->get(route('legal.about'))->assertSee('বড় বাজার, টাঙ্গাইল')->assertSee('TL-1')->assertDontSee('পূরণ করুন');
        $this->get('/')->assertOk()->assertSee('বড় বাজার, টাঙ্গাইল')->assertSee('কিছু খুঁজুন');
        $this->get(route('legal.refund'))->assertSee('নষ্ট পণ্য হলে খরচ আমাদের');
        $this->start();
        $this->get(route('checkout.review'))->assertSee('ca-division', false)->assertDontSee('name="order_note"', false);
        $this->postJson(route('checkout.address.store'), $this->form())->assertJsonValidationErrors('bd_division_id');
    }

    public function test_settings_pages_need_an_admin(): void
    {
        $this->post(route('admin.store-settings.update'), [])->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'customer']))->post(route('admin.store-settings.update'), ['business_address' => 'x']);
        $this->assertSame('', StoreSettings::text('business_address'));
    }

    public function test_discount_switch_and_payment_names(): void
    {
        $settings = PaymentSetting::current();
        $settings->update(['cod_enabled' => true, 'instant_payment_enabled' => true, 'instant_discount_type' => 'fixed', 'instant_discount_value' => 20,
            'bkash_enabled' => true, 'bkash_number' => '01700000000', 'nagad_enabled' => true, 'nagad_number' => '01700000000', 'rocket_enabled' => false]);
        $this->assertSame(20.0, (float) $settings->instantDiscountFor(500));
        $this->start();
        $this->post(route('checkout.address.store'), $this->form());
        $html = $this->get(route('checkout.payment'))->assertOk()->assertSee('বিকাশ (bKash) / নগদ (Nagad)')->getContent();
        $this->assertLessThan(strpos($html, 'বিকাশ (bKash) / নগদ (Nagad)'), strpos($html, 'ক্যাশ অন ডেলিভারি'));
        $settings->update(['instant_discount_enabled' => false]);
        $this->assertSame(0.0, (float) $settings->instantDiscountFor(500));
    }

    public function test_percentage_discount_is_whole_taka_and_can_be_capped(): void
    {
        $settings = PaymentSetting::current();
        $settings->update(['instant_payment_enabled' => true, 'instant_discount_type' => 'percentage', 'instant_discount_value' => 5,
            'bkash_enabled' => true, 'bkash_number' => '01700000000']);
        $this->assertSame([25.0, 50.0, 240.0, 51.0], array_map(fn ($t) => $settings->instantDiscountFor($t), [500, 1000, 4800, 1010]));
        $settings->update(['instant_discount_max' => 20]);
        $this->assertSame([10.0, 20.0, 20.0], array_map(fn ($t) => $settings->instantDiscountFor($t), [200, 500, 4800]));

        // Page and saved order agree: 500 + 80 delivery − 20.
        $this->start();
        $this->post(route('checkout.address.store'), $this->form());
        $this->get(route('checkout.payment'))->assertSee('20 টাকা ছাড়')->assertSee('৳560');
        $this->postJson(route('order.store'), ['full_name' => 'করিম', 'mobile_number' => '01712345678', 'full_address' => 'মির্জাপুর',
            'delivery_zone_id' => $this->zone->id, 'payment_mode' => 'instant', 'payment_method' => 'bkash', 'sender_number' => '01712345678',
            'transaction_id' => 'TRX12345', 'paid_amount' => 560, 'items' => [['price_id' => $this->priceId]]])->assertSuccessful();
        $order = Order::firstOrFail();
        $this->assertEquals([20, 560], [$order->payment_discount, $order->grand_total]);

        // A fixed amount ignores the cap; more than 100% is refused.
        $settings->update(['instant_discount_type' => 'fixed', 'instant_discount_value' => 30]);
        $this->assertSame(30.0, $settings->instantDiscountFor(4800));
        $this->actingAs($this->admin())->post(route('admin.payment-settings.update'),
            ['instant_discount_type' => 'percentage', 'instant_discount_value' => 150])->assertSessionHasErrors('instant_discount_value');
    }

    public function test_messenger_link_is_fixed_and_validated(): void
    {
        $this->assertSame('https://m.me/MoslaMartBD', MessengerLink::normalize('https://www.facebook.com/MoslaMartBD'));
        $this->assertNull(MessengerLink::normalize('https://evil.example/x'));
        WebsiteSetting::updateOrCreate(['key' => 'messenger_url'], ['value' => 'https://m.me/MoslaMartBD']);
        $this->get('/')->assertSee('https://m.me/MoslaMartBD', false)->assertDontSee('facebook.com/m.me', false);
    }

    public function test_product_page_renders_markdown_safely_and_hides_the_unit_row(): void
    {
        $this->get(route('products.show', 'jira'))->assertOk()->assertSee('<h3>উপকারিতা</h3>', false)->assertSee('<strong>খাঁটি</strong>', false)
            ->assertDontSee('<script>alert(1)', false)->assertDontSee('একক</dt>', false);
        $this->assertSame("উপকারিতা\nখাঁটি জিরা", ProductText::plain("## উপকারিতা\n**খাঁটি** জিরা"));
    }

    public function test_old_brand_is_removed_from_every_product_field(): void
    {
        Storage::fake('local');
        $this->product->forceFill(['description' => "**Nafi Halal Food / MoslaMart**-এর পণ্য\nপাইকারি সরবরাহ: **Nafi Halal Food**", 'meta_keywords' => 'MoslaMart jeera, Nafi Halal Food',
            'main_image_alt' => 'Jeera from MoslaMart and Nafi Halal Food', 'gallery_alts' => ['a.webp' => 'MoslaMart - quality dry fruits by Nafi Halal Food']])->save();
        (require database_path('migrations/2026_12_27_000002_remove_old_brand_name_from_products.php'))->up();
        $p = $this->product->fresh();
        $this->assertStringNotContainsString('Nafi', json_encode($p->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->assertSame("**MoslaMart**-এর পণ্য\nপাইকারি সরবরাহ: **MoslaMart**", $p->description);
        $this->assertSame('Jeera from MoslaMart', $p->main_image_alt);
        $this->assertSame(['a.webp' => 'MoslaMart - quality dry fruits'], $p->gallery_alts);
        Storage::disk('local')->assertExists('backups/product-texts-before-brand-cleanup.json');
    }

    public function test_environment_token_wins_over_the_saved_one(): void
    {
        $settings = \App\Models\MarketingSetting::current();
        $this->assertNull(MetaCapi::token($settings));
        config(['services.meta.capi_access_token' => 'ENV-TOKEN']);
        $this->assertSame('ENV-TOKEN', MetaCapi::token($settings));
        $this->actingAs($this->admin())->get(route('admin.marketing-settings.index'))->assertOk()->assertSee('META_CAPI_ACCESS_TOKEN')->assertDontSee('ENV-TOKEN');
    }

    public function test_thumbnails_are_made_after_the_page_and_used_next_time(): void
    {
        Storage::fake('public');
        $img = imagecreatetruecolor(1600, 1200);
        for ($i = 0; $i < 400; $i++) {
            imagefilledellipse($img, random_int(0, 1600), random_int(0, 1200), 90, 90, imagecolorallocate($img, random_int(0, 255), random_int(0, 255), 90));
        }
        ob_start(); imagewebp($img, null, 90);
        Storage::disk('public')->put('products/images/a.webp', $bytes = ob_get_clean());
        $this->assertStringEndsWith('storage/products/images/a.webp', Thumb::url('storage/products/images/a.webp', 480));
        Thumb::flush();
        $this->assertStringEndsWith('storage/thumbs/480/products/images/a.webp', Thumb::url('storage/products/images/a.webp', 480));
        $thumb = Storage::disk('public')->get('thumbs/480/products/images/a.webp');
        $this->assertSame(480, getimagesizefromstring($thumb)[0]);
        $this->assertLessThan(strlen($bytes), strlen($thumb));
        $this->assertSame('https://x.test/a.jpg', Thumb::url('https://x.test/a.jpg', 480));
        $this->assertStringNotContainsString('thumbs', (string) Thumb::url('../.env', 480));
    }
}
