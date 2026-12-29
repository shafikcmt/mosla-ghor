<?php

namespace Tests\Feature;

use App\Models\{BdDistrict, BdDivision, Courier, Customer, DeliveryZone, Order, Product, User, Vendor, VendorStockMovement, WholesaleEnquiry, WholesaleQuote};
use App\Services\CourierService;
use App\Services\StockService;
use Tests\TestCase;

/** Stock moves by the real weight and comes back exactly once; discounts and advances survive. */
class OrderStockAndTotalsTest extends TestCase
{
    private Product $product;
    private User $admin;
    private array $address;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        $division = BdDivision::create(['source_id' => '1', 'name' => 'D', 'bn_name' => 'D', 'is_active' => true]);
        $district = BdDistrict::create(['source_id' => '1', 'division_id' => $division->id, 'name' => 'D', 'bn_name' => 'D', 'is_active' => true]);
        $zone = DeliveryZone::create(['zone_name' => 'Dhaka', 'zone_type' => 'inside_dhaka', 'delivery_charge' => 60, 'is_active' => true]);
        $location = $zone->locations()->create(['location_name' => 'City', 'is_active' => true]);
        $this->address = ['full_name' => 'Customer', 'mobile_number' => '01712345678', 'full_address' => 'House 12',
            'bd_division_id' => $division->id, 'bd_district_id' => $district->id, 'delivery_zone_id' => $zone->id,
            'delivery_location_id' => $location->id, 'payment_method' => 'cash_on_delivery'];

        $this->product = Product::create(['name_bn' => 'জিরা', 'slug' => 'cumin', 'stock' => 10, 'retail_price_1kg' => 5000,
            'is_active' => true, 'show_in_retail' => true, 'unit' => 'kg']);
        $this->product->syncPrices();
        $this->admin = User::factory()->create(['role' => 'admin', 'is_admin' => true]);
    }

    private function pack(int $grams): int
    {
        return (int) $this->product->prices()->where('sell_type', 'retail')->where('quantity_gram', $grams)->value('id');
    }

    private function webOrder(int $grams = 100, int $qty = 1): Order
    {
        $this->postJson(route('order.store'), $this->address + ['items' => [['price_id' => $this->pack($grams), 'qty' => $qty]]])->assertSuccessful();

        return Order::latest('id')->first();
    }

    private function phoneOrder(array $item, array $extra = []): Order
    {
        $this->actingAs($this->admin)->post(route('admin.orders.manual.store'), $this->phonePayload($item, $extra))->assertSessionHasNoErrors();

        return Order::latest('id')->first();
    }

    private function phonePayload(array $item, array $extra = []): array
    {
        return $extra + ['customer_name' => 'Rahim', 'customer_phone' => '01712345679', 'channel' => 'phone', 'order_type' => 'retail',
            'payment_method' => 'cash_on_delivery', 'items' => [$item + ['product_id' => $this->product->id, 'unit_price' => 1000]]];
    }

    private function setStatus(Order $order, string $status, string $payment = 'pending')
    {
        return $this->actingAs($this->admin)->post(route('admin.orders.updateStatus', $order), ['payment_status' => $payment, 'order_status' => $status]);
    }

    private function assertStock(float $expected, string $column = 'stock'): void
    {
        $this->assertEqualsWithDelta($expected, (float) $this->product->fresh()->{$column}, 0.0001);
    }

    public function test_web_order_takes_exact_grams_and_cancel_reopen_are_balanced(): void
    {
        $order = $this->webOrder(100, 3);
        $this->assertStock(9.7);
        $this->assertSame(1, VendorStockMovement::where('reference_id', $order->id)->count());

        $this->setStatus($order, 'cancelled');
        $this->setStatus($order, 'cancelled');
        $this->assertStock(10);

        $this->setStatus($order, 'confirmed');
        $this->assertStock(9.7);
        $this->assertTrue($order->fresh()->holdsStock());

        $this->setStatus($order, 'cancelled');
        $this->assertStock(10);
    }

    public function test_reopening_is_refused_when_stock_is_gone(): void
    {
        $order = $this->webOrder(1000);
        $this->setStatus($order, 'cancelled');
        $this->product->update(['stock' => 0.5]);
        $this->setStatus($order, 'confirmed')->assertSessionHas('error');
        $this->assertSame('cancelled', $order->fresh()->order_status);
        $this->assertStock(0.5);
    }

    public function test_web_order_can_use_the_last_grams_but_not_more(): void
    {
        $this->product->update(['stock' => 0.3]);
        $this->webOrder(100, 3);
        $this->assertStock(0);
        $this->postJson(route('order.store'), $this->address + ['items' => [['price_id' => $this->pack(25)]]])->assertStatus(422);
        $this->assertSame(1, Order::count());
    }

    public function test_order_placed_before_grams_gives_back_the_whole_kg_it_took(): void
    {
        $order = $this->webOrder(100);
        VendorStockMovement::query()->delete();   // old website orders wrote no ledger row
        $this->product->update(['stock' => 9]);   // and took ceil(0.1) = 1 kg
        $this->setStatus($order, 'cancelled');
        $this->assertStock(10);
    }

    public function test_phone_order_small_packs_move_stock_and_edit_and_cancel_are_balanced(): void
    {
        $order = $this->phoneOrder(['price_id' => $this->pack(100), 'quantity' => 4]);
        $this->assertStock(9.6);

        $this->put(route('admin.orders.manual.update', $order), $this->phonePayload(['price_id' => $this->pack(100), 'quantity' => 2]))->assertSessionHasNoErrors();
        $this->assertStock(9.8);

        $this->setStatus($order, 'cancelled');
        $this->assertStock(10);

        // Editing a cancelled voucher must not take stock again.
        $this->put(route('admin.orders.manual.update', $order), $this->phonePayload(['quantity' => 3]))->assertSessionHasNoErrors();
        $this->assertStock(10);
    }

    public function test_old_phone_order_that_moved_nothing_gives_nothing_back(): void
    {
        $order = $this->phoneOrder(['price_id' => $this->pack(100), 'quantity' => 1]);
        VendorStockMovement::query()->update(['new_stock' => 10]);   // integer stock rounded 9.9 back to 10
        Product::query()->update(['stock' => 10]);
        $this->setStatus($order, 'cancelled');
        $this->assertStock(10);
    }

    public function test_customer_cancel_returns_stock(): void
    {
        $order = $this->webOrder(250);
        $this->assertStock(9.75);
        $this->actingAs(User::where('phone', '01712345678')->sole())
            ->post(route('customer.orders.cancel', $order->id), ['reason' => 'ভুল অর্ডার']);
        $this->assertSame('cancelled', $order->fresh()->order_status);
        $this->assertStock(10);
        $this->setStatus($order, 'cancelled');
        $this->assertStock(10);
    }

    public function test_trash_returns_stock_and_restore_takes_it_again(): void
    {
        $order = $this->webOrder(500);
        $this->actingAs($this->admin)->delete(route('admin.orders.destroy', $order));
        $this->assertStock(10);
        $this->post(route('admin.orders.restore', $order->id));
        $this->assertFalse($order->fresh()->trashed());
        $this->assertStock(9.5);

        $this->delete(route('admin.orders.bulkDestroy'), ['ids' => [$order->id]]);
        $this->assertStock(10);
        $this->product->update(['stock' => 0]);
        $this->post(route('admin.orders.restore', $order->id))->assertSessionHas('error');
        $this->assertTrue($order->fresh()->trashed());
    }

    public function test_changing_several_orders_at_once_moves_stock_like_the_single_button(): void
    {
        $orders = [$this->webOrder(500), $this->webOrder(500)];
        $ids = [$orders[0]->id, $orders[1]->id];
        $bulk = fn (string $action) => $this->actingAs($this->admin)->post(route('admin.bulk', 'orders'), ['ids' => $ids, 'action' => $action]);
        $this->assertStock(9);

        $bulk('status:cancelled')->assertSessionHas('success');
        $this->assertStock(10);
        $bulk('status:cancelled'); // a second time gives nothing back again
        $this->assertStock(10);

        // Stock is left for only one of them: that one re-opens, the other stays cancelled and is named.
        $this->product->update(['stock' => 0.7]);
        $bulk('status:confirmed')->assertSessionHas('success')->assertSessionHas('error', fn ($m) => str_contains($m, $orders[1]->order_number));
        $this->assertSame('confirmed', $orders[0]->fresh()->order_status);
        $this->assertSame('cancelled', $orders[1]->fresh()->order_status);
        $this->assertStock(0.2);
    }

    public function test_trashing_a_delivered_order_keeps_its_stock_sold(): void
    {
        $order = $this->webOrder(500);
        $this->setStatus($order, 'delivered');
        $this->delete(route('admin.orders.destroy', $order));
        $this->assertStock(9.5);
        $this->post(route('admin.orders.restore', $order->id));
        $this->assertStock(9.5);
    }

    public function test_returned_parcel_gives_stock_back_once(): void
    {
        $order = $this->webOrder(500);
        $this->actingAs($this->admin)->post(route('admin.orders.markReturned', $order));
        $this->assertStock(10);
        $this->setStatus($order, 'cancelled');
        $this->setStatus($order, 'confirmed');
        $this->assertStock(10);
    }

    public function test_unit_managed_product_sells_from_its_own_stock(): void
    {
        $this->product->update(['stock' => 0, 'stock_qty' => 5]);
        $order = $this->webOrder(250);
        $this->assertStock(4.75, 'stock_qty');
        $this->assertStock(0);
        $this->setStatus($order, 'cancelled');
        $this->assertStock(5, 'stock_qty');

        $this->product->update(['unit' => 'carton', 'unit_conversions' => [['unit' => 'carton', 'qty' => 10, 'base' => 'kg']]]);
        $this->webOrder(1000);
        $this->assertStock(4.9, 'stock_qty');
    }

    public function test_courier_save_and_recalculate_keep_discounts(): void
    {
        $order = $this->webOrder(1000);
        $order->update(['payment_discount' => 100, 'grand_total' => $order->grand_total - 100]);
        $before = (float) $order->fresh()->grand_total;
        $this->actingAs($this->admin)->post(route('admin.orders.updateCourier', $order), ['delivery_charge' => 60])->assertSessionHasNoErrors();
        $this->assertEquals($before, (float) $order->fresh()->grand_total);

        $courier = Courier::create(['name' => 'C', 'slug' => 'c', 'status' => 'active']);
        \App\Models\DeliveryRate::create(['courier_id' => $courier->id, 'zone_type' => 'inside_dhaka', 'min_weight_gram' => 0, 'max_weight_gram' => 5000,
            'courier_cost' => 50, 'customer_delivery_charge' => 80, 'cod_percentage' => 0, 'status' => 'active', 'is_active' => true]);
        $this->post(route('admin.orders.recalculateCourier', $order))->assertSessionHas('success');
        $this->assertEquals($before + 20, (float) $order->fresh()->grand_total);
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('− ৳ 100.00');
        $this->get(route('admin.orders.invoice', $order))->assertOk()->assertSee('− ৳ 100');
    }

    public function test_courier_collects_only_what_is_due(): void
    {
        $order = $this->phoneOrder(['quantity' => 5], ['paid_amount' => 1000, 'discount' => 200]);
        $this->assertEquals(3800, $order->codAmount());

        $this->post(route('admin.orders.updateCourier', $order), ['delivery_charge' => 100])->assertSessionHasNoErrors();
        $order = $order->fresh();
        $this->assertEquals([4900, 3900, 3900], [(float) $order->grand_total, (float) $order->due_amount, $order->codAmount()]);

        $payload = (new \ReflectionMethod(CourierService::class, 'payloadForOrder'))->invoke(app(CourierService::class), $order);
        $this->assertEquals(3900, $payload['cod_amount']);
        $this->assertEquals($this->webOrder(1000)->grand_total, Order::latest('id')->first()->codAmount());
    }

    public function test_paid_phone_order_is_listed_protected_and_keeps_its_status(): void
    {
        $order = $this->phoneOrder(['quantity' => 1], ['paid_amount' => 1000]);
        $this->assertSame('paid', $order->payment_status);
        $this->assertTrue($order->isDeleteProtected());
        $this->get('/faq'); // drop the flash message that contains the order number
        $this->get(route('admin.orders.index', ['status' => 'paid']))->assertSee($order->order_number);
        $this->get(route('admin.orders.show', $order))->assertSee('value="paid" selected', false);
        $this->setStatus($order, 'shipped', 'paid')->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->setStatus($this->webOrder(100), 'shipped', 'paid')->assertSessionHasErrors('payment_status');
    }

    private function confirmQuote(float $qty, string $unit): Order
    {
        $user = User::factory()->create(['role' => 'customer', 'phone' => '01812345678']);
        $customer = Customer::create(['name' => 'Buyer', 'mobile_number' => '01812345678', 'user_id' => $user->id]);
        $enquiry = WholesaleEnquiry::create(['customer_id' => $customer->id, 'product_id' => $this->product->id, 'product_name' => 'জিরা',
            'customer_name' => 'Buyer', 'customer_phone' => '01812345678', 'quantity_kg' => $qty, 'quantity_unit' => $unit,
            'delivery_location' => 'Dhaka', 'business_type' => 'retailer', 'status' => 'quoted']);
        $owner = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::create(['user_id' => $owner->id, 'shop_name' => 'Shop', 'slug' => 'shop', 'owner_name' => 'Owner', 'email' => 'shop@example.com', 'is_active' => true, 'phone' => '01912345678', 'status' => 'approved']);
        $quote = WholesaleQuote::create(['vendor_id' => $vendor->id, 'enquiry_id' => $enquiry->id, 'customer_id' => $customer->id, 'unit_price' => 100, 'quantity' => $qty,
            'quantity_unit' => $unit, 'subtotal' => 100 * $qty, 'delivery_charge' => 0, 'status' => 'sent_to_customer']);
        $this->actingAs($user)->post(route('customer.wholesale.quote.confirm', $quote))->assertSessionHasNoErrors();

        return Order::latest('id')->first();
    }

    private function sendToCourier(Order $order)
    {
        $order->update(['selected_courier_id' => Courier::create(['name' => 'M', 'slug' => 'manual-x', 'status' => 'active'])->id]);

        return $this->actingAs($this->admin)->post(route('admin.orders.sendToCourier', $order));
    }

    public function test_quote_order_reserves_stock_and_can_be_sent(): void
    {
        $order = $this->confirmQuote(5000, 'gram');
        $this->assertStock(5);
        $this->sendToCourier($order)->assertSessionHas('success');
        $this->assertSame('shipped', $order->fresh()->order_status);
        $this->assertStock(5);
    }

    public function test_short_quote_order_is_accepted_and_asks_admin_for_stock_at_courier(): void
    {
        $order = $this->confirmQuote(50, 'kg');
        $this->assertNull($order->stock_deducted_at);
        $this->assertStock(10);
        $this->sendToCourier($order)->assertSessionHas('error');
        $this->assertSame('pending', $order->fresh()->order_status);

        $this->product->update(['stock' => 60]);
        $this->post(route('admin.orders.sendToCourier', $order))->assertSessionHas('success');
        $this->assertStock(10);
    }

    public function test_quote_in_a_unit_without_known_weight_is_not_blocked_but_noted(): void
    {
        $order = $this->confirmQuote(2, 'bag');
        $this->assertStock(10);
        $this->assertStringContainsString('একক মেলানো যায়নি', VendorStockMovement::where('reference_id', $order->id)->sole()->note);
        $this->sendToCourier($order)->assertSessionHas('success');
    }

    public function test_admin_can_enter_stock_in_grams(): void
    {
        $this->actingAs($this->admin)->patchJson(route('admin.products.quick-update', $this->product), ['stock' => 2.25])
            ->assertOk()->assertJsonPath('product.stock', 2.25);
        $this->assertStock(2.25);
        $this->patchJson(route('admin.products.quick-update', $this->product), ['stock' => 1.23456])->assertStatus(422);
    }
}
