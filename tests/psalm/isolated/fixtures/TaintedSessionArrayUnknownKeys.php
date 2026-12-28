<?php declare(strict_types=1);

/**
 * An array whose keys are not all known may store its values under any key. Each write has a taint kind of its own,
 * so that one write cannot stand in for another.
 * These writes reach every session read of the suite, so none of them is `html`, the kind that the other session
 * fixtures of the suite sink.
 */

/** @psalm-taint-source ldap */
function ldapInput(): string { return ''; }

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
    session([$key => ldapInput()]);

    /** @var array<string, string> $values */
    $values = ['k' => sqlInput()];
    session($values);

    session([...shellValues(), 'literal' => 1]);
    session(...[[$key => headerInput()]]);
    session($key === '' ? $key : [$key => fileInput()]);
}

/**
 * @psalm-taint-sink ldap $_ldap
 * @psalm-taint-sink sql $_sql
 * @psalm-taint-sink shell $_shell
 * @psalm-taint-sink header $_header
 * @psalm-taint-sink file $_file
 */
function consume(mixed $_ldap, mixed $_sql, mixed $_shell, mixed $_header, mixed $_file): void {} // error: TaintedLdap "Detected tainted LDAP request", TaintedSql "Detected tainted SQL", TaintedShell "Detected tainted shell code", TaintedHeader "Detected tainted header", TaintedFile "Detected tainted file handling"

function readLiteralKey(): void {
    /** @var mixed $value */
    $value = session('status');
    consume($value, $value, $value, $value, $value);
}
?>
