# Data Formatter

## Choosing a formatter

The default formatter is `DebugBar\DataFormatter\HtmlDataFormatter`, which renders values as HTML using
Symfony's VarDumper. Scalar values are escaped, so the output is always safe HTML.

`DebugBar\DataFormatter\JsonDataFormatter` returns scalars as-is and complex values as a JSON dump tree
that is rendered (and escaped) by the widgets. Strings are always displayed as text.
You can change the formatter with `DataCollector::setDefaultDataFormatter()`:

```php
DebugBar\DataCollector\DataCollector::setDefaultDataFormatter(new DebugBar\DataFormatter\DataFormatter()); // Plain text
```

## HTML variable formatting

PHP Debug Bar integrates with Symfony's
[VarDumper](https://symfony.com/doc/current/components/var_dumper.html) component to provide
interactive HTML-based variable dumps. This is done by the
`DebugBar\DataFormatter\HtmlDataFormatter` class, which is the default formatter.

The formatter provides the inline assets of the HTML variable dumper. The `JavascriptRenderer`
includes the assets of each collector's formatter automatically, so make sure you properly render
[inline assets](rendering.md#assets) when rendering the debug bar.

Collectors inheriting from `DebugBar\DataCollector\DataCollector` use the formatter set with the
static `DataCollector::setDefaultDataFormatter()` function. This can be overridden on a per-collector
basis with the non-static `DataCollector::setDataFormatter()` function.
```php
use DebugBar\DataCollector\DataCollector;
use DebugBar\DataFormatter\HtmlDataFormatter;

// Modify default options used globally by all collectors
$formatter = new HtmlDataFormatter();
$formatter->mergeClonerOptions(array(
    'max_items' => 50,
));
DataCollector::setDefaultDataFormatter($formatter);

// Modify options for a specific collector
$formatter = new HtmlDataFormatter();
$formatter->mergeDumperOptions(array(
    'max_string' => 100,
));
$collector->setDataFormatter($formatter);
```

VarDumper has two key classes that are used by `HtmlDataFormatter`. The options can be set using
the `mergeClonerOptions`, `resetClonerOptions`, `mergeDumperOptions`, and `resetDumperOptions`
methods.

 - `VarCloner`: Cloners copy the contents of a variable into a serializable format. They are
   intended to run as fast as possible; advanced rendering/formatting is saved for the dumper.
   Classes known as casters control how particular data types are serialized; if no caster exists,
   then a generic serialization is done. You can specify custom casters using the
   `additional_casters` option; the default list of casters can be overridden with the `casters`
   option. Finally, the number of items, depth and maximum string length to clone can be controlled
   via the `max_items`, `min_depth`, `max_depth` and `max_string` options; consult the
   [VarDumper documentation](https://symfony.com/doc/current/components/var_dumper/advanced.html)
   for more information on these options, which have a considerable performance impact. The
   defaults are `max_items` 1000 and `max_string` 10000. The cloner options are available on all
   formatters.
 - `HtmlDumper`: Dumpers format cloned data for a particular destination, such as command-line or
   HTML. `HtmlDataFormatter` uses the `HtmlDumper`. Custom styles can be specified via the
   `styles` option, but this is not generally needed. You may also specify the `expanded_depth`,
   `max_string`, and `file_link_format` options. `expanded_depth` controls the tree depth that
   should be expanded by default upon initial rendering. `max_string` can be used to truncate
   strings beyond the initial truncation done by the cloner. `file_link_format` is a format string
   used to generate links to source code files.

A collector wishing to take advantage of this feature calls `formatVar()` on its formatter and
returns the result as part of the request dataset, together with a flag telling the widget whether
the value is HTML:
```php
public function collectVariable($v)
{
    $this->variable = $this->getDataFormatter()->formatVar($v);
}

public function collect()
{
    return array(
        'variable' => $this->variable,
        'is_html' => $this->isHtmlVarDumperUsed(),
    );
}
```

The widget may then render the HTML, and must fall back to text for the other formatters:
```js
const val = document.createElement('span');
if (value.is_html) {
    val.innerHTML = value.variable;
} else {
    val.textContent = value.variable;
}
otherElement.append(val);
```

## Text formatting

An instance of `DebugBar\DataFormatter\DataFormatterInterface` is used by collectors to
format variables, durations, byte sizes and class names.

`DebugBar\DataFormatter\DataFormatter` formats variables into a text-only format. Set it with
`DebugBar\DataCollector\DataCollector::setDefaultDataFormatter()` to use plain text instead of the
default HTML variable dumper.

You can use a custom formatter for each collector using `DataCollector::setDataFormatter()`.
