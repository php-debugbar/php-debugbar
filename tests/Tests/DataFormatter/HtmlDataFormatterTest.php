<?php

declare(strict_types=1);

namespace DebugBar\Tests\DataFormatter;

use DebugBar\DataFormatter\HtmlDataFormatter;
use DebugBar\Tests\DebugBarTestCase;

class HtmlDataFormatterTest extends DebugBarTestCase
{
    public const STYLE_STRING = 'SpecialStyleString';

    /** @var array<string, string> */
    private array $testStyles = [
        'default' => self::STYLE_STRING,
    ];

    public function testBasicFunctionality(): void
    {
        // Test that we can render a simple variable without dump headers
        $d = new HtmlDataFormatter();
        $d->mergeDumperOptions(['styles' => $this->testStyles]);
        $out = $d->formatVar('magic');

        $this->assertStringContainsString('magic', $out);
        $this->assertStringNotContainsString(self::STYLE_STRING, $out); // make sure there's no dump header
    }

    public function testScalarsAreEscaped(): void
    {
        $d = new HtmlDataFormatter();

        $this->assertSame('&lt;img src=x onerror=alert(1)&gt;', $d->formatVar('<img src=x onerror=alert(1)>'));
        $this->assertSame('&quot;a&quot; &amp; &#039;b&#039;', $d->formatVar('"a" & \'b\''));
        $this->assertSame('123', $d->formatVar(123));
        $this->assertSame('NULL', $d->formatVar(null));
    }

    public function testNestedStringsAreEscaped(): void
    {
        $d = new HtmlDataFormatter();
        $out = $d->formatVar(['<script>alert(1)</script>']);

        $this->assertStringNotContainsString('<script>', $out);
        $this->assertStringContainsString('&lt;script&gt;', $out);
    }

    public function testAssetProvider(): void
    {
        $d = new HtmlDataFormatter();
        $assets = $d->getAssets();
        $this->assertArrayHasKey('inline_css', $assets);
        $this->assertArrayHasKey('html_var_dumper', $assets['inline_css']);
        $this->assertArrayHasKey('inline_js', $assets);
        $this->assertArrayHasKey('html_var_dumper', $assets['inline_js']);
        $this->assertArrayNotHasKey('inline_head', $assets);

        // inline_js should contain Sfdump JS (not CSS)
        $js = $assets['inline_js']['html_var_dumper'];
        $this->assertStringNotContainsString('<style', $js);
        $this->assertStringNotContainsString('</style>', $js);
    }

    public function testBasicOptionOperations(): void
    {
        // Test basic get/merge/reset functionality for cloner
        $d = new HtmlDataFormatter();
        $options = $d->getClonerOptions();
        $this->assertEquals(['max_string' => 10000, 'max_items' => 1000], $options);

        $d->mergeClonerOptions([
            'max_items' => 5,
        ]);
        $d->mergeClonerOptions([
            'max_string' => 4,
        ]);
        $d->mergeClonerOptions([
            'max_items' => 3,
        ]);
        $options = $d->getClonerOptions();
        $this->assertEquals([
            'max_items' => 3,
            'max_string' => 4,
        ], $options);

        $d->resetClonerOptions([
            'min_depth' => 2,
        ]);
        $options = $d->getClonerOptions();
        $this->assertEquals([
            'min_depth' => 2,
            'max_string' => 10000,
            'max_items' => 1000,
        ], $options);

        // Test basic get/merge/reset functionality for dumper
        $options = $d->getDumperOptions();
        $this->assertArrayHasKey('styles', $options);
        $this->assertArrayHasKey('const', $options['styles']);
        $this->assertArrayHasKey('expanded_depth', $options);
        $this->assertEquals(1, $options['expanded_depth']);
        $this->assertCount(2, $options);

        $d->mergeDumperOptions([
            'styles' => $this->testStyles,
        ]);
        $d->mergeDumperOptions([
            'max_string' => 7,
        ]);
        $options = $d->getDumperOptions();
        $this->assertEquals([
            'max_string' => 7,
            'styles' => $this->testStyles,
            'expanded_depth' => 1,
        ], $options);

        $d->resetDumperOptions([
            'styles' => $this->testStyles,
        ]);
        $options = $d->getDumperOptions();
        $this->assertEquals([
            'styles' => $this->testStyles,
            'expanded_depth' => 1,
        ], $options);
    }

    public function testClonerOptions(): void
    {
        // Test the actual operation of the cloner options
        $d = new HtmlDataFormatter();

        // Test that the 'casters' option can remove default casters
        $testData = function (): void {};
        $d->resetClonerOptions();
        $this->assertStringContainsString('HtmlDataFormatterTest.php', $d->formatVar($testData));

        $d->resetClonerOptions([
            'casters' => [],
        ]);
        $this->assertStringNotContainsString('HtmlDataFormatterTest.php', $d->formatVar($testData));

        // Test that the 'additional_casters' option can add new casters
        $testData = function (): void {};
        $d->resetClonerOptions();
        $this->assertStringContainsString('HtmlDataFormatterTest.php', $d->formatVar($testData));

        $d->resetClonerOptions([
            'casters' => [],
            'additional_casters' => ['Closure' => 'Symfony\Component\VarDumper\Caster\ReflectionCaster::castClosure'],
        ]);
        $this->assertStringContainsString('HtmlDataFormatterTest.php', $d->formatVar($testData));

        // Test 'max_items'
        $testData = [['one', 'two', 'three', 'four', 'five']];
        $d->resetClonerOptions();
        $out = $d->formatVar($testData);
        foreach ($testData[0] as $search) {
            $this->assertStringContainsString($search, $out);
        }

        $d->resetClonerOptions([
            'max_items' => 3,
        ]);
        $out = $d->formatVar($testData);
        $this->assertStringContainsString('one', $out);
        $this->assertStringContainsString('two', $out);
        $this->assertStringContainsString('three', $out);
        $this->assertStringNotContainsString('four', $out);
        $this->assertStringNotContainsString('five', $out);

        // Test 'max_string'
        $testData = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $d->resetClonerOptions();
        $this->assertStringContainsString($testData, $d->formatVar($testData));

        $d->resetClonerOptions([
            'max_string' => 10,
        ]);
        $out = $d->formatVar($testData);
        $this->assertStringContainsString('ABCDEFGHIJ', $out);
        $this->assertStringNotContainsString('ABCDEFGHIJK', $out);

        $testData = ['one', 'two', 'three', 'four', 'five'];
        $d->resetClonerOptions([
            'max_items' => 3,
        ]);
        $out = $d->formatVar($testData);
        foreach ($testData as $search) {
            $this->assertStringContainsString($search, $out);
        }

        $d->resetClonerOptions([
            'min_depth' => 0,
            'max_items' => 3,
        ]);
        $out = $d->formatVar($testData);
        $this->assertStringContainsString('one', $out);
        $this->assertStringContainsString('two', $out);
        $this->assertStringContainsString('three', $out);
        $this->assertStringNotContainsString('four', $out);
        $this->assertStringNotContainsString('five', $out);

    }

    public function testDumperOptions(): void
    {
        // Test the actual operation of the dumper options
        $d = new HtmlDataFormatter();

        // Assets should return inline_js (not inline_head) with Sfdump JS
        $d->resetDumperOptions();
        $assets = $d->getAssets();
        $this->assertArrayHasKey('inline_js', $assets);
        $this->assertArrayHasKey('html_var_dumper', $assets['inline_js']);
        $this->assertNotEmpty($assets['inline_js']['html_var_dumper']);

        // Custom styles should still work — they affect the dumper used for per-dump rendering
        $d->resetDumperOptions(['styles' => $this->testStyles]);
        $assets = $d->getAssets();
        $this->assertArrayHasKey('inline_js', $assets);
        $this->assertArrayHasKey('html_var_dumper', $assets['inline_js']);
    }

    public function testInvalidUtf8ScalarIsNotDropped(): void
    {
        $d = new HtmlDataFormatter();

        $this->assertStringContainsString('binary', $d->formatVar("binary \xff\xfe data"));
        $this->assertNotSame('', $d->formatVar('a' . str_repeat('é', 5000) . 'zzzz'));
    }
}
