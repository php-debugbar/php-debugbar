
# Base collectors

Collectors provided in the `DebugBar\DataCollector` namespace.

## Messages

Provides a way to log messages (compatible with [PSR-3 logger](https://github.com/php-fig/fig-standards/blob/master/accepted/PSR-3-logger-interface.md)).
Complex variables are rendered with the collector's [data formatter](../docs/data-formatter.md), which
by default is the interactive HTML dumper.
```php
$debugbar->addCollector(new DebugBar\DataCollector\MessagesCollector());

$debugbar['messages']->info('hello world');
$complicated_variable = array(1, 2, array(3, 4));
$debugbar['messages']->addMessage($complicated_variable); // interactive HTML variable dumping
```

The PSR-3 methods (`info()`, `error()`, ...) only accept strings; use `addMessage()` to log any other value.

You can have multiple messages collector by naming them:
```php
$debugbar->addCollector(new MessagesCollector('io_ops'));
$debugbar['io_ops']->info('opening files');
```

You can aggregate messages collector into other to have a unified view:
```php
$debugbar['messages']->aggregate($debugbar['io_ops']);
```

If you don't want to create a standalone tab in the debug bar but still be able
to log messages from a different collector, you don't have to add the collector
to the debug bar:
```php
$debugbar['messages']->aggregate(new MessagesCollector('io_ops'));
```

## TimeData

Provides a way to log total execution time as well as taking "measures" (ie. measure the execution time of a particular operation).
```php
$debugbar->addCollector(new DebugBar\DataCollector\TimeDataCollector());

$debugbar['time']->startMeasure('longop', 'My long operation');
sleep(2);
$debugbar['time']->stopMeasure('longop');

$debugbar['time']->measure('My long operation', function() {
    sleep(2);
});
```

Displays the measures on a timeline. 

### Usage in other collectors

Collectors that use the 'HasTimeDataCollector' trait can use the TimeDataCollector to add their data to the timeline.

```php
// Setup
$collector->setTimeDataCollector($debugbar['time']);

// In the collector
$this->addTimeMeasure('My measure', $start);
```

## Exceptions

Display exceptions
```php
$debugbar->addCollector(new DebugBar\DataCollector\ExceptionsCollector());

try {
    throw new Exception('foobar');
} catch (Exception $e) {
    $debugbar['exceptions']->addThrowable($e);
}
```

## PDO

Logs SQL queries.
```php
$debugbar->addCollector(new DebugBar\DataCollector\PDO\PDOCollector($pdo));
```

You can even log queries from multiple `PDO` connections:
```php
$pdoCollector = new DebugBar\DataCollector\PDO\PDOCollector();
$pdoCollector->addConnection($pdoRead, 'read-db');
$pdoCollector->addConnection($pdoWrite, 'write-db');

$debugbar->addCollector($pdoCollector);
```
    
If you want to see your PDO requests in the TimeDataCollector, pass it to the PDOCollector with `setTimeDataCollector()`:
```php
$timeDataCollector = new DebugBar\DataCollector\TimeDataCollector();
$pdoCollector = new DebugBar\DataCollector\PDO\PDOCollector($pdo);
$pdoCollector->setTimeDataCollector($timeDataCollector);

$debugBar->addCollector($pdoCollector);
$debugBar->addCollector($timeDataCollector);
```

You can enable backtrace to show where the query is generated from, with the amount of frames to show as optional argument.
```php
$pdoCollector = new DebugBar\DataCollector\PDO\PDOCollector($pdo);
$pdoCollector->enableBacktrace(15);
```

By default, the PDO Collector replaces bindings in the queries. This can be disabled:

```php
$pdoCollector = new DebugBar\DataCollector\PDO\PDOCollector($pdo);
$pdoCollector->setRenderSqlWithParams(false);
```

## RequestData

Collects the data of PHP's global variables. The variables are rendered with the collector's
[data formatter](../docs/data-formatter.md).
```php
$requestDataCollector = new DebugBar\DataCollector\RequestDataCollector();
$debugbar->addCollector($requestDataCollector);
```

### Masking sensitive data
By default, the values of any keys with 'password', 'secret', 'token' or 'php-auth-pw' in their name are masked
(case-insensitive). Other keys, such as `api_key` or the session cookie, are shown as-is.
You can mask more keys by calling `addMaskedKeys()` with an array of names or `fnmatch()` patterns:

```php
$requestDataCollector = new DebugBar\DataCollector\RequestDataCollector();
$requestDataCollector->addMaskedKeys(['pass', 'api_key']);
$debugbar->addCollector($requestDataCollector);
```

### Showing the current URI indicator
The Request tab can also add a current URI indicator. This is disabled by default; you can enable it:

```php
$requestDataCollector = new DebugBar\DataCollector\RequestDataCollector();
$requestDataCollector->setShowUriIndicator(true);
```
## Http Requests

You can log incoming/outgoing requests with the `HttpCollector`. You have to collect the data yourself.

The details will be rendered in the details tab upon clicking on the request.

You can optionally add a TimeDataCollector to the DebugBar to see the time in your Timeline.

```php
$httpCollector = new DebugBar\DataCollector\HttpCollector();
$httpCollector->setTimeDataCollector($timeCollector); // Optional
$debugbar->addCollector($httpCollector);

$httpCollector->addRequest(
    'GET',
    'https://packagist.org/packages/php-debugbar/php-debugbar/stats.json',
    200,
    0.684,
    [
        'response' => $data,
        'headers' => [
            'Data' => 'Mon, 05 Jan 2026 21:07:36 GMT',
            'Content-Type' => 'application/json',
        ],
    ]
);

````
## Templates

The TemplateCollector can add rendered templates

```php
$templateCollector = new DebugBar\DataCollector\TemplateCollector();
$debugbar->addCollector($templateCollector);

$templateCollector->addTemplate('index.html.twig', ['items' => $items], 'twig', '/path/to/templates/index.html.twig');
```

The type and path may be `null`:

```php
$templateCollector->addTemplate('index.html.twig', ['items' => $items], null, null);
```

## Object Count

The ObjectCountCollector can count the number of objects for a given class.

```php
$classDemo = ['FirstClass', 'SecondClass', 'ThirdClass'];
$classEvent = ['Retrieved', 'Saved', 'Deleted'];
$debugbar->addCollector(new \DebugBar\DataCollector\ObjectCountCollector());
$debugbar['counter']->collectCountSummary(true);
$debugbar['counter']->setKeyMap($classEvent);
for ($i = 0; $i <= 20; $i++) {
    $debugbar['counter']->countClass($classDemo[rand(0, 2)], 1, $classEvent[rand(0, 2)]);
}
```

## Config

Used to display any key/value pairs array. The values are rendered with the collector's
[data formatter](../docs/data-formatter.md).
```php
$data = array('foo' => 'bar');
$configCollector = new DebugBar\DataCollector\ConfigCollector($data);
$debugbar->addCollector($configCollector);
```

You can provide a different name for this collector in the second argument of the constructor.

Sensitive values are masked the same way as in the RequestData collector. The masking is applied when the data
is set, so add extra keys before calling `setData()`:
```php
$configCollector = new DebugBar\DataCollector\ConfigCollector();
$configCollector->addMaskedKeys(['api_key']);
$configCollector->setData($data);
```

## AggregatedCollector

Aggregates multiple collectors. Do not provide any widgets, you have to add your own controls.
```php
$debugbar->addCollector(new DebugBar\DataCollector\AggregatedCollector('all_messages', 'messages', 'time'));
$debugbar['all_messages']->addCollector($debugbar['messages']);
$debugbar['all_messages']->addCollector(new DebugBar\DataCollector\MessagesCollector('mails'));
$debugbar['all_messages']['mails']->addMessage('sending mail');

$renderer = $debugbar->getJavascriptRenderer();
$renderer->addControl('all_messages', array(
    'widget' => 'PhpDebugBar.Widgets.MessagesWidget',
    'map' => 'all_messages',
    'default' => '[]',
));
```

## Others

Misc collectors which you can just register:

 - `MemoryCollector` (*memory*): Display memory usage
 - `PhpInfoCollector` (*php*): PHP version number
