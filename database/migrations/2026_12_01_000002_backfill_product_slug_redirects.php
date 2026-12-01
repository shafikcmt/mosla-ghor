<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time backfill: old short slugs that Google still has (Search Console 404 report)
 * → the products' current slugs. Adds rows only; skips anything whose target product
 * does not exist or whose old slug is a live product slug. Safe to re-run.
 */
return new class extends Migration
{
    private const MAP = [
        'daruchini'                        => 'premium-cinnamon-daruchini',
        'jira'                             => 'premium-whole-cumin-jira',
        'kajubadam'                        => 'premium-kaju-badam-cashew-nuts-bangladesh',
        'premium-green-cardamom-wholesale' => 'premium-green-cardamom-choto-elach',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('product_slug_redirects') || ! Schema::hasTable('products') || ! Schema::hasColumn('products', 'slug')) {
            return;
        }

        foreach (self::MAP as $old => $new) {
            $productId = DB::table('products')->where('slug', $new)->value('id');
            $oldIsLive = DB::table('products')->whereRaw('lower(slug) = ?', [$old])->exists();
            if (! $productId || $oldIsLive) {
                continue;
            }
            DB::table('product_slug_redirects')->updateOrInsert(
                ['old_slug' => $old],
                ['product_id' => $productId, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        // Redirect history is never dropped automatically.
    }
};
