<?php

declare(strict_types=1);

namespace DebugBar\Tests\DataCollector;

use DebugBar\DataCollector\LocalizationCollector;
use DebugBar\Tests\DebugBarTestCase;

class LocalizationCollectorTest extends DebugBarTestCase
{
    public function testCollectReturnsTheCurrentLocale(): void
    {
        if (!\function_exists('textdomain')) {
            $this->markTestSkipped('The gettext extension is required.');
        }

        $before = setlocale(LC_ALL, '0');
        $data = (new LocalizationCollector())->collect();

        $this->assertSame($before, $data['locale']);
        $this->assertSame($before, setlocale(LC_ALL, '0'));
        $this->assertIsString($data['domain']);
    }
}
