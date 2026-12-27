<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Product descriptions are typed as plain text or Markdown ("## …", "**…**", "- …").
 * html() renders them safely (raw HTML is escaped); plain() strips the marks for
 * meta descriptions, feeds and previews.
 */
class ProductText
{
    public static function html(?string $text): HtmlString
    {
        $text = self::tidy((string) $text);
        if ($text === '') {
            return new HtmlString('');
        }
        $html = Str::markdown($text, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'renderer' => ['soft_break' => "<br>\n"], // a typed line break stays a line break
        ]);
        // Bold that Markdown skips when a Bangla word touches the closing marks ("**ব্যবহার:**রান্নায়").
        $html = preg_replace('/\*\*(?=\S)([^*<>\n]+?)\*\*/u', '<strong>$1</strong>', $html);
        // The page already has its own h1/h2, so description headings start at h3.
        $html = preg_replace_callback('~<(/?)h([1-6])>~', fn ($m) => '<'.$m[1].'h'.min(6, max(3, (int) $m[2] + 1)).'>', $html);

        return new HtmlString($html);
    }

    public static function plain(?string $text): string
    {
        $text = self::tidy(strip_tags((string) $text));
        $text = preg_replace(['/^#{1,6}\s+/mu', '/(\*\*|__)(?=\S)(.+?)\1/u', '/^\s*[*+]\s+/mu', '/\[([^\]]+)\]\([^)\s]+\)/u'], ['', '$2', '- ', '$1'], $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    private static function tidy(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Accidental indentation would turn a paragraph into a code block; list items may stay indented.
        $text = preg_replace('/^[ \t]{4,}(?![-*+] |\d+[.)] )/mu', '', $text);
        // "##শিরোনাম" → "## শিরোনাম"
        $text = preg_replace('/^(\s{0,3}#{1,6})(?=[^#\s])/mu', '$1 ', $text);

        return trim($text);
    }
}
