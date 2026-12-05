<?php

declare(strict_types=1);

namespace IndianOpinion\Crosspost\Text;

/**
 * X's weighted character count, written from the published counting rules
 * (configuration version 3):
 *
 * - the text is normalised to NFC;
 * - every link counts as 23, whatever its length;
 * - an emoji sequence counts as 2, whatever its length;
 * - every other code point counts 1 inside the light ranges below and 2
 *   outside them;
 * - the limit for a standard account is 280.
 *
 * The rules may change. The ranges and numbers are kept here, in one place,
 * with fixture tests in tests/Text/CountingTest.php.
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
        [$rest, $links] = Urls::strip($text);
        $weight = $links * self::URL_WEIGHT * self::SCALE;
        foreach (Graphemes::split($rest) as $grapheme) {
            if (self::isEmoji($grapheme)) {
                $weight += self::EMOJI_WEIGHT;
                continue;
            }
            foreach (mb_str_split($grapheme, 1, 'UTF-8') as $char) {
                $weight += self::weight(mb_ord($char, 'UTF-8'));
            }
        }
        return intdiv($weight + self::SCALE - 1, self::SCALE);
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
     * Characters outside the pictographic blocks that are emoji only when
     * followed by U+FE0F (the emoji presentation selector). On their own they
     * are text and take their normal weight: a bare copyright sign counts 1,
     * as it does on X.
     *
     * @var list<array{0: int, 1: int}> start, end
     */
    private const TEXT_DEFAULT_EMOJI = [
        [0x00A9, 0x00A9],
        [0x00AE, 0x00AE],
        [0x203C, 0x203C],
        [0x2049, 0x2049],
        [0x2122, 0x2122],
        [0x2139, 0x2139],
        [0x2194, 0x2199],
        [0x21A9, 0x21AA],
        [0x24C2, 0x24C2],
        [0x25AA, 0x25AB],
        [0x25B6, 0x25B6],
        [0x25C0, 0x25C0],
        [0x25FB, 0x25FE],
        [0x2934, 0x2935],
        [0x3030, 0x3030],
        [0x303D, 0x303D],
        [0x3297, 0x3297],
        [0x3299, 0x3299],
    ];

    /**
     * A grapheme is an emoji sequence when it is one of:
     *
     * - a keycap: "#", "*" or a digit, an optional U+FE0F, then U+20E3;
     * - a character from the pictographic blocks (regional indicators
     *   included), or a text-default emoji character followed by U+FE0F,
     *   then only emoji parts: U+FE0F, U+200D (zero width joiner), tag
     *   characters, skin-tone modifiers and further emoji characters.
     *
     * Anything else, for example a digit followed by U+FE0F without the
     * keycap, or an emoji followed by a combining accent, is counted code
     * point by code point, as X does. Tables of blocks keep the result
     * independent of the installed ICU and PCRE versions.
     */
    public static function isEmoji(string $grapheme): bool
    {
        $cps = [];
        foreach (mb_str_split($grapheme, 1, 'UTF-8') as $char) {
            $cp = mb_ord($char, 'UTF-8');
            if ($cp === false) {
                return false;
            }
            $cps[] = $cp;
        }
        $n = count($cps);
        if ($n === 0) {
            return false;
        }
        if (self::isKeycapBase($cps[0]) && $cps[$n - 1] === 0x20E3) {
            return $n === 2 || ($n === 3 && $cps[1] === 0xFE0F);
        }
        if (self::isPictographic($cps[0])) {
            $rest = 1;
        } elseif (self::isTextDefaultEmoji($cps[0]) && $n >= 2 && $cps[1] === 0xFE0F) {
            $rest = 2;
        } else {
            return false;
        }
        for ($i = $rest; $i < $n; $i++) {
            $cp = $cps[$i];
            if (
                $cp === 0xFE0F
                || $cp === 0x200D
                || ($cp >= 0xE0020 && $cp <= 0xE007F)
                || self::isPictographic($cp)
                || self::isTextDefaultEmoji($cp)
            ) {
                continue;
            }
            return false;
        }
        return true;
    }

    private static function isKeycapBase(int $cp): bool
    {
        return $cp === 0x23 || $cp === 0x2A || ($cp >= 0x30 && $cp <= 0x39);
    }

    /**
     * The pictographic blocks. Skin-tone modifiers (U+1F3FB to U+1F3FF) and
     * regional indicators (U+1F1E6 to U+1F1FF) fall inside them.
     */
    private static function isPictographic(int $cp): bool
    {
        return ($cp >= 0x1F000 && $cp <= 0x1FAFF)
            || ($cp >= 0x2600 && $cp <= 0x27BF)
            || ($cp >= 0x2B00 && $cp <= 0x2BFF)
            || ($cp >= 0x2300 && $cp <= 0x23FF);
    }

    private static function isTextDefaultEmoji(int $cp): bool
    {
        foreach (self::TEXT_DEFAULT_EMOJI as [$start, $end]) {
            if ($cp >= $start && $cp <= $end) {
                return true;
            }
        }
        return false;
    }
}
