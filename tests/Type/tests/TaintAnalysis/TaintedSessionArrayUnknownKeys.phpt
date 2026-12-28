--CONFLICTS--
taint-TaintedSessionArrayUnknownKeys
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/**
 * An array whose keys are not all known may store its values under any key. Each write has a taint kind of its own,
 * so that one write cannot stand in for another.
 * The unique CONFLICTS key runs this file in its own Psalm run: these writes reach every session read.
 */

/** @psalm-taint-source html */
function htmlInput(): string { return ''; }

/** @psalm-taint-source sql */
function sqlInput(): string { return ''; }

/** @psalm-taint-source shell */
function shellInput(): string { return ''; }

/** @psalm-taint-source header */
function headerInput(): string { return ''; }

/** @psalm-taint-source file */
function fileInput(): string { return ''; }

/** @return array<string, string> */
function shellValues(): array { return ['k' => shellInput()]; }

function writeUnknownKeys(string $key): void {
    session([$key => htmlInput()]);

    /** @var array<string, string> $values */
    $values = ['k' => sqlInput()];
    session($values);

    session([...shellValues(), 'literal' => 1]);
    session(...[[$key => headerInput()]]);
    session($key === '' ? $key : [$key => fileInput()]);
}

/**
 * @psalm-taint-sink html $_html
 * @psalm-taint-sink sql $_sql
 * @psalm-taint-sink shell $_shell
 * @psalm-taint-sink header $_header
 * @psalm-taint-sink file $_file
 */
function consume(mixed $_html, mixed $_sql, mixed $_shell, mixed $_header, mixed $_file): void {}

function readLiteralKey(): void {
    /** @var mixed $value */
    $value = session('status');
    consume($value, $value, $value, $value, $value);
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedSql on line %d: Detected tainted SQL
TaintedShell on line %d: Detected tainted shell code
TaintedHeader on line %d: Detected tainted header
TaintedFile on line %d: Detected tainted file handling
