<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Product texts, SEO fields and image alt texts mention "Nafi Halal Food". The shop is MoslaMart
 * only, so the old name is replaced. The previous values are kept in
 * storage/app/…/backups/product-texts-before-brand-cleanup.json.
 */
return new class extends Migration
{
    private const COLUMNS = ['name_bn', 'name_en', 'short_description', 'description', 'brand', 'meta_title', 'meta_description',
        'meta_keywords', 'main_image_alt', 'wholesale_main_image_alt', 'og_image_alt'];

    public function up(): void
    {
        $backup = [];
        foreach (DB::table('products')->orderBy('id')->get(['id', 'gallery_alts', ...self::COLUMNS]) as $row) {
            $changes = [];
            foreach (self::COLUMNS as $column) {
                $new = self::clean($row->{$column}, $column === 'meta_keywords');
                if ($new !== $row->{$column}) {
                    $changes[$column] = $new;
                }
            }
            $alts = json_decode((string) $row->gallery_alts, true);
            if (is_array($alts) && ($cleanAlts = array_map(fn ($alt) => is_string($alt) ? self::clean($alt) : $alt, $alts)) !== $alts) {
                $changes['gallery_alts'] = json_encode($cleanAlts);
            }
            if ($changes) {
                $backup[$row->id] = array_intersect_key((array) $row, $changes);
                DB::table('products')->where('id', $row->id)->update($changes);
            }
        }
        if ($backup) {
            try {
                Storage::disk('local')->put('backups/product-texts-before-brand-cleanup.json',
                    json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            } catch (\Throwable $e) {
                report($e); // the backup is a convenience; never block the deploy
            }
        }
    }

    public function down(): void
    {
        // Text clean-up: nothing to undo automatically (see the backup file).
    }

    private static function clean(?string $text, bool $keywords = false): ?string
    {
        if ($text === null || ! preg_match('/Nafi\s+Halal\s+Food/i', $text)) {
            return $text;
        }
        $sep = '\s*(?:\/|&|\band\b|ও)\s*';
        // "A / B" pairs become one name (keeps the ** marks around the pair balanced).
        $text = preg_replace('/Nafi\s+Halal\s+Foods?'.$sep.'MoslaMart/iu', 'MoslaMart', $text);
        $text = preg_replace('/MoslaMart'.$sep.'Nafi\s+Halal\s+Foods?/iu', 'MoslaMart', $text);
        if (str_contains($text, 'MoslaMart')) {
            $text = preg_replace('/\s+by\s+Nafi\s+Halal\s+Foods?/iu', '', $text);
        }
        $text = preg_replace('/Nafi\s+Halal\s+Foods?/iu', 'MoslaMart', $text);
        if ($keywords) {
            $text = implode(', ', array_unique(array_filter(array_map('trim', explode(',', $text)))));
        }

        return $text;
    }
};
