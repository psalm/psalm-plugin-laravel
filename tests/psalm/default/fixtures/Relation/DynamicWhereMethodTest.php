<?php declare(strict_types=1);

use App\Models\Invoice;
use App\Models\WorkOrder;

/**
 * Tests for dynamic where{Column} method resolution on Eloquent Relation chains.
 *
 * Laravel's Builder::__call converts whereTitle('foo') to where('title', '=', 'foo').
 * With resolveDynamicWhereClauses enabled (default), these are resolved on relation chains when the
 * column exists in the model's @property annotations.
 *
 * The relation generic type is supplied by ModelRelationReturnTypeHandler so the
 * dynamic where() narrowing has a concrete model to reflect against.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/647
 */

// Multi-word column: whereInvoiceNumber matches @property string $invoice_number.
// Psalm lowercases method names, so "whereInvoiceNumber" → "whereinvoicenumber",
// and "invoice_number" normalises to "invoicenumber" — they match.
function test_dynamic_where_multi_word_column(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->whereInvoiceNumber('INV-2024-001')->first();
                                                                \Psalm\Testing\assertType('App\\Models\\Invoice|null', $_);
}

// Single-word column: whereStatus matches @property string $status.
function test_dynamic_where_single_word_column(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->whereStatus('paid')->first();
                                                                \Psalm\Testing\assertType('App\\Models\\Invoice|null', $_);
}
?>
