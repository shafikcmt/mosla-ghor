<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Faq;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WholesaleEnquiry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ticking several rows on an admin list and acting on them together. */
class AdminBulkActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_admin' => true]));
    }

    private function product(string $slug, array $more = []): Product
    {
        return Product::create($more + ['name_bn' => $slug, 'slug' => $slug, 'stock' => 10, 'retail_price_1kg' => 500,
            'is_active' => true, 'show_in_retail' => true, 'show_in_wholesale' => false]);
    }

    private function order(string $number, array $more = []): Order
    {
        $order = Order::create(['order_number' => $number, 'customer_name' => 'করিম', 'mobile_number' => '01700000000', 'full_address' => 'ঢাকা', 'district' => 'ঢাকা', 'area' => 'ধানমন্ডি',
            'order_type' => 'retail', 'payment_method' => 'cash_on_delivery', 'subtotal' => 100, 'delivery_charge' => 0, 'grand_total' => 100, 'order_status' => 'pending', 'payment_status' => 'pending']);
        $order->forceFill($more)->saveQuietly();

        return $order;
    }

    private function enquiry(Product $product): WholesaleEnquiry
    {
        $customer = Customer::firstOrCreate(['mobile_number' => '01711111111'], ['name' => 'Test', 'is_active' => true]);

        return WholesaleEnquiry::create(['customer_id' => $customer->id, 'business_type' => 'shop', 'customer_name' => 'Rahim', 'customer_phone' => '01700000000',
            'product_id' => $product->id, 'product_name' => $product->name_bn, 'quantity_kg' => 10, 'delivery_location' => '', 'status' => 'pending', 'admin_note' => 'নোট']);
    }

    private function bulk(string $list, string $action, array $ids, array $more = [])
    {
        return $this->post(route('admin.bulk', $list), ['action' => $action, 'ids' => $ids] + $more);
    }

    public function test_products_are_switched_off_and_one_that_cannot_change_is_named(): void
    {
        $a = $this->product('cumin');
        $b = $this->product('clove', ['show_in_wholesale' => true]);

        $this->bulk('products', 'off', [$a->id, $b->id])->assertSessionHas('success')->assertSessionMissing('error');
        $this->assertFalse($a->fresh()->is_active);
        $this->assertFalse($b->fresh()->is_active);

        // A product must stay in at least one channel, the same rule as quick edit.
        $this->bulk('products', 'retail:off', [$a->id, $b->id])->assertSessionHas('error', fn ($m) => str_contains($m, 'cumin'));
        $this->assertTrue($a->fresh()->show_in_retail);
        $this->assertFalse($b->fresh()->show_in_retail);
    }

    public function test_deleting_products_keeps_the_ones_customers_enquired_about(): void
    {
        $plain = $this->product('plain');
        $asked = $this->product('asked');
        $enquiry = $this->enquiry($asked);

        $this->bulk('products', 'delete', [$plain->id, $asked->id])->assertSessionHas('success')->assertSessionHas('error', fn ($m) => str_contains($m, 'asked'));

        $this->assertNull($plain->fresh());
        $this->assertNotNull($asked->fresh());
        $this->assertNotNull($enquiry->fresh());

        // The delete button on the row follows the same rule.
        $this->delete(route('admin.products.destroy', $asked))->assertSessionHas('error');
        $this->assertNotNull($enquiry->fresh());
        $enquiry->delete();
        $this->delete(route('admin.products.destroy', $asked))->assertSessionHas('success');
        $this->assertNull($asked->fresh());
    }

    public function test_a_vendor_cannot_delete_a_product_with_enquiries_either(): void
    {
        $user = User::factory()->create(['role' => 'vendor', 'is_admin' => false]);
        $vendor = \App\Models\Vendor::create(['user_id' => $user->id, 'shop_name' => 'QA', 'slug' => 'qa', 'email' => 'qa@example.com', 'owner_name' => 'QA', 'phone' => '01700000002', 'status' => 'approved']);
        $product = $this->product('asked', ['vendor_id' => $vendor->id, 'approval_status' => 'approved']);
        $enquiry = $this->enquiry($product);

        $this->actingAs($user)->delete(route('vendor.products.destroy', $product))->assertSessionHas('error');
        $this->assertNotNull($product->fresh());
        $this->assertNotNull($enquiry->fresh());
    }

    public function test_orders_go_to_trash_with_the_reason_and_come_back(): void
    {
        $ids = [$this->order('A')->id, $this->order('B')->id];

        $this->bulk('orders', 'delete', $ids, ['delete_reason' => 'টেস্ট'])->assertSessionHas('success');
        $this->assertSame(0, Order::count());
        $this->assertSame('টেস্ট', Order::onlyTrashed()->first()->delete_reason);

        $this->bulk('orders-trash', 'restore', $ids)->assertSessionHas('success');
        $this->assertSame(2, Order::count());
    }

    public function test_enquiry_status_keeps_the_note(): void
    {
        $enquiry = $this->enquiry($this->product('cumin'));

        $this->bulk('enquiries', 'status:completed', [$enquiry->id])->assertSessionHas('success');

        $this->assertSame('completed', $enquiry->fresh()->status);
        $this->assertSame('নোট', $enquiry->fresh()->admin_note);
        $this->get(route('admin.wholesale.enquiry.index'))->assertSee('data-bulk-id="'.$enquiry->id.'"', false)->assertSee('admin-bulk.js', false);
    }

    public function test_every_list_offers_only_actions_that_work(): void
    {
        foreach (['on', 'off', 'delete'] as $action) {
            $faqs = collect([1, 2])->map(fn ($i) => Faq::create(['question' => "q{$i}", 'answer' => 'a', 'sort_order' => 0, 'is_active' => $action === 'off']));
            $this->bulk('faqs', $action, $faqs->pluck('id')->all())->assertSessionHas('success');
            $this->assertSame($action === 'delete' ? 0 : 2, Faq::whereIn('id', $faqs->pluck('id'))->where('is_active', $action === 'on')->count());
        }
        $this->bulk('faqs', 'status:cancelled', [1])->assertSessionHasErrors('action');
        $this->bulk('support-tickets', 'delete', [1])->assertSessionHasErrors('action');
        $this->bulk('users', 'delete', [1])->assertNotFound();
        $this->bulk('orders', 'status:cancelled', [])->assertSessionHasErrors('ids');
    }

    public function test_only_an_admin_may_do_it(): void
    {
        $product = $this->product('cumin');
        $this->actingAs(User::factory()->create(['role' => 'customer', 'is_admin' => false]));

        $this->bulk('products', 'delete', [$product->id])->assertRedirect(route('admin.login'));
        $this->assertNotNull($product->fresh());
    }
}
