<?php

declare(strict_types=1);

namespace IndianOpinion\Crosspost\Tests\Text;

use IndianOpinion\Crosspost\Adapter\BlueskyAdapter;
use IndianOpinion\Crosspost\Adapter\MastodonAdapter;
use IndianOpinion\Crosspost\Adapter\ThreadsAdapter;
use IndianOpinion\Crosspost\Adapter\XAdapter;
use IndianOpinion\Crosspost\Tests\Support\FakeHttp;
use IndianOpinion\Crosspost\Tests\TestCase;
use IndianOpinion\Crosspost\Text\Graphemes;
use IndianOpinion\Crosspost\Text\XWeightedCount;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Case 50, acceptance test 44: each network's own counting rule.
 */
final class CountingTest extends TestCase
{
    /**
     * Fixtures for the published X counting rules. If X changes its rules,
     * these are the cases to update first.
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function xFixtures(): array
    {
        return [
            'ascii' => ['Hello world', 11],
            'link counts 23' => ['Read https://news.example/a/very/long/path/that/goes/on/and/on?x=1', 5 + 23],
            'two links' => ['https://a.example https://b.example/path', 23 + 1 + 23],
            'CJK counts 2' => ['日本語', 6],
            'Devanagari counts 1' => ['नमस्ते', 6],
            'emoji counts 2' => ['🇮🇳', 2],
            'emoji with modifier counts 2' => ['👍🏽', 2],
            'family sequence counts 2' => ['👨‍👩‍👧', 2],
            'mixed' => ['日本 news https://x.example 👍', 4 + 6 + 23 + 1 + 2],
            'smart quotes are light' => ["\u{201C}quoted\u{201D}", 8],
            // Cases from the twitter-text conformance suite (validate.yml,
            // WeightedTweetsWithDiscountedEmojiCounterTest).
            'conformance: leading latin character' => ["1\u{20E3}", 2],
            'conformance: mixed' => ["H\u{1F431}\u{263A}\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}\u{200D}\u{1F466}", 7],
            'conformance: emoji in the BMP' => ["\u{1F637}\u{1F47E}\u{1F621}\u{1F525}\u{1F4A9}", 10],
            'conformance: skin tone and ZWJ' => ["\u{1F64B}\u{1F3FD}\u{1F468}\u{200D}\u{1F3A4}", 4],
            'conformance: Unicode 10 emoji' => ["Unicode 10.0 emoji: \u{1F92A}; \u{1F9D5}; \u{1F9D5}\u{1F3FE}; \u{1F3F4}\u{E0067}\u{E0062}\u{E0065}\u{E006E}\u{E0067}\u{E007F}", 34],
            'conformance: Unicode 9 emoji' => ["Unicode 9.0 emoji: \u{1F920}; \u{1F483}; \u{1F483}\u{1F3FE}", 29],
        ] + self::sequenceFixtures();
    }

    /**
     * Keycap and presentation-selector (U+FE0F) sequences, each one grapheme
     * or a few separated by text. Expected values match the twitter-text
     * reference implementation.
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function sequenceFixtures(): array
    {
        return [
            'keycap digit counts 2' => ["1\u{FE0F}\u{20E3}", 2],
            'keycap hash counts 2' => ["#\u{FE0F}\u{20E3}", 2],
            'keycap asterisk counts 2' => ["*\u{FE0F}\u{20E3}", 2],
            'keycap without selector counts 2' => ["1\u{20E3}", 2],
            'keycap list' => ["1\u{FE0F}\u{20E3} 2\u{FE0F}\u{20E3} 3\u{FE0F}\u{20E3}", 8],
            'copyright emoji counts 2' => ["\u{00A9}\u{FE0F}", 2],
            'registered emoji counts 2' => ["\u{00AE}\u{FE0F}", 2],
            'trade mark emoji counts 2' => ["\u{2122}\u{FE0F}", 2],
            'double exclamation emoji counts 2' => ["\u{203C}\u{FE0F}", 2],
            'bare copyright is text, counts 1' => ["\u{00A9}", 1],
            'digit with selector but no keycap is not emoji' => ["1\u{FE0F}", 3],
            'text presentation selector is not emoji' => ["\u{2764}\u{FE0E}", 4],
            'combining accent after emoji counts on its own' => ["\u{1F44D}\u{0301}", 3],
            'flag in a ZWJ sequence with selector counts 2' => ["\u{1F3F3}\u{FE0F}\u{200D}\u{1F308}", 2],
            'numbered list post' => ["Top 3: 1\u{FE0F}\u{20E3} Delhi 2\u{FE0F}\u{20E3} Mumbai 3\u{FE0F}\u{20E3} Pune", 33],
        ];
    }

    #[DataProvider('sequenceFixtures')]
    public function testXWeightedCountWithoutIntl(string $text, int $expected): void
    {
        Graphemes::forceFallback(true);
        self::assertSame($expected, XWeightedCount::count($text));
    }

    public function testXAdapterFitsOneHundredAndFortyKeycaps(): void
    {
        $x = new XAdapter($this->app->http, $this->clock, $this->clock);
        self::assertSame(280, $x->count(str_repeat("1\u{FE0F}\u{20E3}", 140)));
    }

    #[DataProvider('xFixtures')]
    public function testXWeightedCount(string $text, int $expected): void
    {
        self::assertSame($expected, XWeightedCount::count($text));
    }

    public function testXLimitIs280(): void
    {
        $x = new XAdapter($this->app->http, $this->clock, $this->clock);
        self::assertSame(280, $x->limits()->textLimit);
        self::assertSame(280, $x->count(str_repeat('a', 280)));
        self::assertSame(280, $x->count(str_repeat('日', 140)));
    }

    public function testThreadsCountsCharactersUpTo500(): void
    {
        $threads = new ThreadsAdapter($this->app->http, $this->clock, $this->clock);
        self::assertSame(500, $threads->limits()->textLimit);
        self::assertSame(500, $threads->count(str_repeat('ab', 250)));
        self::assertSame(3, $threads->count('é日a'));
    }

    public function testBlueskyCountsGraphemesWithEmojiAndConjuncts(): void
    {
        $bsky = new BlueskyAdapter($this->app->http, $this->clock, $this->clock);
        self::assertSame(300, $bsky->limits()->textLimit);
        // क्ष is one conjunct cluster; the family emoji is one cluster.
        self::assertSame(1, $bsky->count('क्ष'));
        self::assertSame(1, $bsky->count('👨‍👩‍👧'));
        self::assertSame(3, $bsky->count('a🇮🇳b'));
        self::assertSame(300, $bsky->count(str_repeat('👍🏽', 300)));
    }

    public function testGraphemeFallbackMatchesIntl(): void
    {
        $samples = ['क्षत्रिय', '👨‍👩‍👧 family', 'a🇮🇳b', 'plain'];
        $intl = array_map([Graphemes::class, 'count'], $samples);
        Graphemes::forceFallback(true);
        self::assertFalse(Graphemes::usingIntl());
        self::assertSame($intl, array_map([Graphemes::class, 'count'], $samples));
    }

    /**
     * Adjacent emoji next to Latin, Devanagari and CJK text: text, grapheme
     * clusters (Bluesky), X weighted count. Expected values are ICU's
     * clusters and the twitter-text 3.1.0 count; the PCRE fallback must give
     * the same.
     *
     * @return array<string, array{0: string, 1: int, 2: int}>
     */
    public static function adjacentEmoji(): array
    {
        return [
            'three emoji' => ["\u{1F637}\u{1F47E}\u{1F621}", 3, 6],
            'five emoji' => ["\u{1F637}\u{1F47E}\u{1F621}\u{1F525}\u{1F4A9}", 5, 10],
            'emoji with skin tones' => ["\u{1F44D}\u{1F3FD}\u{1F44D}\u{1F3FD}", 2, 4],
            'emoji with U+FE0F' => ["\u{2764}\u{FE0F}\u{2764}\u{FE0F}", 2, 4],
            'ZWJ families side by side' => ["\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}", 2, 4],
            'flag then emoji' => ["\u{1F1EE}\u{1F1F3}\u{1F525}\u{1F525}", 3, 6],
            'Latin' => ["Rain\u{1F327}\u{FE0F}\u{2614}\u{1F302} today", 13, 16],
            'Devanagari' => ["\u{0915}\u{094D}\u{0937}\u{0924}\u{094D}\u{0930}\u{093F}\u{092F}\u{1F525}\u{1F525}", 5, 12],
            'CJK' => ["\u{65E5}\u{672C}\u{1F38C}\u{1F5FE}\u{8A9E}", 5, 10],
        ];
    }

    #[DataProvider('adjacentEmoji')]
    public function testAdjacentEmojiWithIntl(string $text, int $graphemes, int $x): void
    {
        if (!Graphemes::usingIntl()) {
            self::markTestSkipped('The intl extension is not loaded.');
        }
        self::assertSame($graphemes, Graphemes::count($text));
        self::assertSame($x, XWeightedCount::count($text));
    }

    #[DataProvider('adjacentEmoji')]
    public function testAdjacentEmojiWithoutIntl(string $text, int $graphemes, int $x): void
    {
        Graphemes::forceFallback(true);
        self::assertFalse(Graphemes::usingIntl());
        self::assertSame($graphemes, Graphemes::count($text));
        self::assertSame($x, XWeightedCount::count($text));
    }

    public function testMastodonCountsLinksAs23AndReadsTheInstanceLimit(): void
    {
        $this->http->on('GET', '#social\.example/api/v2/instance$#', FakeHttp::json(200, [
            'configuration' => [
                'statuses' => ['max_characters' => 1000, 'characters_reserved_per_url' => 23],
                'media_attachments' => ['image_size_limit' => 8388608, 'description_limit' => 1500],
            ],
        ]));
        $masto = new MastodonAdapter($this->app->http, $this->clock, $this->clock, self::publicUrl());
        self::assertSame(500, $masto->limits()->textLimit, 'Default before the instance says otherwise.');
        $creds = new \IndianOpinion\Crosspost\Value\Credentials('mastodon', ['instance' => 'https://social.example', 'access_token' => 'MASTO6secret2token3value']);
        self::assertNull($masto->refresh($creds));
        self::assertSame(1000, $masto->limits()->textLimit);
        self::assertSame(8388608, $masto->limits()->maxBytes);
        $long = 'https://news.example/' . str_repeat('x', 200);
        self::assertSame(5 + 23, $masto->count('Read ' . $long));
        // Cached for a day: no second request.
        $masto->refresh($creds);
        self::assertCount(1, FakeHttp::requests('#instance#'));
    }
}
