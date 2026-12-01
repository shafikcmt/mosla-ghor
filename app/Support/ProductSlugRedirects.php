<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers a product's previous slugs so old links (Google, Facebook, bot messages)
 * answer with a 301 to the current URL instead of a 404. Never deletes products or slugs.
 * Safe before the migration has run (every call is a no-op without the table).
 */
class ProductSlugRedirects
{
    private const TABLE = 'product_slug_redirects';

    private static function ready(): bool
    {
        try {
            return Schema::hasTable(self::TABLE);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function remember(int $productId, string $oldSlug): void
    {
        $oldSlug = mb_strtolower(trim($oldSlug));
        if ($oldSlug === '' || ! self::ready()) {
            return;
        }
        DB::table(self::TABLE)->updateOrInsert(
            ['old_slug' => $oldSlug],
            ['product_id' => $productId, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    /** A slug that is live again must not keep an old redirect row pointing elsewhere. */
    public static function forget(string $slug): void
    {
        if ($slug !== '' && self::ready()) {
            DB::table(self::TABLE)->where('old_slug', mb_strtolower($slug))->delete();
        }
    }

    /** Current public slug for an old slug, only when that product is live (active/approved). */
    public static function currentSlugFor(string $oldSlug): ?string
    {
        if ($oldSlug === '' || ! self::ready()) {
            return null;
        }
        $productId = DB::table(self::TABLE)->where('old_slug', mb_strtolower($oldSlug))->value('product_id');
        if (! $productId) {
            return null;
        }
        $slug = Product::active()->whereKey($productId)->value('slug');

        return $slug && mb_strtolower($slug) !== mb_strtolower($oldSlug) ? $slug : null;
    }
}
