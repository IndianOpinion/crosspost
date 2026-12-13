<?php

declare(strict_types=1);

namespace IndianOpinion\Crosspost\Tests\Feature;

use IndianOpinion\Crosspost\Admin\SettingsPage;
use IndianOpinion\Crosspost\Admin\ToolsPage;
use IndianOpinion\Crosspost\Network;
use IndianOpinion\Crosspost\Tests\TestCase;

/**
 * Issue #19: every visible form field on the admin screens has an
 * accessible name.
 */
final class AdminLabelsTest extends TestCase
{
    /**
     * @return iterable<string, array{0: callable(): void}>
     */
    public static function screens(): iterable
    {
        yield 'settings: general' => [static function (): void {
            $_GET = ['tab' => 'general'];
            SettingsPage::render();
        }];
        foreach (Network::ALL as $network) {
            yield 'settings: ' . $network => [static function () use ($network): void {
                $_GET = ['tab' => $network];
                SettingsPage::render();
            }];
        }
        yield 'tools' => [static function (): void {
            $_GET = [];
            ToolsPage::render();
        }];
    }

    /**
     * @param callable(): void $render
     * @dataProvider screens
     */
    public function testEveryFieldHasALabel(callable $render): void
    {
        ob_start();
        try {
            $render();
        } finally {
            $html = (string) ob_get_clean();
        }

        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($doc);

        $ids = [];
        foreach ($xpath->query('//*[@id]') ?: [] as $node) {
            \assert($node instanceof \DOMElement);
            $ids[] = $node->getAttribute('id');
        }
        self::assertSame(array_values(array_unique($ids)), $ids, 'element ids are unique');

        $fields = 0;
        $unlabelled = [];
        foreach ($xpath->query('//input | //select | //textarea') ?: [] as $field) {
            \assert($field instanceof \DOMElement);
            if (in_array($field->getAttribute('type'), ['hidden', 'submit', 'button'], true)) {
                continue;
            }
            $fields++;
            $id = $field->getAttribute('id');
            $named = $field->getAttribute('aria-label') !== ''
                || $field->getAttribute('aria-labelledby') !== ''
                || ($id !== '' && ($xpath->query('//label[@for="' . $id . '"]')?->length ?? 0) > 0)
                || ($xpath->query('ancestor::label', $field)?->length ?? 0) > 0;
            if (!$named) {
                $unlabelled[] = $field->getAttribute('name');
            }
        }
        self::assertGreaterThan(0, $fields);
        self::assertSame([], $unlabelled);
    }
}
