<?php

declare(strict_types=1);

namespace DebugBar\Tests\DataCollector\PDO;

use DebugBar\DataCollector\PDO\PDOCollector;
use DebugBar\DataCollector\PDO\TraceablePDO;
use DebugBar\DataCollector\PDO\TraceablePDOStatement;
use DebugBar\DataFormatter\DataFormatter;
use DebugBar\Tests\DebugBarTestCase;

class PDOCollectorTest extends DebugBarTestCase
{
    public function setUp(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required.');
        }
    }

    public function testCollectsConnectionsAddedWithoutAName(): void
    {
        $first = new \PDO('sqlite::memory:');
        $second = new \PDO('sqlite::memory:');

        $collector = new PDOCollector();
        $collector->setDataFormatter(new DataFormatter());
        $collector->addConnection($first);
        $collector->addConnection($second);

        $connections = $collector->getConnections();
        $this->assertCount(2, $connections);

        $connections[array_key_first($connections)]->exec('SELECT 1');
        $connections[array_key_last($connections)]->exec('SELECT 2');

        $data = $collector->collect();

        $this->assertSame(2, $data['nb_statements']);
        $this->assertNotSame($data['statements'][0]['connection'], $data['statements'][1]['connection']);
    }

    public function testGroupsExecutionsOfTheSamePreparedStatement(): void
    {
        $pdo = new TraceablePDO(new \PDO('sqlite::memory:'));

        $first = $pdo->prepare('SELECT ?');
        $this->assertInstanceOf(TraceablePDOStatement::class, $first);
        $first->execute([1]);
        $first->execute([2]);
        $second = $pdo->prepare('SELECT ?');
        $this->assertInstanceOf(TraceablePDOStatement::class, $second);
        $second->execute([3]);

        $statements = $pdo->getExecutedStatements();

        $this->assertCount(3, $statements);
        $this->assertTrue($statements[0]->isPrepared());
        $this->assertSame($statements[0]->getPreparedId(), $statements[1]->getPreparedId());
        $this->assertNotSame($statements[0]->getPreparedId(), $statements[2]->getPreparedId());
    }

    public function testBoundVariablesAreReadWhenTheStatementIsExecuted(): void
    {
        $pdo = new TraceablePDO(new \PDO('sqlite::memory:'));

        $statement = $pdo->prepare('SELECT :name, :city');
        $this->assertInstanceOf(TraceablePDOStatement::class, $statement);
        $statement->bindParam(':name', $name);
        $statement->bindParam(':city', $city);

        $name = 'John';
        $city = "\xff\xfe";
        $statement->execute();
        $this->assertSame(['John', "\xff\xfe"], $statement->fetch(\PDO::FETCH_NUM));

        $name = 'Mary';
        $statement->execute();
        $this->assertSame(['Mary', "\xff\xfe"], $statement->fetch(\PDO::FETCH_NUM));

        $statements = $pdo->getExecutedStatements();

        $this->assertSame([':name' => 'John', ':city' => '[BINARY DATA]'], $statements[0]->getParameters());
        $this->assertSame([':name' => 'Mary', ':city' => '[BINARY DATA]'], $statements[1]->getParameters());
    }

    public function testBindValueReplacesABoundVariable(): void
    {
        $pdo = new TraceablePDO(new \PDO('sqlite::memory:'));

        $statement = $pdo->prepare('SELECT ?, ?');
        $this->assertInstanceOf(TraceablePDOStatement::class, $statement);
        $name = 'John';
        $statement->bindParam(1, $name);
        $statement->bindValue(2, 'x');
        $statement->bindValue(1, 'Mary');
        $statement->execute();

        $this->assertSame('John', $name);
        $this->assertSame([1 => 'Mary', 2 => 'x'], $pdo->getExecutedStatements()[0]->getParameters());
    }

    public function testInputParametersReplaceEarlierBindings(): void
    {
        $pdo = new TraceablePDO(new \PDO('sqlite::memory:'));

        $statement = $pdo->prepare('SELECT :city');
        $this->assertInstanceOf(TraceablePDOStatement::class, $statement);
        $city = 'Madrid';
        $statement->bindParam(':city', $city);
        $statement->execute();
        $this->assertSame('Madrid', $statement->fetchColumn());

        $statement->execute(['city' => 'Sevilla']);
        $this->assertSame('Sevilla', $statement->fetchColumn());

        $city = 'Valencia';
        $statement->execute();
        $this->assertSame('Sevilla', $statement->fetchColumn());

        $statement->bindValue(':city', 'Bilbao');
        $statement->execute();
        $this->assertSame('Bilbao', $statement->fetchColumn());

        $statements = $pdo->getExecutedStatements();
        $this->assertSame([':city' => 'Madrid'], $statements[0]->getParameters());
        $this->assertSame(['city' => 'Sevilla'], $statements[1]->getParameters());
        $this->assertSame([':city' => 'Sevilla'], $statements[2]->getParameters());
        $this->assertSame([':city' => 'Bilbao'], $statements[3]->getParameters());
    }

    public function testNamesWithAndWithoutTheColonAreTheSameParameter(): void
    {
        $pdo = new TraceablePDO(new \PDO('sqlite::memory:'));

        $statement = $pdo->prepare('SELECT :city');
        $this->assertInstanceOf(TraceablePDOStatement::class, $statement);
        $city = 'Vigo';
        $statement->bindParam('city', $city);
        $statement->execute();
        $this->assertSame('Vigo', $statement->fetchColumn());

        $statement->bindValue(':city', 'Bilbao');
        $statement->execute();
        $this->assertSame('Bilbao', $statement->fetchColumn());

        $statement->bindValue('city', 'Madrid');
        $statement->execute();
        $this->assertSame('Madrid', $statement->fetchColumn());

        $statements = $pdo->getExecutedStatements();
        $this->assertSame([':city' => 'Vigo'], $statements[0]->getParameters());
        $this->assertSame([':city' => 'Bilbao'], $statements[1]->getParameters());
        $this->assertSame([':city' => 'Madrid'], $statements[2]->getParameters());
    }

    public function testPositionalInputParametersAreKeptForTheNextExecution(): void
    {
        $pdo = new TraceablePDO(new \PDO('sqlite::memory:'));

        $statement = $pdo->prepare('SELECT ?, ?');
        $this->assertInstanceOf(TraceablePDOStatement::class, $statement);
        $statement->bindValue(1, 'a');
        $statement->bindValue(2, 'b');
        $statement->execute(['c', 'd']);
        $this->assertSame(['c', 'd'], $statement->fetch(\PDO::FETCH_NUM));

        $statement->bindValue(1, 'e');
        $statement->execute();
        $this->assertSame(['e', 'd'], $statement->fetch(\PDO::FETCH_NUM));

        $statements = $pdo->getExecutedStatements();
        $this->assertSame(['c', 'd'], $statements[0]->getParameters());
        $this->assertSame([1 => 'e', 2 => 'd'], $statements[1]->getParameters());
    }

    public function testDebugBarResetClearsExecutedStatements(): void
    {
        $collector = new PDOCollector(new \PDO('sqlite::memory:'));
        $collector->setDataFormatter(new DataFormatter());

        $debugbar = new \DebugBar\DebugBar();
        $debugbar->addCollector($collector);

        $pdo = $collector->getConnections()['default'];
        $pdo->exec('SELECT 1');
        $this->assertSame(1, $collector->collect()['nb_statements']);

        $debugbar->reset();
        $pdo->exec('SELECT 2');

        $this->assertSame(1, $collector->collect()['nb_statements']);
    }

    public function testFailedExecInSilentModeIsTracedAndReturnsFalse(): void
    {
        $native = new \PDO('sqlite::memory:');
        $native->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT);
        $pdo = new TraceablePDO($native);

        $this->assertFalse($pdo->exec('INSERT INTO missing_table VALUES (1)'));

        $statements = $pdo->getExecutedStatements();
        $this->assertCount(1, $statements);
        $this->assertFalse($statements[0]->isSuccess());
    }

    public function testBacktraceStartsOutsideTheCollector(): void
    {
        $pdo = new TraceablePDO(new \PDO('sqlite::memory:'));
        $pdo->enableBacktrace(5);
        $pdo->exec('SELECT 1');

        $backtrace = $pdo->getExecutedStatements()[0]->getBacktrace();

        $this->assertNotEmpty($backtrace);
        $this->assertSame(__FILE__, reset($backtrace)['file']);
    }
}
