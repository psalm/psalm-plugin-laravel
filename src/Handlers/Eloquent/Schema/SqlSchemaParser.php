<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent\Schema;

/**
 * Parses SQL schema dump files (from `php artisan schema:dump`) and populates
 * SchemaAggregator with discovered tables and columns.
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
    private readonly \WeakMap $primaryKeys;

    /** @psalm-capabilities read-props */
    public function __construct()
    {
        $this->primaryKeys = new \WeakMap();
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
    private const IDENTIFIER = '`(?:[^`]|``)*`|"(?:[^"]|"")*"|[\w$\x80-\xff]+';

    private const INDEX_DEFINITION_TAIL = '/^(?:(?:' . self::IDENTIFIER . ')\s*)?(?:USING\s+(?:' . self::IDENTIFIER . ')\s*)?\((?!\s*\d+\s*[,)])/i';

    private const QUALIFIED_NAME = '(?:(?:' . self::IDENTIFIER . ')\s*\.\s*)*(' . self::IDENTIFIER . ')';
    private const PRIMARY_KEY = '/^(?:CONSTRAINT\s+(?:' . self::IDENTIFIER . ')\s+)?PRIMARY\s+KEY\s*(?:USING\s+\w+\s*)?\(/i';

    public function addToAggregator(string $sql, SchemaAggregator $aggregator): void
    {
        foreach (self::statements($sql) as $statement) {
            if (\preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?' . self::QUALIFIED_NAME . '\s*\(/i', $statement, $match)) {
                $body = self::extractParenBody($statement, \strlen($match[0]));
                if ($body === null) {
                    continue;
                }

                $table = new SchemaTable();
                $keys = [];
                $definitions = self::splitColumnDefinitions($body);
                foreach ($definitions as $definition) {
                    $this->addColumn($table, $keys, $definition);
                }
                foreach ($definitions as $definition) {
                    $this->addPrimaryKey($table, $keys, $definition);
                }

                $aggregator->setTable($this->unquoteIdentifier($match[1]), $table);
                $this->primaryKeys[$table] = $keys;
            } elseif (\preg_match('/^\s*ALTER\s+TABLE\s+(?:IF\s+EXISTS\s+)?(?:ONLY\s+)?' . self::QUALIFIED_NAME . '\s*\*?\s+(.+)$/isD', $statement, $match)) {
                $name = $this->unquoteIdentifier($match[1]);
                if (isset($aggregator->tables[$name])) {
                    $this->alterTable($aggregator, $name, $aggregator->tables[$name], $match[2]);
                }
            }
        }
    }

    /**
     * @return \Generator<int, string>
     * @psalm-pure
     */
    private static function statements(string $sql): \Generator
    {
        $postgres = \preg_match('/^-- PostgreSQL database dump\r?$/m', $sql) === 1;
        $delimiter = ';';
        $statement = '';
        $start = 0;
        $executable = false;
        $length = \strlen($sql);
        // Newer pg_dump versions bracket SQL with client-side commands, not SQL statements.
        $directive = $postgres ? '\\\\(?:un)?restrict[ \t]+\S+' : 'DELIMITER[ \t]+(\S+)';

        for ($i = 0; $i < $length;) {
            $char = $sql[$i];
            if ($char === $delimiter[0] && \substr_compare($sql, $delimiter, $i, \strlen($delimiter)) === 0) {
                yield $statement . \substr($sql, $start, $i - $start);
                $start = $i += \strlen($delimiter);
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

            $end = self::quotedEnd($sql, $i);
            if ($end > $i) {
                $i = $end;
                continue;
            }
            if ((!$postgres && $char === '#') || ($char === '-' && \preg_match('/\G--(?=\s|$)/', $sql, $match, 0, $i))) {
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

        yield $statement . \substr($sql, $start);
    }

    /** @psalm-pure */
    private static function quotedEnd(string $sql, int $offset): int
    {
        $quote = $sql[$offset];
        if ($quote === '$') {
            if (!\preg_match('/(?<![\w$\x80-\xff])\G\$(?:[a-z_\x80-\xff][\w\x80-\xff]*)?\$/i', $sql, $match, 0, $offset)) {
                return $offset;
            }
            $end = \strpos($sql, $match[0], $offset + \strlen($match[0]));

            return $end === false ? \strlen($sql) : $end + \strlen($match[0]);
        }
        if (!\in_array($quote, ["'", '"', '`'], true)) {
            return $offset;
        }

        $stops = $quote === "'" ? "'\\" : $quote;
        $length = \strlen($sql);
        for ($i = $offset + 1; $i < $length; $i++) {
            $i += \strcspn($sql, $stops, $i);
            if ($i < $length && $sql[$i] === $quote && ($sql[$i + 1] ?? '') !== $quote) {
                return $i + 1;
            }
            $i++;
        }

        return $length;
    }

    /**
     * @return \Generator<int, int>
     * @psalm-pure
     */
    private static function topLevelOffsets(string $sql, int $start, string $chars): \Generator
    {
        $depth = 0;
        $length = \strlen($sql);
        for ($i = $start; $i < $length; $i++) {
            $end = self::quotedEnd($sql, $i);
            if ($end > $i) {
                $i = $end - 1;
            } elseif ($depth === 0 && \str_contains($chars, $sql[$i])) {
                yield $i;
            } elseif ($sql[$i] === '(') {
                $depth++;
            } elseif ($sql[$i] === ')' && $depth > 0) {
                $depth--;
            }
        }
    }

    /** @psalm-pure */
    private static function extractParenBody(string $sql, int $start): ?string
    {
        foreach (self::topLevelOffsets($sql, $start, ')') as $end) {
            return \substr($sql, $start, $end - $start);
        }

        return null;
    }

    /**
     * @return list<string>
     * @psalm-pure
     */
    private static function splitColumnDefinitions(string $body): array
    {
        $definitions = [];
        $start = 0;
        foreach (self::topLevelOffsets($body, 0, ',') as $end) {
            $definitions[] = \trim(\substr($body, $start, $end - $start));
            $start = $end + 1;
        }
        $definitions[] = \trim(\substr($body, $start));

        return $definitions;
    }

    /** @psalm-pure */
    private function unquoteIdentifier(string $name): string
    {
        $quote = $name[0] ?? '';
        if ($quote === '`' || $quote === '"') {
            return \str_replace($quote . $quote, $quote, \substr($name, 1, -1));
        }

        return $name;
    }

    /** @param array<array-key, true> $keys */
    private function addPrimaryKey(SchemaTable $table, array &$keys, string $definition): void
    {
        if (!\preg_match(self::PRIMARY_KEY, $definition, $match)) {
            return;
        }
        $body = self::extractParenBody($definition, \strlen($match[0]));
        if ($body === null) {
            return;
        }

        foreach (self::splitColumnDefinitions($body) as $part) {
            if (\preg_match('/^(' . self::IDENTIFIER . ')(?:\s*\(\s*\d+\s*\))?(?:\s+(?:ASC|DESC))?$/iD', $part, $match)) {
                $name = $this->unquoteIdentifier($match[1]);
                if (isset($table->columns[$name])) {
                    $keys[$name] = true;
                    $table->columns[$name]->nullable = false;
                }
            }
        }
    }

    /** @param array<array-key, true> $keys */
    private function addColumn(SchemaTable $table, array &$keys, string $definition, bool $explicit = false): void
    {
        $parsed = $this->parseColumnLine($definition, $explicit);
        if ($parsed !== null && !isset($table->columns[$parsed[0]->name])) {
            [$column, $primary] = $parsed;
            $table->setColumn($column);
            if ($primary) {
                $keys[$column->name] = true;
            }
        }
    }

    private function alterTable(SchemaAggregator $aggregator, string $name, SchemaTable $table, string $actions): void
    {
        $keys = $this->primaryKeys[$table] ?? [];
        foreach (self::splitColumnDefinitions($actions) as $action) {
            if (\preg_match('/^ADD(?=\s|\()\s*(?:(COLUMN)(?=\s|\()\s*)?(?:IF\s+NOT\s+EXISTS\s+)?(.+)$/isD', $action, $match)) {
                $definition = $match[2];
                $explicit = $match[1] !== '';
                if (\str_starts_with($definition, '(')) {
                    $body = self::extractParenBody($definition, 1);
                    if ($body !== null) {
                        foreach (self::splitColumnDefinitions($body) as $part) {
                            $this->addColumn($table, $keys, $part, $explicit);
                        }
                    }
                } elseif (!$explicit && \preg_match(self::PRIMARY_KEY, $definition)) {
                    $this->addPrimaryKey($table, $keys, $definition);
                } elseif ($explicit || !\preg_match('/^(?:FULLTEXT|SPATIAL)\b/i', $definition)) {
                    $this->addColumn($table, $keys, $definition, $explicit);
                }
            } elseif (\preg_match('/^DROP\s+PRIMARY\s+KEY$/iD', $action)) {
                $keys = [];
            } elseif (\preg_match('/^RENAME\s+(?:(?:TO|AS)\s+)?' . self::QUALIFIED_NAME . '$/iD', $action, $match)) {
                unset($aggregator->tables[$name]);
                $name = $this->unquoteIdentifier($match[1]);
                $aggregator->setTable($name, $table);
            } else {
                $this->alterColumn($table, $keys, $action);
            }
        }
        $this->primaryKeys[$table] = $keys;
    }

    /** @param array<array-key, true> $keys */
    private function alterColumn(SchemaTable $table, array &$keys, string $action): void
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
        $name = $this->unquoteIdentifier($identifier);
        $column = $table->columns[$name] ?? null;
        if ($column === null) {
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
            $this->alterColumnAttributes($column, $tail, isset($keys[$name]));
        } elseif ($verb === 'RENAME' && \preg_match('/^TO\s+(' . self::IDENTIFIER . ')$/iD', $tail, $match)) {
            $new = $this->unquoteIdentifier($match[1]);
            $table->renameColumn($name, $new);
            if ($new !== $name && isset($keys[$name])) {
                unset($keys[$name]);
                $keys[$new] = true;
            }
        } elseif ($verb === 'CHANGE' || $verb === 'MODIFY') {
            $parsed = $this->parseColumnLine($verb === 'CHANGE' ? $tail : $identifier . ' ' . $tail, true);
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

    private function alterColumnAttributes(SchemaColumn $column, string $action, bool $primary): void
    {
        if (\preg_match('/^SET\s+DEFAULT\s+\S/is', $action)) {
            $column->default = self::extractDefault($action);
        } elseif (\preg_match('/^DROP\s+DEFAULT$/iD', $action)) {
            $column->default = null;
        } elseif (\preg_match('/^(SET|DROP)\s+NOT\s+NULL$/iD', $action, $match)) {
            $column->nullable = !$primary && \strtoupper($match[1]) === 'DROP';
        } elseif (\preg_match('/^(?:SET\s+DATA\s+)?TYPE\s+(.+)$/isD', $action, $match)) {
            [$type] = $this->buildColumn($column->name, self::beforeModifier($match[1], 'COLLATE|USING'));
            $column->type = $type->type;
            $column->options = $type->options;
            $column->unsigned = $type->unsigned;
        }
    }

    /**
     * @return array{SchemaColumn, bool}|null
     * @psalm-mutation-free
     */
    private function parseColumnLine(string $line, bool $explicit): ?array
    {
        if (!\preg_match('/^(' . self::IDENTIFIER . ')\s+(\S.*)$/sD', $line, $match)) {
            return null;
        }

        $keyword = \strtoupper($match[1]);
        if (!$explicit && (
            \in_array($keyword, self::NON_COLUMN_KEYWORDS, true)
            || (\in_array($keyword, self::AMBIGUOUS_KEYWORDS, true) && \preg_match(self::INDEX_DEFINITION_TAIL, $match[2]))
        )) {
            return null;
        }

        return $this->buildColumn($this->unquoteIdentifier($match[1]), $match[2]);
    }

    /**
     * @return array{SchemaColumn, bool}
     * @psalm-mutation-free
     */
    private function buildColumn(string $name, string $definition): array
    {
        $flags = [];
        foreach (self::topLevelOffsets($definition, 0, 'NnPpUu') as $offset) {
            if (\preg_match('/\G(?<![\w$\x80-\xff])(NOT\s+NULL|PRIMARY\s+KEY|UNSIGNED)(?![\w$\x80-\xff])/i', $definition, $match, 0, $offset)) {
                $flags[\strtoupper($match[1][0])] = true;
            }
        }

        $typeStr = $this->extractBaseType($definition);

        // Extract enum/set options: enum('a','b','c') or set('x','y')
        $options = [];
        if (\preg_match('/^(?:enum|set)\s*\((.+)\)/is', $typeStr, $enumMatch)) {
            // Match SQL string literals, allowing escaped quotes ('') and backslash escapes (\')
            \preg_match_all("/'((?:[^'\\\\]|''|\\\\.)*)'/", $enumMatch[1], $optionMatches);
            $options = \array_map(self::unescapeSqlString(...), $optionMatches[1]);
        }

        $type = $this->mapSqlType($typeStr, $options !== []);
        $default = self::extractDefault($definition);
        $primary = isset($flags['P']);

        return [new SchemaColumn($name, $type, !$primary && !isset($flags['N']), $options, $default, isset($flags['U'])), $primary];
    }

    /**
     * Extract the SQL type from a column definition, stopping at modifier keywords.
     *
     * Given "varchar(255) NOT NULL DEFAULT 'foo'", returns "varchar(255)".
     * Given "timestamp(0) without time zone NOT NULL", returns "timestamp(0) without time zone".
     * Given "int unsigned NOT NULL", returns "int" (UNSIGNED is a modifier).
     *
     * @psalm-pure
     */
    private function extractBaseType(string $def): string
    {
        return self::beforeModifier(
            $def,
            'UNSIGNED|NOT\s+NULL|NULL|DEFAULT|AUTO_INCREMENT'
                . '|COMMENT|ON\s+UPDATE|PRIMARY|UNIQUE|GENERATED|REFERENCES|CHECK|CONSTRAINT|CHARACTER\s+SET|COLLATE',
        );
    }

    /** @psalm-pure */
    private static function beforeModifier(string $sql, string $modifiers): string
    {
        foreach (self::topLevelOffsets($sql, 0, " \t\r\n\f\v") as $offset) {
            if (\preg_match('/\G\s+(?:' . $modifiers . ')(?![\w$\x80-\xff])/i', $sql, $match, 0, $offset)) {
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
     * @psalm-pure
     */
    private static function extractDefault(string $def): ?SchemaColumnDefault
    {
        $start = null;
        $end = \strlen($def);
        foreach (self::topLevelOffsets($def, 0, 'DdNnAaCcOo') as $offset) {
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

        // Quoted string: 'value' (SQL uses single quotes for string literals)
        if (\preg_match("/^'(.*)'$/s", $value, $strMatch)) {
            return SchemaColumnDefault::resolved(self::unescapeSqlString($strMatch[1]));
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
     * Unescape a SQL string literal so it matches PHP string values from migrations.
     *
     * Handles SQL-standard doubled quotes ('' → ') and MySQL backslash escapes (\' → ', \\ → \).
     *
     * @psalm-pure
     */
    private static function unescapeSqlString(string $value): string
    {
        return \str_replace(["''", "\\'", "\\\\"], ["'", "'", "\\"], $value);
    }
}
