<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent\Schema;

/**
 * Parses SQL schema dump files (from `php artisan schema:dump`) and raw SQL of migrations,
 * and populates SchemaAggregator with discovered tables and columns.
 *
 * Supports MySQL (mysqldump), PostgreSQL (pg_dump), and SQLite (sqlite3 .schema) output formats.
 * SQL schema dumps represent the base state from squashed migrations —
 * they are parsed before PHP migration files so that subsequent migrations
 * can alter the base schema.
 *
 * @internal
 */
final class SqlSchemaParser
{
    /**
     * Table identity survives renames but not CREATE TABLE overwrites.
     *
     * @var \WeakMap<SchemaTable, array<array-key, true>>
     */
    private \WeakMap $primaryKeys;

    private const MYSQL = 0;
    private const POSTGRES = 1;
    private const MYSQL_NO_BACKSLASH_ESCAPES = 2;
    private const MYSQL_ANSI_QUOTES = 4;

    /** @psalm-mutation-free */
    public function __construct()
    {
        /** @var \WeakMap<SchemaTable, array<array-key, true>> $primaryKeys */
        $primaryKeys = new \WeakMap();
        $this->primaryKeys = $primaryKeys;
    }

    /**
     * SQL keywords that begin non-column lines inside CREATE TABLE blocks.
     * Used to distinguish column definitions from constraints and indexes.
     *
     * @var list<string>
     */
    private const NON_COLUMN_KEYWORDS = [
        'PRIMARY',
        'CONSTRAINT',
        'UNIQUE',
        'CHECK',
        'FOREIGN',
    ];

    /**
     * Keywords that start an index/exclusion constraint but can also be an unquoted column name:
     * PostgreSQL does not reserve KEY, INDEX and EXCLUDE, so pg_dump leaves such columns unquoted.
     * The line is a constraint when the rest is `[name] [USING method] (` and the parenthesis does
     * not open a numeric type modifier (as in `key varchar(255)`).
     *
     * @var list<string>
     */
    private const AMBIGUOUS_KEYWORDS = ['KEY', 'INDEX', 'EXCLUDE'];

    /**
     * Backticked or double-quoted (doubled quote escapes) or bare identifier. No `.`, so a
     * schema-qualified type such as `public.geometry(Point,4326)` stays a column type.
     */
    private const IDENTIFIER = '`(?:[^`]++|``)*+`|"(?:[^"]++|"")*+"|[\w$\x80-\xff]+';

    private const INDEX_DEFINITION_TAIL = '/^(?:(?:' . self::IDENTIFIER . ')\s*)?(?:USING\s+(?:' . self::IDENTIFIER . ')\s*)?\((?!\s*\d+\s*[,)])/i';

    private const QUALIFIED_NAME = '(?:(?:' . self::IDENTIFIER . ')\s*\.\s*)*(' . self::IDENTIFIER . ')';
    private const PRIMARY_KEY = '/^(?:CONSTRAINT\s+(?:' . self::IDENTIFIER . ')\s+)?PRIMARY\s+KEY\s*(?:USING\s+\w+\s*)?\(/i';

    public function addToAggregator(string $sql, SchemaAggregator $aggregator): void
    {
        foreach (self::statements($sql) as [$statement, $dialect]) {
            // `CREATE TABLE copy (LIKE original)` declares no columns of its own.
            if (\preg_match('/^\s*CREATE\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?' . self::QUALIFIED_NAME . '\s*\((?!\s*LIKE\b)/i', $statement, $match)) {
                $body = self::extractParenBody($statement, \strlen($match[0]), $dialect);
                $name = $this->normalizeIdentifier($match[2], $dialect);
                if ($body === null || ($match[1] !== '' && self::existingName($aggregator->tables, $name, $dialect) !== null)) {
                    continue;
                }

                $table = new SchemaTable();
                $keys = [];
                $definitions = self::splitColumnDefinitions($body, $dialect);
                foreach ($definitions as $definition) {
                    $this->addColumn($table, $keys, $definition, $dialect);
                }
                foreach ($definitions as $definition) {
                    $this->addPrimaryKey($table, $keys, $definition, $dialect);
                }

                $aggregator->setTable($name, $table);
                $this->primaryKeys[$table] = $keys;
            } elseif (\preg_match('/^\s*ALTER\s+TABLE\s+(?:IF\s+EXISTS\s+)?(?:ONLY\s+)?' . self::QUALIFIED_NAME . '\s*\*?\s+(.+)$/isD', $statement, $match)) {
                $name = self::existingName($aggregator->tables, $this->normalizeIdentifier($match[1], $dialect), $dialect);
                if ($name !== null) {
                    $this->alterTable($aggregator, $name, $aggregator->tables[$name], $match[2], $dialect);
                }
            }
        }
    }

    /**
     * @return \Generator<int, array{string, int}>
     * @psalm-external-mutation-free
     */
    private static function statements(string $sql): \Generator
    {
        $postgres = \preg_match('/^-- PostgreSQL database dump\r?$/m', $sql) === 1;
        $dialect = $postgres ? self::POSTGRES : self::MYSQL;
        $savedModes = [];
        $delimiter = ';';
        $statement = '';
        $start = 0;
        $executable = false;
        $length = \strlen($sql);
        // Newer pg_dump versions bracket SQL with client-side commands, not SQL statements.
        $directive = $postgres ? '\\\\(?:un)?restrict[ \t]+\S+' : 'DELIMITER[ \t]+(\S+)';
        $dashComment = $postgres ? '/\G--/' : '/\G--(?=\s|\z)/';

        for ($i = 0; $i < $length;) {
            $char = $sql[$i];
            if ($char === $delimiter[0] && \substr_compare($sql, $delimiter, $i, \strlen($delimiter)) === 0) {
                $statement .= \substr($sql, $start, $i - $start);
                yield [$statement, $dialect];
                $i += \strlen($delimiter);

                if ($postgres && self::isCopyFromStdin($statement)) {
                    $i = \preg_match('/^\\\\\.(?:\r?\n|\z)/m', $sql, $match, \PREG_OFFSET_CAPTURE, $i)
                        ? $match[0][1] + \strlen($match[0][0])
                        : $length;
                } elseif (!$postgres && \preg_match('/^\s*SET\b\s*(\S.*)$/isD', $statement, $match)) {
                    $dialect = self::mysqlMode($match[1], $dialect, $savedModes);
                }

                $start = $i;
                $statement = '';
                continue;
            }

            if (
                ($i === 0 || $sql[$i - 1] === "\n")
                && \preg_match('/\G[ \t]*' . $directive . '[ \t]*\r?$/im', $sql, $match, 0, $i)
                && \trim($statement . \substr($sql, $start, $i - $start)) === ''
            ) {
                $delimiter = $match[1] ?? $delimiter;
                $start = $i += \strlen($match[0]);
                $statement = '';
                continue;
            }

            $end = self::quotedEnd($sql, $i, $dialect);
            if ($end > $i) {
                $i = $end;
                continue;
            }
            if ((!$postgres && $char === '#') || ($char === '-' && \preg_match($dashComment, $sql, $match, 0, $i))) {
                $end = $i + \strcspn($sql, "\r\n", $i);
            } elseif ($executable && $char === '*' && ($sql[$i + 1] ?? '') === '/') {
                $end = $i + 2;
                $executable = false;
            } elseif ($char === '/' && ($sql[$i + 1] ?? '') === '*') {
                if (\preg_match('/\G\/\*(?:M)?!\d*/i', $sql, $match, 0, $i)) {
                    $end = $i + \strlen($match[0]);
                    $executable = true;
                } else {
                    $close = \strpos($sql, '*/', $i + 2);
                    $end = $close === false ? $length : $close + 2;
                }
            } else {
                $i++;
                continue;
            }

            $statement .= \substr($sql, $start, $i - $start) . ' ';
            $start = $end;
            $i = $end;
        }

        yield [$statement . \substr($sql, $start), $dialect];
    }

    /** Not pure on Psalm 6: iterating a generator is not annotated mutation-free there, unlike Psalm 7. */
    private static function isCopyFromStdin(string $statement): bool
    {
        if (!\preg_match('/^\s*COPY\b/i', $statement, $match)) {
            return false;
        }
        foreach (self::topLevelOffsets($statement, \strlen($match[0]), 'Ff', self::POSTGRES) as $offset) {
            if (\preg_match('/\G(?<![\w$\x80-\xff])FROM\s+stdin(?![\w$\x80-\xff])/i', $statement, $match, 0, $offset)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, int> $savedModes
     * @psalm-external-mutation-free
     */
    private static function mysqlMode(string $assignments, int $dialect, array &$savedModes): int
    {
        $mode = $dialect;
        $session = true;
        foreach (self::splitColumnDefinitions($assignments, $dialect) as $assignment) {
            if (\preg_match('/^(?:(SESSION|LOCAL)|GLOBAL|PERSIST(?:_ONLY)?)\s+/i', $assignment, $scope)) {
                $session = isset($scope[1]);
                $assignment = \substr($assignment, \strlen($scope[0]));
            }

            if (\preg_match('/^(@[\w.$\x80-\xff]+)\s*:?=\s*(.+)$/isD', $assignment, $match)) {
                $name = \strtolower($match[1]);
                if (\preg_match('/^@@(?:(?:SESSION|LOCAL)\s*\.\s*)?sql_mode$/iD', $match[2])) {
                    $savedModes[$name] = $mode;
                } else {
                    unset($savedModes[$name]);
                }
                continue;
            }

            if (!\preg_match('/^(?:(@@)(?:(?:SESSION|LOCAL)\s*\.\s*)?)?sql_mode\s*=\s*(.+)$/isD', $assignment, $match)
                || (!$session && $match[1] === '')) {
                continue;
            }

            $value = $match[2];
            if ($value[0] === '@') {
                $mode = $savedModes[\strtolower($value)] ?? self::MYSQL;
                continue;
            }

            $mode = self::MYSQL;
            if (($value[0] !== "'" && ($value[0] !== '"' || ($dialect & self::MYSQL_ANSI_QUOTES) !== 0))
                || self::quotedEnd($value, 0, $dialect) !== \strlen($value)) {
                continue;
            }

            $modes = \substr($value, 1, -1);
            if (\preg_match('/(?:^|,)\s*NO_BACKSLASH_ESCAPES\s*(?:,|\z)/i', $modes)) {
                $mode |= self::MYSQL_NO_BACKSLASH_ESCAPES;
            }
            if (\preg_match('/(?:^|,)\s*ANSI(?:_QUOTES)?\s*(?:,|\z)/i', $modes)) {
                $mode |= self::MYSQL_ANSI_QUOTES;
            }
        }

        return $mode;
    }

    /** @psalm-pure */
    private static function quotedEnd(string $sql, int $offset, int $dialect): int
    {
        $quote = $sql[$offset];
        if ($quote === '$') {
            if (($dialect !== self::POSTGRES && $offset > 0 && $sql[$offset - 1] === '@') || !\preg_match('/(?<![\w$\x80-\xff])\G\$(?:[a-z_\x80-\xff][\w\x80-\xff]*)?\$/i', $sql, $match, 0, $offset)) {
                return $offset;
            }
            $end = \strpos($sql, $match[0], $offset + \strlen($match[0]));

            return $end === false ? $offset : $end + \strlen($match[0]);
        }
        if ($quote !== "'" && $quote !== '"' && ($quote !== '`' || $dialect === self::POSTGRES)) {
            return $offset;
        }

        $stops = $quote !== '`' && self::backslashEscapes($sql, $offset, $dialect) ? $quote . '\\' : $quote;
        $length = \strlen($sql);
        for ($i = $offset + 1; $i < $length; $i++) {
            $i += \strcspn($sql, $stops, $i);
            if ($i < $length && $sql[$i] === $quote && ($sql[$i + 1] ?? '') !== $quote) {
                return $i + 1;
            }
            $i++;
        }

        // Unterminated ordinary quotes are opaque through EOF, but are not literals.
        return $length + 1;
    }

    /** @psalm-pure */
    private static function backslashEscapes(string $sql, int $quote, int $dialect): bool
    {
        if ($dialect === self::POSTGRES) {
            return $sql[$quote] === "'" && $quote > 0
                && \preg_match('/\G(?<![\w$\x80-\xff])E/i', $sql, $match, 0, $quote - 1) === 1;
        }

        return ($dialect & self::MYSQL_NO_BACKSLASH_ESCAPES) === 0
            && ($sql[$quote] !== '"' || ($dialect & self::MYSQL_ANSI_QUOTES) === 0);
    }

    /**
     * @return \Generator<int, int>
     * @psalm-pure
     */
    private static function topLevelOffsets(string $sql, int $start, string $chars, int $dialect): \Generator
    {
        $depth = 0;
        $length = \strlen($sql);
        for ($i = $start; $i < $length; $i++) {
            $end = self::quotedEnd($sql, $i, $dialect);
            if ($end > $i) {
                $i = $end - 1;
            } elseif ($depth === 0 && \str_contains($chars, $sql[$i])) {
                yield $i;
            } elseif ($sql[$i] === '(' || $sql[$i] === '[') {
                $depth++;
            } elseif ($sql[$i] === ')' || $sql[$i] === ']') {
                $depth = \max(0, $depth - 1);
            }
        }
    }

    /** Not pure on Psalm 6: iterating a generator is not annotated mutation-free there, unlike Psalm 7. */
    private static function extractParenBody(string $sql, int $start, int $dialect): ?string
    {
        foreach (self::topLevelOffsets($sql, $start, ')', $dialect) as $end) {
            return \substr($sql, $start, $end - $start);
        }

        return null;
    }

    /**
     * @return list<string>
     * Not pure on Psalm 6: iterating a generator is not annotated mutation-free there, unlike Psalm 7.
     */
    private static function splitColumnDefinitions(string $body, int $dialect): array
    {
        $definitions = [];
        $start = 0;
        foreach (self::topLevelOffsets($body, 0, ',', $dialect) as $end) {
            $definitions[] = \trim(\substr($body, $start, $end - $start));
            $start = $end + 1;
        }
        $definitions[] = \trim(\substr($body, $start));

        return $definitions;
    }

    /** @psalm-pure */
    private function normalizeIdentifier(string $name, int $dialect): string
    {
        $quote = $name[0] ?? '';

        return match ($quote) {
            '`', '"' => \str_replace($quote . $quote, $quote, \substr($name, 1, -1)),
            default => $dialect === self::POSTGRES ? \strtolower($name) : $name,
        };
    }

    /**
     * @param array<array-key, object> $entries
     * @psalm-pure
     */
    private static function existingName(array $entries, string $requested, int $dialect): ?string
    {
        if (isset($entries[$requested])) {
            return $requested;
        }
        if ($dialect === self::POSTGRES) {
            return null;
        }

        $match = null;
        foreach ($entries as $name => $_) {
            if (\strcasecmp((string) $name, $requested) === 0) {
                if ($match !== null) {
                    return null;
                }
                $match = (string) $name;
            }
        }

        return $match;
    }

    /** @param array<array-key, true> $keys */
    private function addPrimaryKey(SchemaTable $table, array &$keys, string $definition, int $dialect): void
    {
        if (!\preg_match(self::PRIMARY_KEY, $definition, $match)) {
            return;
        }
        $body = self::extractParenBody($definition, \strlen($match[0]), $dialect);
        if ($body === null) {
            return;
        }

        foreach (self::splitColumnDefinitions($body, $dialect) as $part) {
            if (\preg_match('/^(' . self::IDENTIFIER . ')(?:\s*\(\s*\d+\s*\))?(?:\s+(?:ASC|DESC))?$/iD', $part, $match)) {
                $name = self::existingName($table->columns, $this->normalizeIdentifier($match[1], $dialect), $dialect);
                if ($name !== null) {
                    $keys[$name] = true;
                    $table->columns[$name]->nullable = false;
                }
            }
        }
    }

    /** @param array<array-key, true> $keys */
    private function addColumn(SchemaTable $table, array &$keys, string $definition, int $dialect, bool $explicit = false, bool $alter = false): void
    {
        $parsed = $this->parseColumnLine($definition, $explicit, $dialect, $alter);
        if ($parsed !== null && !isset($table->columns[$parsed[0]->name])) {
            [$column, $primary] = $parsed;
            $table->setColumn($column);
            if ($primary) {
                $keys[$column->name] = true;
            }
        }
    }

    private function alterTable(SchemaAggregator $aggregator, string $name, SchemaTable $table, string $actions, int $dialect): void
    {
        /** @var array<array-key, true> $keys */
        $keys = $this->primaryKeys[$table] ?? [];
        foreach (self::splitColumnDefinitions($actions, $dialect) as $action) {
            if (\preg_match('/^ADD(?=\s|\()\s*(?:(COLUMN)(?=\s|\()\s*)?(?:IF\s+NOT\s+EXISTS\s+)?(.+)$/isD', $action, $match)) {
                $definition = $match[2];
                $explicit = $match[1] !== '';
                if (\str_starts_with($definition, '(')) {
                    $body = self::extractParenBody($definition, 1, $dialect);
                    if ($body !== null) {
                        foreach (self::splitColumnDefinitions($body, $dialect) as $part) {
                            $this->addColumn($table, $keys, $part, $dialect, $explicit, alter: true);
                        }
                    }
                } elseif (!$explicit && \preg_match(self::PRIMARY_KEY, $definition)) {
                    $this->addPrimaryKey($table, $keys, $definition, $dialect);
                } elseif ($explicit || !\preg_match('/^(?:FULLTEXT|SPATIAL)\b/i', $definition)) {
                    $this->addColumn($table, $keys, $definition, $dialect, $explicit, alter: true);
                }
            } elseif (\preg_match('/^DROP\s+PRIMARY\s+KEY$/iD', $action)) {
                $keys = [];
            } elseif (\preg_match('/^RENAME\s+(?:(?:TO|AS)\s+)?' . self::QUALIFIED_NAME . '$/iD', $action, $match)) {
                unset($aggregator->tables[$name]);
                $name = $this->normalizeIdentifier($match[1], $dialect);
                $aggregator->setTable($name, $table);
            } else {
                $this->alterColumn($table, $keys, $action, $dialect);
            }
        }
        $this->primaryKeys[$table] = $keys;
    }

    /** @param array<array-key, true> $keys */
    private function alterColumn(SchemaTable $table, array &$keys, string $action, int $dialect): void
    {
        if (!\preg_match('/^(CHANGE|MODIFY|RENAME|ALTER|DROP)\s+(?:(COLUMN)\s+)?(IF\s+EXISTS\s+)?(' . self::IDENTIFIER . ')(?:\s+(.+))?$/isD', $action, $match)) {
            return;
        }

        $verb = \strtoupper($match[1]);
        $explicit = $match[2] !== '';
        if ($match[3] !== '' && $verb !== 'DROP') {
            return;
        }
        $identifier = $match[4];
        $tail = $match[5] ?? '';
        $name = self::existingName($table->columns, $this->normalizeIdentifier($identifier, $dialect), $dialect);
        if ($name === null) {
            return;
        }

        if ($verb === 'DROP') {
            if (
                ($tail === '' || \preg_match('/^(?:CASCADE|RESTRICT)$/iD', $tail))
                && ($explicit || !\preg_match('/^(?:COLUMN|PRIMARY|INDEX|KEY|FOREIGN|CONSTRAINT|CHECK|PARTITION|DEFAULT)$/iD', $identifier))
            ) {
                $table->dropColumn($name);
                unset($keys[$name]);
            }
        } elseif ($verb === 'ALTER') {
            $this->alterColumnAttributes($table->columns[$name], $tail, isset($keys[$name]), $dialect);
        } elseif ($verb === 'RENAME' && \preg_match('/^TO\s+(' . self::IDENTIFIER . ')$/iD', $tail, $match)) {
            $new = $this->normalizeIdentifier($match[1], $dialect);
            $table->renameColumn($name, $new);
            if ($new !== $name && isset($keys[$name])) {
                unset($keys[$name]);
                $keys[$new] = true;
            }
        } elseif ($verb !== 'RENAME' && $tail !== '') {
            $parsed = $this->parseColumnLine($verb === 'CHANGE' ? $tail : $identifier . ' ' . $tail, true, $dialect, alter: true);
            if ($parsed !== null) {
                [$replacement, $inline] = $parsed;
                $primary = $inline || isset($keys[$name]);
                if ($name !== $replacement->name) {
                    $table->dropColumn($name);
                    unset($keys[$name]);
                }
                if ($primary) {
                    $keys[$replacement->name] = true;
                    $replacement->nullable = false;
                }
                $table->setColumn($replacement);
            }
        }
    }

    private function alterColumnAttributes(SchemaColumn $column, string $action, bool $primary, int $dialect): void
    {
        if (\preg_match('/^SET\s+DEFAULT\s+\S/is', $action)) {
            $column->default = self::extractDefault($action, $dialect);
        } elseif (\preg_match('/^DROP\s+DEFAULT$/iD', $action)) {
            $column->default = null;
        } elseif (\preg_match('/^(SET|DROP)\s+NOT\s+NULL$/iD', $action, $match)) {
            $column->nullable = !$primary && \strtoupper($match[1]) === 'DROP';
        } elseif (\preg_match('/^(?:SET\s+DATA\s+)?TYPE\s+(.+)$/isD', $action, $match)) {
            [$type] = $this->buildColumn($column->name, self::beforeModifier($match[1], 'COLLATE|USING', $dialect), $dialect);
            $column->type = $type->type;
            $column->options = $type->options;
            $column->unsigned = $type->unsigned;
        }
    }

    /**
     * @return array{SchemaColumn, bool}|null
     * Not pure on Psalm 6: `SqlSchemaParser::buildColumn()` is not annotated mutation-free there, unlike Psalm 7.
     */
    private function parseColumnLine(string $line, bool $explicit, int $dialect, bool $alter): ?array
    {
        if (!\preg_match('/^(' . self::IDENTIFIER . ')(?:\s+(\S.*))?$/sD', $line, $match)) {
            return null;
        }

        $keyword = \strtoupper($match[1]);
        $definition = $match[2] ?? '';
        if (!$explicit && (
            \in_array($keyword, self::NON_COLUMN_KEYWORDS, true)
            || (\in_array($keyword, self::AMBIGUOUS_KEYWORDS, true) && \preg_match(self::INDEX_DEFINITION_TAIL, $definition))
        )) {
            return null;
        }

        // Nested `if`s: Psalm 6 does not see `$index` set by an earlier operand of the same condition.
        if (!$explicit
            && \in_array($keyword, ['FULLTEXT', 'SPATIAL', 'VECTOR'], true)
            && \preg_match('/^(?:KEY|INDEX)\b\s*(.*)$/isD', $definition, $index)
        ) {
            if (\preg_match(self::INDEX_DEFINITION_TAIL, $index[1])) {
                return null;
            }
        }

        if ($alter && $dialect !== self::POSTGRES) {
            $definition = self::beforePlacement($definition, $dialect);
        }

        return $this->buildColumn($this->normalizeIdentifier($match[1], $dialect), $definition, $dialect);
    }

    /** Not pure on Psalm 6: iterating a generator is not annotated mutation-free there, unlike Psalm 7. */
    private static function beforePlacement(string $definition, int $dialect): string
    {
        foreach (self::topLevelOffsets($definition, 0, 'FfAa', $dialect) as $offset) {
            if (\preg_match('/\G(?<![\w$\x80-\xff])(?:FIRST|AFTER(?![\w$\x80-\xff])\s*(?:' . self::IDENTIFIER . '))\s*\z/i', $definition, $match, 0, $offset)) {
                return \substr($definition, 0, $offset);
            }
        }

        return $definition;
    }

    /**
     * @return array{SchemaColumn, bool}
     * Not pure on Psalm 6: iterating a generator is not annotated mutation-free there, unlike Psalm 7.
     */
    private function buildColumn(string $name, string $definition, int $dialect): array
    {
        $flags = [];
        foreach (self::topLevelOffsets($definition, 0, 'NnPpUu', $dialect) as $offset) {
            if (\preg_match('/\G(?<![\w$\x80-\xff])(NOT\s+NULL|PRIMARY\s+KEY|UNSIGNED)(?![\w$\x80-\xff])/i', $definition, $match, 0, $offset)) {
                $flags[\strtoupper($match[1][0])] = true;
            }
        }

        $typeStr = self::beforeModifier(
            $definition,
            'UNSIGNED|NOT\s+NULL|NULL|DEFAULT|AUTO_INCREMENT'
                . '|COMMENT|ON\s+UPDATE|PRIMARY|UNIQUE|GENERATED|REFERENCES|CHECK|CONSTRAINT|CHARACTER\s+SET|COLLATE',
            $dialect,
        );

        // Extract enum/set options: enum('a','b','c') or set('x','y')
        $options = [];
        if (\preg_match('/^(?:enum|set)\s*\((.+)\)/is', $typeStr, $enumMatch)) {
            foreach (self::splitColumnDefinitions($enumMatch[1], $dialect) as $option) {
                $literal = self::stringLiteral($option, $dialect);
                if ($literal === null) {
                    // A partial list would make the unread members look impossible.
                    $options = [];
                    break;
                }

                $options[] = $literal;
            }
        }

        $type = $this->mapSqlType($typeStr, $options !== []);
        $default = self::extractDefault($definition, $dialect);
        $primary = isset($flags['P']);

        return [new SchemaColumn($name, $type, !$primary && !isset($flags['N']), $options, $default, isset($flags['U'])), $primary];
    }

    /** Not pure on Psalm 6: iterating a generator is not annotated mutation-free there, unlike Psalm 7. */
    private static function beforeModifier(string $sql, string $modifiers, int $dialect): string
    {
        foreach (self::topLevelOffsets($sql, 0, " \t\r\n\f\v", $dialect) as $offset) {
            if (\preg_match('/\G(?<!\s)\s++(?:' . $modifiers . ')(?![\w$\x80-\xff])/i', $sql, $match, 0, $offset)) {
                return \substr($sql, 0, $offset);
            }
        }

        return $sql;
    }

    /**
     * Map a SQL type string to a SchemaColumn type constant.
     *
     * @param bool $hasOptions Whether enum/set options were found
     * @psalm-pure
     */
    private function mapSqlType(string $typeStr, bool $hasOptions): string
    {
        $typeLower = \strtolower(\trim($typeStr));

        // enum/set with options
        if ($hasOptions) {
            if (\str_starts_with($typeLower, 'enum')) {
                return SchemaColumn::TYPE_ENUM;
            }

            if (\str_starts_with($typeLower, 'set')) {
                return SchemaColumn::TYPE_SET;
            }
        }

        // tinyint(1) is boolean in Laravel (MySQL's BOOL is an alias for TINYINT(1))
        if (\preg_match('/^tinyint\s*\(\s*1\s*\)$/', $typeLower)) {
            return SchemaColumn::TYPE_BOOL;
        }

        // Strip parenthesized parameters and PostgreSQL type modifiers for base matching:
        // "varchar(255)" → "varchar", "decimal(5,2)" → "decimal",
        // "timestamp(0) without time zone" → "timestamp without time zone"
        $baseType = \strtolower(\trim(\preg_replace('/\([^)]*\)/', '', $typeLower) ?? $typeLower));

        // For multi-word types, the first word determines the category
        $firstWord = \substr($baseType, 0, \strcspn($baseType, " \t\r\n\f\v"));

        return match ($firstWord) {
            // Integer types (MySQL + PostgreSQL)
            'int',
            'integer',
            'bigint',
            'mediumint',
            'smallint',
            'tinyint',
            'serial',
            'bigserial',
            'smallserial',
            => SchemaColumn::TYPE_INT,
            // Only MySQL dumps print `year`; other grammars store year() as integer
            'year' => SchemaColumn::TYPE_YEAR,
            // Float types
            'decimal', 'numeric', 'float', 'double', 'real' => SchemaColumn::TYPE_FLOAT,
            // Boolean (PostgreSQL uses boolean/bool directly; MySQL tinyint(1) handled above)
            'boolean', 'bool' => SchemaColumn::TYPE_BOOL,
            // String types — dates/times, text, binary, JSON, network types
            'varchar',
            'char',
            'character',
            'text',
            'tinytext',
            'mediumtext',
            'longtext',
            'clob',
            'date',
            'datetime',
            'timestamp',
            'time',
            'timetz',
            'timestamptz',
            'json',
            'jsonb',
            'uuid',
            'binary',
            'varbinary',
            'blob',
            'tinyblob',
            'mediumblob',
            'longblob',
            'bytea',
            'inet',
            'cidr',
            'macaddr',
            'citext',
            => SchemaColumn::TYPE_STRING,
            // enum/set without options (rare, but handle gracefully)
            'enum' => SchemaColumn::TYPE_ENUM,
            'set' => SchemaColumn::TYPE_SET,
            default => SchemaColumn::TYPE_MIXED,
        };
    }

    /**
     * Extract a DEFAULT value from a column definition string.
     *
     * Returns null when no DEFAULT clause is present.
     *
     * Not pure on Psalm 6: iterating a generator is not annotated mutation-free there, unlike Psalm 7.
     */
    private static function extractDefault(string $def, int $dialect): ?SchemaColumnDefault
    {
        $start = null;
        $end = \strlen($def);
        foreach (self::topLevelOffsets($def, 0, 'DdNnAaCcOo', $dialect) as $offset) {
            if ($start === null && \preg_match('/\G(?<![\w$])DEFAULT\s+/i', $def, $match, 0, $offset)) {
                $start = $offset + \strlen($match[0]);
            } elseif ($start !== null && $offset > $start && \preg_match('/\G(?<=\s)(?:NOT\s+NULL|NULL|AUTO_INCREMENT|COMMENT|ON\s+UPDATE)\b/i', $def, $match, 0, $offset)) {
                $end = $offset;
                break;
            }
        }
        if ($start === null) {
            return null;
        }

        $value = \trim(\substr($def, $start, $end - $start));
        $valueUpper = \strtoupper($value);

        if ($valueUpper === 'NULL') {
            return SchemaColumnDefault::resolved(null);
        }

        if ($valueUpper === 'TRUE') {
            return SchemaColumnDefault::resolved(true);
        }

        if ($valueUpper === 'FALSE') {
            return SchemaColumnDefault::resolved(false);
        }

        // Quoted string: 'value', in MySQL also "value"
        $literal = self::stringLiteral($value, $dialect);
        if ($literal !== null) {
            return SchemaColumnDefault::resolved($literal);
        }

        // Numeric: integer, float, or negative (is_numeric covers all these)
        if (\is_numeric($value)) {
            return \str_contains($value, '.')
                ? SchemaColumnDefault::resolved((float) $value)
                : SchemaColumnDefault::resolved((int) $value);
        }

        // Function calls (NOW(), CURRENT_TIMESTAMP, etc.) — not statically resolvable
        return SchemaColumnDefault::unresolvable();
    }

    /**
     * Double quotes delimit an identifier in PostgreSQL and under MySQL's ANSI_QUOTES, a string otherwise. One with a
     * backslash is declined: MySQL reads an escape there, SQLite does not.
     *
     * @psalm-pure
     */
    private static function stringLiteral(string $value, int $dialect): ?string
    {
        $start = $dialect === self::POSTGRES && \preg_match("/^E'/i", $value) ? 1 : 0;
        $quote = $value[$start] ?? '';
        $isString = $quote === "'"
            || ($quote === '"' && $dialect !== self::POSTGRES && ($dialect & self::MYSQL_ANSI_QUOTES) === 0);
        if (!$isString || self::quotedEnd($value, $start, $dialect) !== \strlen($value)) {
            return null;
        }

        $body = \substr($value, $start + 1, -1);
        if ($quote === '"') {
            return \str_contains($body, '\\') ? null : \str_replace('""', '"', $body);
        }

        return self::backslashEscapes($value, $start, $dialect)
            ? \strtr($body, ["''" => "'", "\\'" => "'", "\\\\" => "\\"])
            : \str_replace("''", "'", $body);
    }
}
