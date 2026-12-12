<?php

declare(strict_types=1);

namespace DebugBar\Tests\DataCollector;

use DebugBar\DataCollector\ObjectCountCollector;
use DebugBar\Tests\DebugBarTestCase;

class ObjectCountCollectorTest extends DebugBarTestCase
{
    public function testResetClearsTheSummary(): void
    {
        $collector = new ObjectCountCollector();
        $collector->collectCountSummary();

        $collector->countClass(self::class, 3, 'retrieved');
        $this->assertEquals(['retrieved' => 3], $collector->collect()['badges']);

        $collector->reset();
        $this->assertEquals([], $collector->collect()['badges']);

        $collector->countClass(self::class, 2, 'retrieved');
        $data = $collector->collect();
        $this->assertEquals(2, $data['count']);
        $this->assertEquals(['retrieved' => 2], $data['badges']);
    }
}
