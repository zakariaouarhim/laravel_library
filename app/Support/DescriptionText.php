<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Stored description text, shown the way it was meant to read.
 *
 * Most descriptions are plain text: a blank line starts a new paragraph and a
 * single line break is deliberate ("·" lists, quoted blurbs, subtitles).
 * About a quarter carry Markdown from the June–July 2026 rewrite runs: a
 * "# Title" / "## By Author" block on top, **bold**, *italic* book titles,
 * "---" rules and "- " bullets. Nothing else (links, tables, HTML) occurs.
 */
final class DescriptionText
{
    private const HEADING = '/^#{1,6}\s+(.*?)[\s#]*$/u';
    private const RULE    = '/^([-*_]\s*){3,}$/u';
    private const BULLET  = '/^[-*+]\s+(.+)$/u';
    private const BOLD    = '/\*\*(.+?)\*\*/u';
    private const ITALIC  = '/(?<![*\w])\*(?=\S)(.+?)(?<=\S)\*(?![*\w])/u';

    /**
     * Paragraphs and lists for the book page. Every piece of text is escaped
     * before the bold/italic tags go in. Headings become a bold line, not
     * h1/h2, so the page keeps its outline (H1 title > H2 sections).
     */
    public static function html(?string $text): HtmlString
    {
        $html = [];
        foreach (self::blocks($text) as [$type, $lines]) {
            $lines = array_map([self::class, 'inline'], $lines);
            $html[] = match ($type) {
                'heading' => '<p><strong>' . $lines[0] . '</strong></p>',
                'list'    => '<ul><li>' . implode('</li><li>', $lines) . '</li></ul>',
                default   => '<p>' . implode('<br>', $lines) . '</p>',
            };
        }

        return new HtmlString(implode("\n", $html));
    }

    /**
     * One line of plain text for meta tags, structured data and card
     * excerpts. The heading block goes (it repeats the title and author the
     * page already shows), and so do the Markdown marks.
     */
    public static function plain(?string $text): string
    {
        $parts = [];
        foreach (self::blocks(strip_tags((string) $text)) as [$type, $lines]) {
            if ($type !== 'heading') {
                $parts[] = implode(' ', array_map([self::class, 'unmark'], $lines));
            }
        }

        return trim(preg_replace('/\s+/u', ' ', implode(' ', $parts)));
    }

    /**
     * 'ltr' when the text is mostly Latin script (English and French
     * descriptions), else 'rtl'. Inside the Arabic page an English paragraph
     * otherwise ends with its full stop on the wrong side.
     */
    public static function direction(?string $text): string
    {
        $latin  = preg_match_all('/\p{Latin}/u', (string) $text);
        $arabic = preg_match_all('/\p{Arabic}/u', (string) $text);

        return $latin > $arabic ? 'ltr' : 'rtl';
    }

    /**
     * The text as [type, lines] blocks in reading order: 'heading' (one
     * line), 'list' (one line per item) or 'paragraph'. Rules and blank
     * lines only close the block being filled.
     *
     * @return array<int, array{0: string, 1: string[]}>
     */
    private static function blocks(?string $text): array
    {
        $blocks = [];
        $open   = null; // index of the paragraph or list still taking lines

        foreach (preg_split('/\R/u', (string) $text) as $line) {
            $line = trim($line);

            if ($line === '' || preg_match(self::RULE, $line)) {
                $open = null;
                continue;
            }

            if (preg_match(self::HEADING, $line, $m)) {
                if ($m[1] !== '') {
                    $blocks[] = ['heading', [$m[1]]];
                }
                $open = null;
                continue;
            }

            $type = preg_match(self::BULLET, $line, $m) ? 'list' : 'paragraph';
            $line = $type === 'list' ? $m[1] : $line;

            if ($open !== null && $blocks[$open][0] === $type) {
                $blocks[$open][1][] = $line;
                continue;
            }

            $blocks[] = [$type, [$line]];
            $open     = array_key_last($blocks);
        }

        return $blocks;
    }

    /** Escaped line with **bold** and *italic* as tags; a stray "**" goes. */
    private static function inline(string $line): string
    {
        $html = preg_replace(self::BOLD, '<strong>$1</strong>', e($line));
        $html = preg_replace(self::ITALIC, '<em>$1</em>', $html);

        return str_replace('**', '', $html);
    }

    /** The line without bold/italic marks. */
    private static function unmark(string $line): string
    {
        $line = preg_replace(self::BOLD, '$1', $line);
        $line = preg_replace(self::ITALIC, '$1', $line);

        return str_replace(['**', '__'], '', $line);
    }
}
