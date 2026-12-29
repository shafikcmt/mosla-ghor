<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_has_canonical_open_graph_and_json_ld(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<link rel="canonical" href="'.url('/').'/">', false)
            ->assertSee('property="og:title"', false)
            ->assertSee('name="twitter:card"', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type":"Store"', false);
    }

    public function test_sitemap_and_robots_are_served_with_absolute_urls(): void
    {
        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>'.url('/').'/</loc>', false);

        $this->get('/robots.txt')->assertOk()
            ->assertSee('Sitemap: '.url('/sitemap.xml'), false)
            ->assertSee('Disallow: /admin', false);
    }

    public function test_navbar_has_no_duplicate_category_link_and_bottom_nav_targets_categories(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('কম্বো/ব্যাগ', $html);
        $this->assertStringContainsString('href="/#categories"', $html);
    }

    public function test_product_json_ld_is_valid_and_keeps_its_schema_context(): void
    {
        $this->seoProduct('json-ld-check');
        $html = $this->get('/products/json-ld-check')->assertOk()->getContent();
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m);

        $byType = collect($m[1])->map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR))->keyBy('@type');
        foreach (['Product', 'BreadcrumbList'] as $type) {
            $this->assertStringStartsWith('https://schema.org', $byType[$type]['@context'] ?? '', $type);
        }
        $this->assertStringNotContainsString('__contextArgs', $html);
    }

    private function seoProduct(string $slug, array $attrs = []): Product
    {
        return Product::create(array_replace(['name_bn' => 'পণ্য '.$slug, 'name_en' => ucfirst($slug), 'slug' => $slug,
            'stock' => 5, 'retail_price_1kg' => 100, 'is_active' => true, 'show_in_retail' => true,
            'show_in_wholesale' => false], $attrs));
    }

    public function test_sitemap_lists_only_canonical_200_urls(): void
    {
        $user = User::factory()->create(['role' => 'vendor']);
        $vendor = Vendor::create(['user_id' => $user->id, 'shop_name' => 'Shop', 'slug' => 'shop', 'owner_name' => 'Owner',
            'email' => 'v@example.test', 'phone' => '01712345678', 'status' => 'approved']);

        $this->seoProduct('retail-only');
        $this->seoProduct('both-channels', ['show_in_wholesale' => true]);
        $this->seoProduct('wholesale-only', ['show_in_retail' => false, 'show_in_wholesale' => true]);
        $this->seoProduct('own-canonical', ['canonical_url' => url('/products/own-canonical')]);
        $this->seoProduct('inactive', ['is_active' => false]);
        $this->seoProduct('hidden', ['show_in_retail' => false, 'show_in_wholesale' => false]);
        $this->seoProduct('noindexed', ['meta_robots' => 'noindex,follow']);
        $this->seoProduct('external-canonical', ['canonical_url' => 'https://example.com/products/external-canonical']);
        $this->seoProduct('vendor-approved', ['vendor_id' => $vendor->id, 'approval_status' => 'approved']);
        $this->seoProduct('vendor-pending', ['vendor_id' => $vendor->id, 'approval_status' => 'pending']);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        preg_match_all('#<loc>([^<]+)</loc>#', $xml, $m);
        $locs = array_map('html_entity_decode', $m[1]);

        $this->assertNotContains(url('/').'/?mode=wholesale', $locs);
        $this->assertNotContains(route('track-order'), $locs);

        foreach (['retail-only', 'both-channels', 'own-canonical', 'vendor-approved'] as $slug) {
            $this->assertContains(route('products.show', $slug), $locs, $slug);
        }
        $this->assertContains(route('customer.wholesale.products.show', 'wholesale-only'), $locs);
        $this->assertNotContains(route('products.show', 'wholesale-only'), $locs);

        foreach (['inactive', 'hidden', 'noindexed', 'external-canonical', 'vendor-pending'] as $slug) {
            $this->assertNotContains(route('products.show', $slug), $locs, $slug);
            $this->assertNotContains(route('customer.wholesale.products.show', $slug), $locs, $slug);
        }

        // Every URL in the sitemap must answer 200 (no 404 / redirect handed to Google).
        foreach ($locs as $loc) {
            $this->get($loc)->assertOk();
        }
    }

    public function test_product_canonical_follows_sales_channel_on_every_url_variant(): void
    {
        $this->seoProduct('retail-p');
        $this->seoProduct('both-p', ['show_in_wholesale' => true]);
        $this->seoProduct('ws-p', ['show_in_retail' => false, 'show_in_wholesale' => true]);
        $this->seoProduct('custom-p', ['show_in_wholesale' => true, 'canonical_url' => url('/products/custom-p')]);

        $tag = fn (string $href) => '<link rel="canonical" href="'.$href.'">';

        // Retail-visible: retail URL, also from the wholesale page and ?mode=wholesale variant.
        foreach (['retail-p' => false, 'both-p' => true] as $slug => $hasWholesalePage) {
            $this->get(route('products.show', $slug))->assertOk()->assertSee($tag(route('products.show', $slug)), false);
            if ($hasWholesalePage) {
                $this->get(route('products.show', [$slug, 'mode' => 'wholesale']))->assertOk()
                    ->assertSee($tag(route('products.show', $slug)), false);
                $this->get(route('customer.wholesale.products.show', $slug))->assertOk()
                    ->assertSee($tag(route('products.show', $slug)), false);
            }
        }

        // Wholesale-only: its wholesale URL, from both the retail URL and the wholesale URL.
        $wsUrl = route('customer.wholesale.products.show', 'ws-p');
        $this->get(route('products.show', 'ws-p'))->assertStatus(301)->assertRedirect($wsUrl);
        $this->get($wsUrl)->assertOk()->assertSee($tag($wsUrl), false)->assertSee('content="'.$wsUrl.'"', false);

        // Admin canonical_url still wins.
        $this->get(route('customer.wholesale.products.show', 'custom-p'))->assertOk()
            ->assertSee($tag(url('/products/custom-p')), false);
    }

    public function test_utility_pages_send_noindex_header_and_public_pages_do_not(): void
    {
        $this->seoProduct('pub-p', ['show_in_wholesale' => true]);
        $this->seoProduct('pub-ws', ['show_in_retail' => false, 'show_in_wholesale' => true]);

        foreach (['/login', '/register', '/login/otp', '/track-order', '/checkout/review', '/wholesale/enquiry-bag',
                  '/account', '/vendor/login', '/vendor/register', '/admin/login', '/order/success/NOPE'] as $path) {
            $this->get($path)->assertHeader('X-Robots-Tag', 'noindex, follow');
        }

        foreach (['/', '/faq', '/about', '/privacy-policy', '/products/pub-p', '/wholesale/products/pub-ws', '/sitemap.xml', '/robots.txt'] as $path) {
            $this->get($path)->assertHeaderMissing('X-Robots-Tag');
        }

        // Nothing new is blocked in robots.txt (a Disallow would hide the noindex from Google).
        $robots = $this->get('/robots.txt')->getContent();
        $this->assertStringNotContainsString('Disallow: /login', $robots);
        $this->assertStringNotContainsString('Disallow: /track-order', $robots);
    }

    public function test_old_and_mismatched_product_urls_redirect_instead_of_404(): void
    {
        $retail = $this->seoProduct('old-name');
        $ws = $this->seoProduct('ws-old', ['show_in_retail' => false, 'show_in_wholesale' => true]);
        $this->seoProduct('hidden-one', ['is_active' => false]);

        // retail-only + ?mode=wholesale, and wholesale URL of a retail-only product → retail page
        $this->get('/products/old-name?mode=wholesale&utm_source=fb')->assertStatus(301)
            ->assertRedirect(route('products.show', 'old-name').'?utm_source=fb');
        $this->get('/wholesale/products/old-name')->assertStatus(301)->assertRedirect(route('products.show', 'old-name'));
        // wholesale-only retail URL → wholesale URL
        $this->get('/products/ws-old')->assertStatus(301)->assertRedirect(route('customer.wholesale.products.show', 'ws-old'));

        // slug change keeps the old URL alive (retail and wholesale)
        $retail->update(['slug' => 'new-name']);
        $ws->update(['slug' => 'ws-new']);
        $this->get('/products/old-name')->assertStatus(301)->assertRedirect(route('products.show', 'new-name'));
        $this->get('/wholesale/products/ws-old')->assertStatus(301)->assertRedirect(route('customer.wholesale.products.show', 'ws-new'));
        $this->get('/products/new-name')->assertOk();

        // a live product's own slug always wins over a stale redirect row
        $this->seoProduct('old-name', ['name_en' => 'Reused']);
        $this->get('/products/old-name')->assertOk();

        // unknown, inactive → still a real 404 (no soft-404 redirect to home)
        $this->get('/products/never-existed')->assertNotFound();
        $this->get('/products/hidden-one')->assertNotFound();
    }

    public function test_publicUrl_never_points_at_a_404(): void
    {
        $this->assertSame(route('products.show', 'a'), $this->seoProduct('a')->publicUrl('wholesale'));
        $both = $this->seoProduct('b', ['show_in_wholesale' => true]);
        $this->assertSame(route('products.show', ['product' => 'b', 'mode' => 'wholesale']), $both->publicUrl('wholesale'));
        $ws = $this->seoProduct('c', ['show_in_retail' => false, 'show_in_wholesale' => true]);
        $this->assertSame(route('customer.wholesale.products.show', 'c'), $ws->publicUrl('retail'));
        $this->assertSame(route('customer.wholesale.products.show', 'c'), $ws->publicUrl('wholesale'));
    }

    public function test_product_json_ld_has_offer_for_retail_breadcrumb_and_no_fake_price_for_wholesale(): void
    {
        $retail = $this->seoProduct('ld-retail');
        $retail->syncPrices();
        $this->seoProduct('ld-ws', ['show_in_retail' => false, 'show_in_wholesale' => true]);

        $html = $this->get('/products/ld-retail')->assertOk()->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $docs = array_map(fn ($j) => json_decode($j, true), $m[1]);
        $types = array_column($docs, '@type');
        $this->assertContains('Product', $types);
        $this->assertContains('BreadcrumbList', $types);
        $product = $docs[array_search('Product', $types)];
        $this->assertSame(route('products.show', 'ld-retail'), $product['url']);
        $this->assertSame('BDT', $product['offers']['priceCurrency']);

        $ws = $this->get('/wholesale/products/ld-ws')->assertOk()->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $ws, $m2);
        foreach ($m2[1] as $j) {
            $this->assertArrayNotHasKey('offers', json_decode($j, true));
        }
    }

    public function test_www_and_http_variants_301_to_the_app_url_host(): void
    {
        config(['app.url' => 'https://moslamart.com']);

        $this->get('http://www.moslamart.com/faq?x=1')->assertStatus(301)->assertRedirect('https://moslamart.com/faq?x=1');
        $this->withHeaders(['X-Forwarded-Proto' => 'http'])->get('http://moslamart.com/faq')->assertStatus(301)->assertRedirect('https://moslamart.com/faq');
        // already canonical (proxy says https, or no proxy header) → no redirect, no loop
        $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('http://moslamart.com/faq')->assertOk();
        $this->get('http://moslamart.com/faq')->assertOk();
        // POST and /up are never redirected
        $this->get('http://www.moslamart.com/up')->assertOk();

        config(['app.seo_canonical_redirect' => false]);
        $this->get('http://www.moslamart.com/faq')->assertOk();
    }

    public function test_backfill_migration_redirects_known_old_slugs_from_search_console(): void
    {
        $this->seoProduct('premium-cinnamon-daruchini');
        $this->seoProduct('premium-kaju-badam-cashew-nuts-bangladesh');
        $this->seoProduct('premium-green-cardamom-choto-elach', ['show_in_wholesale' => true]);

        (require database_path('migrations/2026_12_01_000002_backfill_product_slug_redirects.php'))->up();
        (require database_path('migrations/2026_12_01_000002_backfill_product_slug_redirects.php'))->up(); // idempotent

        $this->get('/products/daruchini')->assertStatus(301)->assertRedirect(route('products.show', 'premium-cinnamon-daruchini'));
        $this->get('/products/Kajubadam')->assertStatus(301)->assertRedirect(route('products.show', 'premium-kaju-badam-cashew-nuts-bangladesh'));
        $this->get('/products/premium-green-cardamom-wholesale?mode=wholesale')->assertStatus(301)
            ->assertRedirect(route('products.show', 'premium-green-cardamom-choto-elach').'?mode=wholesale');
        // target product missing (jira) → untouched, stays a real 404
        $this->get('/products/jira')->assertNotFound();
        $this->get('/products/premium-cinnamon-daruchini')->assertOk();
    }
}
