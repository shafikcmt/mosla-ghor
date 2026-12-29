<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WholesaleEnquiry;
use App\Models\WholesaleQuote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Date column and date/month filter on the admin enquiry, order and quote lists (Bangladesh days, UTC in the database). */
class AdminListDateFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-29 14:00:00'); // UTC = 8 PM in Dhaka
        Product::create(['name_bn' => 'জিরা', 'slug' => 'cumin', 'stock' => 10, 'retail_price_1kg' => 500, 'is_active' => true]);
        Customer::create(['name' => 'Test', 'mobile_number' => '01711111111', 'is_active' => true]);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_admin' => true]));
    }

    private function enquiry(string $name, string $utc, string $status = 'pending'): WholesaleEnquiry
    {
        $enquiry = WholesaleEnquiry::create(['customer_id' => Customer::value('id'), 'business_type' => 'shop', 'customer_name' => $name, 'customer_phone' => '01700000000', 'product_id' => Product::value('id'), 'product_name' => 'জিরা',
            'quantity_kg' => 10, 'delivery_location' => '', 'status' => $status]);
        $enquiry->forceFill(['created_at' => $utc])->saveQuietly();

        return $enquiry;
    }

    private function order(string $name, string $utc): Order
    {
        $order = Order::create(['order_number' => 'MG-'.$name, 'customer_name' => $name, 'mobile_number' => '01700000000', 'full_address' => 'ঢাকা', 'district' => 'ঢাকা', 'area' => 'ধানমন্ডি',
            'order_type' => 'retail', 'payment_method' => 'cash_on_delivery', 'subtotal' => 100, 'delivery_charge' => 0, 'grand_total' => 100]);
        $order->forceFill(['created_at' => $utc])->saveQuietly();

        return $order;
    }

    /** Names seen on a list page, out of the given ones. */
    private function seen(string $route, array $query, array $names): array
    {
        $html = $this->get(route($route, $query))->assertOk()->getContent();

        return array_values(array_filter($names, fn ($name) => str_contains($html, $name)));
    }

    public function test_enquiry_list_shows_the_bangladesh_date_and_time(): void
    {
        $this->enquiry('Rahim', '2026-11-30 19:30:00'); // already 1 December in Dhaka

        $this->get(route('admin.wholesale.enquiry.index'))->assertOk()
            ->assertSee('তারিখ')->assertSee('01 Dec 2026')->assertSee('01:30 AM');
    }

    public function test_lists_filter_by_month_day_and_range_on_bangladesh_days(): void
    {
        $rows = [
            'NovLast'  => '2026-11-30 17:59:59', // 30 Nov 11:59:59 PM
            'DecFirst' => '2026-11-30 18:00:00', // 1 Dec 12:00 AM
            'DecMid'   => '2026-12-15 06:00:00',
            'Yest'     => '2026-12-28 17:00:00',
            'Today'    => '2026-12-28 18:30:00', // 29 Dec 12:30 AM
        ];
        $names = array_keys($rows);
        foreach ($rows as $name => $utc) {
            $this->enquiry($name, $utc);
            $this->order($name, $utc);
        }

        $cases = [
            [[], $names],
            [['period' => '2026-11'], ['NovLast']],
            [['period' => '2026-12'], ['DecFirst', 'DecMid', 'Yest', 'Today']],
            [['period' => 'today'], ['Today']],
            [['period' => 'yesterday'], ['Yest']],
            [['period' => '7days'], ['Yest', 'Today']],
            [['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-15'], ['DecFirst', 'DecMid']],
            [['period' => 'custom', 'from' => '2026-12-15', 'to' => '2026-12-01'], ['DecFirst', 'DecMid']],
            [['period' => 'custom', 'to' => '2026-11-30'], ['NovLast']],
            [['period' => '2026-13'], $names],
            [['period' => 'custom', 'from' => '2026-02-31'], $names],
            [['period' => ['x']], $names],
        ];
        foreach (['admin.wholesale.enquiry.index', 'admin.orders.index'] as $route) {
            foreach ($cases as [$query, $expected]) {
                $this->assertSame($expected, $this->seen($route, $query, $names), $route.' '.json_encode($query));
            }
        }
    }

    public function test_status_tabs_and_older_months_keep_the_filter(): void
    {
        $this->enquiry('Rahim', '2024-03-10 06:00:00');

        $this->get(route('admin.wholesale.enquiry.index', ['period' => '2024-03']))->assertOk()
            ->assertSee('Rahim')->assertSee('মার্চ ২০২৪')->assertSee('status=pending&amp;period=2024-03', false);
        $this->get(route('admin.orders.index', ['period' => 'custom', 'from' => '2026-12-01']))->assertOk()
            ->assertSee('status=pending&amp;period=custom&amp;from=2026-12-01', false);
    }

    public function test_quote_list_filters_by_month(): void
    {
        $vendor = Vendor::create(['user_id' => auth()->id(), 'shop_name' => 'Shop', 'slug' => 'shop', 'owner_name' => 'Owner',
            'phone' => '01700000000', 'email' => 'v@example.com', 'status' => 'approved', 'is_active' => true]);
        foreach (['2026-11-10 06:00:00' => 111, '2026-12-10 06:00:00' => 222] as $utc => $price) {
            $quote = WholesaleQuote::create(['enquiry_id' => $this->enquiry('Rahim', $utc)->id, 'customer_id' => Customer::value('id'), 'vendor_id' => $vendor->id, 'unit_price' => $price, 'quantity' => 10, 'subtotal' => $price * 10, 'status' => 'sent_to_customer']);
            $quote->forceFill(['created_at' => $utc])->saveQuietly();
        }

        $this->get(route('admin.wholesale.quote.index', ['period' => '2026-12']))->assertOk()
            ->assertSee('৳222.00')->assertDontSee('৳111.00');
    }

    public function test_dashboard_sales_skip_cancelled_orders_and_today_is_the_bangladesh_day(): void
    {
        $this->order('Yesterday', '2026-12-28 17:59:00');  // 11:59 PM on 28 December in Dhaka
        $this->order('JustToday', '2026-12-28 18:00:00');  // 12:00 AM on 29 December in Dhaka
        $this->order('Evening', '2026-12-29 13:00:00');
        $this->order('Cancelled', '2026-12-29 12:00:00')->forceFill(['order_status' => 'cancelled'])->saveQuietly();

        $stats = $this->get(route('admin.dashboard'))->assertOk()->viewData('stats');

        $this->assertSame(300.0, $stats['total_sales']);
        $this->assertSame(200.0, $stats['today_sales']);
        $this->assertSame(3, $stats['today_orders']);
        $this->assertSame(4, $stats['total_orders']);
    }
}
