<?php

declare(strict_types=1);

namespace IndianOpinion\Crosspost\Text;

/**
 * Finds the links X detects and weighs as 23, following the rules of the
 * twitter-text 3.1.0 reference (Apache License 2.0):
 *
 * - a link with or without `http://` or `https://`, as long as its domain
 *   ends in a top-level domain from XTlds or in a punycode label;
 * - a link without a scheme only covers the ASCII part of its domain, so
 *   `見てexample.comを` holds the link `example.com`, and is skipped when
 *   it follows `-`, `_`, `.` or `/`;
 * - a path or query stops at the first character outside the allowed set,
 *   so in `https://example.com/日本` the link is `https://example.com/`
 *   and the two CJK characters are counted on their own;
 * - a `t.co` link stops after its slug, and is skipped when the slug is
 *   longer than 40 characters;
 * - a link is skipped when one of its domain labels is longer than 63
 *   characters once punycode encoded, or the whole link is longer than 4096.
 *
 * Other networks keep using Urls, which only knows http and https links.
 */
final class XUrls
{
    private const MAX_URL_LENGTH = 4096;
    private const MAX_TCO_SLUG_LENGTH = 40;
    private const MAX_LABEL_LENGTH = 63;

    private const LATIN_ACCENTS = '\x{C0}-\x{D6}\x{D8}-\x{F6}\x{F8}-\x{FF}\x{100}-\x{24F}\x{253}\x{254}\x{256}\x{257}\x{259}\x{25B}\x{263}\x{268}\x{26F}\x{272}\x{289}\x{28B}\x{2BB}\x{300}-\x{36F}\x{1E00}-\x{1EFF}';
    private const INVALID_CHARS = '\x{FFFE}\x{FEFF}\x{FFFF}';
    private const DIRECTIONAL_MARKS = '\x{202A}-\x{202E}\x{61C}\x{200E}\x{200F}\x{2066}-\x{2069}';
    private const PUNCTUATION = '!\'#%&()*+,\\\\\-.\/:;<=>?@\[\]^_{|}~$';
    private const SPACES = '\x{09}-\x{0D}\x{20}\x{85}\x{A0}\x{1680}\x{180E}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}';

    private static ?string $pattern = null;
    private static ?string $asciiDomain = null;

    /**
     * Byte offsets and values of every link X detects, in order.
     *
     * @return list<array{start: int, end: int, url: string}>
     */
    public static function find(string $text): array
    {
        if ($text === '' || !str_contains($text, '.')) {
            return [];
        }
        if (preg_match_all(self::pattern(), $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL) === false) {
            throw new \RuntimeException('X link detection failed: ' . preg_last_error_msg());
        }
        $out = [];
        foreach ($matches as $m) {
            [$url, $start] = $m['url'];
            $before = $m['before'][0] ?? '';
            $protocol = $m['protocol'][0] ?? '';
            [$domain, $domainStart] = $m['domain'];
            $path = $m['path'][0] ?? '';
            if ($url === null || $start === null || $domain === null || $domainStart === null) {
                continue;
            }
            $end = $start + strlen($url);
            if (!self::isValid($url, $protocol !== '' ? $protocol : 'https://', $domain)) {
                continue;
            }
            if ($protocol === '') {
                if (preg_match('#[-_./]$#', $before) === 1) {
                    continue;
                }
                if (preg_match_all(self::asciiDomain(), $domain, $ascii, PREG_OFFSET_CAPTURE) === false) {
                    throw new \RuntimeException('X link detection failed: ' . preg_last_error_msg());
                }
                $found = [];
                foreach ($ascii[0] as [$value, $offset]) {
                    $found[] = ['start' => $domainStart + $offset, 'end' => $domainStart + $offset + strlen($value), 'url' => $value];
                }
                if ($found === []) {
                    continue;
                }
                if ($path !== '') {
                    $last = array_pop($found);
                    $found[] = ['start' => $last['start'], 'end' => $end, 'url' => substr($text, $last['start'], $end - $last['start'])];
                }
                array_push($out, ...$found);
                continue;
            }
            if (preg_match('#^https?://t\.co/([a-z0-9]+)(?:\?[a-z0-9!?*\'@();:&=+$/%\#\[\]\-_.,~|]*[a-z0-9\-_&=\#/])?#i', $url, $tco) === 1) {
                if (strlen($tco[1]) > self::MAX_TCO_SLUG_LENGTH) {
                    continue;
                }
                $url = $tco[0];
                $end = $start + strlen($url);
            }
            $out[] = ['start' => $start, 'end' => $end, 'url' => $url];
        }
        return $out;
    }

    private static function pattern(): string
    {
        if (self::$pattern !== null) {
            return self::$pattern;
        }
        $domainChar = '[^' . self::PUNCTUATION . self::SPACES . self::INVALID_CHARS . self::DIRECTIONAL_MARKS . ']';
        $tld = self::tldAlternation();
        // A label starts and ends with a domain character. It is always
        // followed by a full stop, which is not a label character, so the
        // label can be matched atomically: the same matches as the
        // reference's backtracking form, without its quadratic cost.
        $subdomain = '(?>' . $domainChar . '(?:[_-]*' . $domainChar . ')*)\.';
        $domainName = '(?>' . $domainChar . '(?:-*' . $domainChar . ')*)\.';
        // A domain name has at most 127 labels (253 characters). Capping the
        // repetition keeps a run of "a.a.a." from costing quadratic time.
        $pathChar = '[a-z\x{400}-\x{4FF}0-9!*\';:=+,.$\/%#\[\]\-\x{2013}_~@|&' . self::LATIN_ACCENTS . ']';
        $parens = '\((?:' . $pathChar . '+|(?:' . $pathChar . '*\(' . $pathChar . '+\)' . $pathChar . '*))\)';
        $pathEnd = '[+\-a-z\x{400}-\x{4FF}0-9=_#\/' . self::LATIN_ACCENTS . ']';
        $path = '(?:(?:' . $pathChar . '*(?:' . $parens . $pathChar . '*)*' . $pathEnd . '|(?:' . $parens . '))|(?:@' . $pathChar . '+\/))';
        self::$pattern = '/(?<before>(?:[^A-Za-z0-9@\x{FF20}$#\x{FF03}' . self::INVALID_CHARS . ']|[' . self::DIRECTIONAL_MARKS . ']|^))'
            . '(?<url>(?<protocol>https?:\/\/)?'
            . '(?<domain>(?:' . $subdomain . '){0,126}' . $domainName . $tld . ')'
            . '(?::[0-9]+)?'
            . '(?<path>\/' . $path . '*)?'
            . '(?:\?[a-z0-9!?*\'@();:&=+$\/%#\[\]\-_.,~|]*[a-z0-9\-_&=#\/])?)/iu';
        return self::$pattern;
    }

    private static function asciiDomain(): string
    {
        if (self::$asciiDomain === null) {
            self::$asciiDomain = '/(?:[\-a-z0-9' . self::LATIN_ACCENTS . ']++\.)+' . self::tldAlternation() . '/iu';
        }
        return self::$asciiDomain;
    }

    private static function tldAlternation(): string
    {
        return '(?:(?:' . self::trie(XTlds::GENERIC) . '(?=[^0-9a-zA-Z@+-]|$))'
            . '|(?:' . self::trie(XTlds::COUNTRY) . '(?=[^0-9a-zA-Z@+-]|$))'
            . '|(?:xn--[\-0-9a-z]+))';
    }

    /**
     * The names as one regular expression shaped like a trie, so a position
     * is checked against the list in a few steps instead of one name at a
     * time. A longer name is tried before a shorter name it starts with, as
     * in the reference's list, so the matches are the same.
     *
     * @param list<string> $names
     */
    private static function trie(array $names): string
    {
        $root = [];
        foreach ($names as $name) {
            $node = &$root;
            foreach (mb_str_split($name, 1, 'UTF-8') as $char) {
                $node[$char] ??= [];
                $node = &$node[$char];
            }
            $node[''] = [];
            unset($node);
        }
        return self::trieNode($root);
    }

    /**
     * @param array<string, mixed> $node
     */
    private static function trieNode(array $node): string
    {
        $alternatives = [];
        $terminal = false;
        foreach ($node as $char => $child) {
            if ($char === '') {
                $terminal = true;
                continue;
            }
            $alternatives[] = preg_quote((string) $char, '/') . (is_array($child) ? self::trieNode($child) : '');
        }
        if ($terminal) {
            $alternatives[] = '';
        }
        if (count($alternatives) === 1) {
            return $alternatives[0];
        }
        return '(?:' . implode('|', $alternatives) . ')';
    }

    /**
     * The reference's light IDNA check: a punycode domain must be ASCII,
     * every label must encode to 1 to 63 characters, and the link with its
     * scheme must fit in 4096 UTF-16 code units.
     */
    private static function isValid(string $url, string $protocol, string $domain): bool
    {
        if (strncmp($domain, 'xn--', 4) === 0 && preg_match(self::asciiDomain(), $domain) !== 1) {
            return false;
        }
        foreach (explode('.', $domain) as $label) {
            $length = self::punycodeLength($label);
            if ($length < 1 || $length > self::MAX_LABEL_LENGTH) {
                return false;
            }
        }
        $utf16 = intdiv(strlen((string) mb_convert_encoding($protocol . $url, 'UTF-16LE', 'UTF-8')), 2);
        return $utf16 <= self::MAX_URL_LENGTH;
    }

    /**
     * Length of a label once punycode encoded (RFC 3492), as the reference
     * computes it: the label is split on the IDNA full stops, each non-ASCII
     * part becomes "xn--" plus its encoding, and the parts are joined again.
     */
    private static function punycodeLength(string $label): int
    {
        $parts = preg_split('/[\x{3002}\x{FF0E}\x{FF61}]/u', $label);
        if ($parts === false) {
            return 0;
        }
        $length = count($parts) - 1;
        foreach ($parts as $part) {
            $length += preg_match('/[^\x00-\x7F]/', $part) === 1 ? 4 + strlen(self::punycode($part)) : strlen($part);
        }
        return $length;
    }

    /**
     * RFC 3492 punycode encoding of one label.
     */
    private static function punycode(string $input): string
    {
        $codePoints = [];
        foreach (mb_str_split($input, 1, 'UTF-8') as $char) {
            $codePoints[] = (int) mb_ord($char, 'UTF-8');
        }
        $output = '';
        foreach ($codePoints as $cp) {
            if ($cp < 0x80) {
                $output .= chr($cp);
            }
        }
        $basic = strlen($output);
        $handled = $basic;
        if ($basic > 0) {
            $output .= '-';
        }
        $n = 128;
        $delta = 0;
        $bias = 72;
        $total = count($codePoints);
        while ($handled < $total) {
            $m = PHP_INT_MAX;
            foreach ($codePoints as $cp) {
                if ($cp >= $n && $cp < $m) {
                    $m = $cp;
                }
            }
            $delta += ($m - $n) * ($handled + 1);
            $n = $m;
            foreach ($codePoints as $cp) {
                if ($cp < $n) {
                    $delta++;
                }
                if ($cp === $n) {
                    $q = $delta;
                    for ($k = 36;; $k += 36) {
                        $t = $k <= $bias ? 1 : ($k >= $bias + 26 ? 26 : $k - $bias);
                        if ($q < $t) {
                            break;
                        }
                        $output .= self::digit($t + ($q - $t) % (36 - $t));
                        $q = intdiv($q - $t, 36 - $t);
                    }
                    $output .= self::digit($q);
                    $bias = self::adapt($delta, $handled + 1, $handled === $basic);
                    $delta = 0;
                    $handled++;
                }
            }
            $delta++;
            $n++;
        }
        return $output;
    }

    private static function digit(int $d): string
    {
        return chr($d < 26 ? $d + 97 : $d + 22);
    }

    private static function adapt(int $delta, int $points, bool $first): int
    {
        $delta = $first ? intdiv($delta, 700) : intdiv($delta, 2);
        $delta += intdiv($delta, $points);
        $k = 0;
        while ($delta > 455) {
            $delta = intdiv($delta, 35);
            $k += 36;
        }
        return $k + intdiv(36 * $delta, $delta + 38);
    }
}
