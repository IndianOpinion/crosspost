<?php

declare(strict_types=1);

namespace IndianOpinion\Crosspost\Tests\Text;

use IndianOpinion\Crosspost\Text\Graphemes;
use IndianOpinion\Crosspost\Text\XUrls;
use IndianOpinion\Crosspost\Text\XWeightedCount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Links as X detects them. Every expected count is the weighted length the
 * twitter-text 3.1.0 reference gives for the same string, except where a
 * case says the plugin deliberately counts more.
 */
final class XUrlsTest extends TestCase
{
    protected function tearDown(): void
    {
        Graphemes::forceFallback(null);
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function counts(): array
    {
        return [
            // Bare domains are links.
            'bare domain' => ['example.com', 23],
            'bare t.co link' => ['t.co/abc', 23],
            'www domain' => ['www.example.com', 23],
            'bare domain with path' => ['example.co.uk/path', 23],
            'bare domain with port' => ['example.com:8080', 28],
            'bare domain with query' => ['example.com?x=1', 27],
            'upper case domain' => ['X.COM', 23],
            'three bare domains' => ['a.com b.org c.in', 71],
            'full stop after a bare domain' => ['example.com.', 24],
            'brackets round a bare domain' => ['(example.com)', 25],
            'punycode domain' => ['xn--fsq.xn--p1ai', 23],
            'post with a bare domain' => ['Read more: news.example.org/2026/11/a-story/ #news', 40],
            // Not links.
            'unknown top-level domain' => ['foo.example', 11],
            'file name' => ['file.txt and main.php and v1.2.3', 32],
            'abbreviations' => ['e.g. i.e. Mr.Smith', 18],
            'email address' => ['user@example.com', 16],
            'hashtag' => ['#example.com', 12],
            'mention' => ['@example.com', 12],
            'cashtag' => ['$example.com', 12],
            'after a slash' => ['/example.com', 12],
            'after a hyphen' => ['-example.com', 12],
            'after an underscore' => ['_example.com', 12],
            'after a full stop' => ['.example.com', 12],
            'other scheme' => ['ftp://example.com', 17],
            'label longer than 63' => [str_repeat('a', 67) . '.com', 71],
            'scheme and label longer than 63' => ['https://' . str_repeat('a', 67) . '.com', 79],
            // A path stops at the first character outside the allowed set.
            'CJK path' => ['https://example.com/日本', 27],
            'CJK path, longer' => ['https://example.com/日本語のページ', 37],
            'CJK inside a path' => ['https://example.com/a日本b', 28],
            'CJK in a query' => ['https://example.com/path?q=日本', 27],
            'Devanagari path' => ['यहाँ देखें: https://hindi.example.in/समाचार/लेख', 45],
            'Latin accent in a path' => ['https://example.com/é', 23],
            'Latin accent after a bare domain' => ['example.com/ü', 23],
            'bracketed path' => ['https://en.wikipedia.org/wiki/Foo_(bar)', 23],
            'full stop after a path' => ['https://example.com/path.', 24],
            // A t.co link stops after its slug.
            't.co with a query' => ['https://t.co/abc?x=1', 23],
            't.co with a path' => ['https://t.co/abc/def', 27],
            't.co with a long slug' => ['https://t.co/' . str_repeat('abcdefghij', 5) . 'ab', 65],
            // Domains in other scripts.
            'CJK before a bare domain' => ['見て example.com を', 31],
            'CJK touching a bare domain' => ['見てexample.comを', 29],
            'Devanagari before a bare domain' => ['नमस्ते example.com देखें', 36],
            'Devanagari touching a bare domain' => ['नमस्तेexample.com', 29],
            'emoji touching a bare domain' => ["emoji\u{1F600}example.com", 30],
            'CJK domain with a scheme' => ['https://例え.jp/x', 23],
            'CJK domain without a scheme' => ['例え.jp', 7],
            'Devanagari domain with a scheme' => ['https://समाचार.भारत/x', 23],
            'Devanagari domain without a scheme' => ['समाचार.भारत', 11],
            'CJK top-level domain' => ['中文 新闻.中国 和 https://新闻.中国/页', 43],
            'Japanese post' => ['日本語のニュース https://www3.nhk.or.jp/news/ と example.jp', 67],
            // An http or https link X does not detect counts as written, and
            // never less than 23 (the reference gives 19, 16, 17 and 22).
            'short link on an unknown top-level domain' => ['https://foo.example', 23],
            'local host' => ['http://localhost', 23],
            'two short links on unknown top-level domains' => ['https://a.example https://b.example/path', 47],
            'long link on an unknown top-level domain' => ['https://news.example/a/very/long/path/that/goes/on/and/on?x=1', 61],
        ];
    }

    #[DataProvider('counts')]
    public function testCountMatchesX(string $text, int $expected): void
    {
        self::assertSame($expected, XWeightedCount::count($text));
    }

    #[DataProvider('counts')]
    public function testCountMatchesXWithoutIntl(string $text, int $expected): void
    {
        Graphemes::forceFallback(true);
        self::assertSame($expected, XWeightedCount::count($text));
    }

    public function testFindReturnsTheLinksAndTheirOffsets(): void
    {
        $text = '見てexample.comを https://example.com/日本 t.co/abc/def';
        $links = XUrls::find($text);
        self::assertSame(['example.com', 'https://example.com/', 't.co/abc/def'], array_column($links, 'url'));
        foreach ($links as $link) {
            self::assertSame($link['url'], substr($text, $link['start'], $link['end'] - $link['start']));
        }
    }

    public function testPostOverTheLimitOnlyWithBareDomainIsCaught(): void
    {
        // 258 characters of text, a space and a bare domain: X counts 282.
        $text = str_repeat('a', 258) . ' example.com';
        self::assertSame(282, XWeightedCount::count($text));
    }

    public function testLongRunsOfLabelsStayFast(): void
    {
        self::assertSame(5000, XWeightedCount::count(str_repeat('a.', 2500)));
        self::assertSame(5004, XWeightedCount::count(str_repeat('a-', 2500) . '.com'));
        self::assertSame(23 * 1000 + 1000, XWeightedCount::count(str_repeat('example.com ', 1000)));
    }
}
