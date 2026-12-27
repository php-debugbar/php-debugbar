<?php

declare(strict_types=1);

namespace DebugBar\DataFormatter;

#[\AllowDynamicProperties]
class QueryFormatter extends DataFormatter
{
    /**
     * Removes extra spaces at the beginning and end of the SQL query and its lines.
     *
     *
     */
    public function formatSql(string $sql): string
    {
        $sql = preg_replace("/\?(?=(?:[^'\\\']*'[^'\\']*')*[^'\\\']*$)(?:\?)/", '?', $sql) ?? $sql;
        return trim(preg_replace("/\s*\n\s*/", "\n", $sql) ?? $sql);
    }

    /**
     * Check bindings for illegal (non UTF-8) strings, like Binary data.
     *
     */
    public function checkBindings(array $bindings): array
    {
        foreach ($bindings as &$binding) {
            if (is_string($binding) && !mb_check_encoding($binding, 'UTF-8')) {
                $binding = '[BINARY DATA]';
            } elseif (is_array($binding)) {
                $binding = '[' . implode(',', $this->checkBindings($binding)) . ']';
            } elseif (is_resource($binding) || gettype($binding) === 'resource (closed)') {
                $binding = '[RESOURCE]';
            } elseif (is_object($binding)) {
                if ($binding instanceof \Closure) {
                    $binding = '[CLOSURE]';
                } else {
                    try {
                        $binding = json_encode(
                            $binding,
                            JSON_INVALID_UTF8_SUBSTITUTE
                            | JSON_UNESCAPED_UNICODE
                            | JSON_THROW_ON_ERROR
                        );
                    } catch (\JsonException $e) {
                        $binding = '[object ' . get_class($binding) . ']';
                    }
                }
            }
        }

        return $bindings;
    }

    /**
     * Format a source object.
     *
     * @param object|null $source If the backtrace is disabled, the $source will be null.
     *
     */
    public function formatSource(?object $source, bool $short = false): string
    {
        if (! is_object($source)) {
            return '';
        }

        $parts = [];

        if (!$short && isset($source->namespace) && $source->namespace) {
            $parts['namespace'] = $source->namespace . '::';
        }

        if (isset($source->name) && $source->name) {
            $parts['name'] = $short ? basename($source->name) : $source->name;
        } elseif (isset($source->file) && $source->file) {
            $parts['name'] = basename($source->file);
        } else {
            return '';
        }

        $parts['line'] = ':' . ($source->line ?? 1);

        return implode($parts);
    }

    /**
     * Returns the SQL string with any parameters used embedded
     *
     */
    public function formatSqlWithBindings(string $sql, array $bindings, ?\PDO $pdo = null): string
    {
        $positional = [];
        $named = [];
        foreach ($this->checkBindings($bindings) as $key => $binding) {
            if (is_string($key) && str_starts_with($key, ':')) {
                $key = substr($key, 1);
            }

            if ($binding === null) {
                $binding = 'NULL';
            } elseif (is_bool($binding)) {
                $binding = $binding ? 'TRUE' : 'FALSE';
            } elseif (! is_int($binding) && ! is_float($binding)) {
                $binding = $this->quoteBinding($binding, $pdo);
            }

            if (is_numeric($key)) {
                $positional[] = (string) $binding;
            } else {
                $named[$key] = (string) $binding;
            }
        }

        if (!$positional && !$named) {
            return $sql;
        }

        // Walk the query once: quoted strings and `??` are skipped, so only real
        // placeholders are substituted, and substituted values are never scanned again.
        $regex = "/'(?:[^'\\\\]++|\\\\.|'')*+'|\?{2,}|\?|:[A-Za-z0-9_]+/s";
        $index = 0;

        return preg_replace_callback($regex, function (array $match) use ($positional, $named, &$index): string {
            $token = $match[0];
            if ($token === '?') {
                return $positional[$index++] ?? $token;
            }
            if ($token[0] === ':') {
                return $named[substr($token, 1)] ?? $token;
            }

            return $token;
        }, $sql) ?? $sql;
    }

    protected function quoteBinding(string $binding, ?\PDO $pdo = null): string
    {
        try {
            if ($pdo instanceof \PDO) {
                return $pdo->quote($binding);
            }
        } catch (\PDOException $e) {

        }

        return $this->emulateQuote($binding);
    }

    protected function emulateQuote(string $value): string
    {
        $charMap = [
            "\\"   => "\\\\",
            "\x00" => "\\0",
            "\n"   => "\\n",
            "\r"   => "\\r",
            "'"    => "\\'",
            '"'    => '\\"',
            "\x1a" => "\\Z",
        ];

        return "'" . strtr($value, $charMap) . "'";
    }
}
