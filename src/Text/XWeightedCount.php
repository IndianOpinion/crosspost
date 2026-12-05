<?php

declare(strict_types=1);

namespace IndianOpinion\Crosspost\Text;

/**
 * X's weighted character count, written from the published counting rules
 * (configuration version 3):
 *
 * - the text is normalised to NFC;
 * - every link X detects counts as 23, whatever its length (see XUrls:
 *   bare domains such as `example.com` are links, and a path stops at the
 *   first character outside the allowed set);
 * - an http or https link X does not detect (an unknown top-level domain)
 *   counts as written, but never less than 23;
 * - an emoji sequence counts as 2, whatever its length;
 * - every other code point counts 1 inside the light ranges below and 2
 *   outside them;
 * - the limit for a standard account is 280.
 *
 * The rules may change. The ranges and numbers are kept here, in one place,
 * with fixture tests in tests/Text/XWeightedCountTest.php.
 */
final class XWeightedCount
{
    public const LIMIT = 280;
    public const URL_WEIGHT = 23;
    public const SCALE = 100;
    public const DEFAULT_WEIGHT = 200;
    public const EMOJI_WEIGHT = 200;

    /** @var list<array{0: int, 1: int, 2: int}> start, end, weight */
    public const RANGES = [
        [0x0000, 0x10FF, 100],
        [0x2000, 0x200D, 100],
        [0x2010, 0x201F, 100],
        [0x2032, 0x2037, 100],
    ];

    public static function count(string $text): int
    {
        if (class_exists(\Normalizer::class)) {
            $normal = \Normalizer::normalize($text, \Normalizer::FORM_C);
            if (is_string($normal)) {
                $text = $normal;
            }
        }
        try {
            $links = XUrls::find($text);
        } catch (\RuntimeException $e) {
            // Only text no person writes (a link path made of thousands of
            // bracket pairs) exhausts the regular expression engine.
            // Counting every character then can only overstate the length.
            return intdiv(self::textWeight($text) + self::SCALE - 1, self::SCALE);
        }
        $weight = count($links) * self::URL_WEIGHT * self::SCALE;
        // A link only Urls finds keeps the old floor of 23, so a short link
        // on an unknown top-level domain never counts less than before.
        foreach (Urls::find($text) as $link) {
            foreach ($links as $known) {
                if ($link['start'] < $known['end'] && $known['start'] < $link['end']) {
                    continue 2;
                }
            }
            $links[] = $link;
            $weight += max(self::URL_WEIGHT * self::SCALE, self::textWeight($link['url']));
        }
        usort($links, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);
        $rest = '';
        $pos = 0;
        foreach ($links as $link) {
            $rest .= substr($text, $pos, $link['start'] - $pos);
            $pos = $link['end'];
        }
        $rest .= substr($text, $pos);
        $weight += self::textWeight($rest);
        return intdiv($weight + self::SCALE - 1, self::SCALE);
    }

    /**
     * Scaled weight of text that holds no link.
     */
    private static function textWeight(string $text): int
    {
        $weight = 0;
        foreach (Graphemes::split($text) as $grapheme) {
            if (self::isEmoji($grapheme)) {
                $weight += self::EMOJI_WEIGHT;
                continue;
            }
            foreach (mb_str_split($grapheme, 1, 'UTF-8') as $char) {
                $weight += self::weight(mb_ord($char, 'UTF-8'));
            }
        }
        return $weight;
    }

    private static function weight(int|false $cp): int
    {
        if ($cp === false) {
            return self::DEFAULT_WEIGHT;
        }
        foreach (self::RANGES as [$start, $end, $w]) {
            if ($cp >= $start && $cp <= $end) {
                return $w;
            }
        }
        return self::DEFAULT_WEIGHT;
    }

    /**
     * A grapheme is an emoji sequence when it holds a code point from the
     * pictographic blocks (regional indicators included). A table of blocks keeps
     * the result independent of the installed ICU and PCRE versions.
     */
    public static function isEmoji(string $grapheme): bool
    {
        foreach (mb_str_split($grapheme, 1, 'UTF-8') as $char) {
            $cp = mb_ord($char, 'UTF-8');
            if ($cp === false) {
                continue;
            }
            if (
                ($cp >= 0x1F000 && $cp <= 0x1FAFF)
                || ($cp >= 0x2600 && $cp <= 0x27BF)
                || ($cp >= 0x2B00 && $cp <= 0x2BFF)
                || ($cp >= 0x2300 && $cp <= 0x23FF)
            ) {
                return true;
            }
        }
        return false;
    }
}
