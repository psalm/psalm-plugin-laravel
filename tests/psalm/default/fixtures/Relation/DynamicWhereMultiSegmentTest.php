<?php declare(strict_types=1);

use App\Models\Invoice;
use App\Models\WorkOrder;

/**
 * Tests for multi-segment dynamic where{Column} methods on relation chains.
 *
 * Laravel's `Builder::dynamicWhere` splits the suffix after "where" on
 * `(?:And|Or)(?=[A-Z])` and treats each segment as a separate column condition,
 * so `whereInvoiceNumberAndStatus('INV-X', 'paid')` is equivalent to
 * `where('invoice_number', 'INV-X')->where('status', 'paid')`. The handler must
 * recognise these calls as fluent so chaining preserves the Relation generic
 * type, and must reject calls where any segment doesn't correspond to a
 * declared @property (falling through to mixed, consistent with single-segment
 * unknown-column behaviour in DynamicWhereUnknownColumnTest).
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/927
 */

// Valid AND form: both invoice_number and status are @property on Invoice.
// The two-segment call returns Invoice|null after ->first(), matching the
// single-segment behaviour from DynamicWhereMethodTest.
function test_dynamic_where_and_multi_segment_valid(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->whereInvoiceNumberAndStatus('INV-2024-001', 'paid')->first();
                                                                \Psalm\Testing\assertType('App\\Models\\Invoice|null', $_);
}

// Valid Or form: both invoice_number and status are @property on Invoice.
function test_dynamic_where_or_multi_segment_valid(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->whereInvoiceNumberOrStatus('INV-2024-001')->first();
                                                                \Psalm\Testing\assertType('App\\Models\\Invoice|null', $_);
}

// Mixed three-segment And/Or: every segment must validate.
function test_dynamic_where_mixed_multi_segment_valid(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->whereInvoiceNumberAndStatusOrInvoiceNumber('INV-2024-001', 'paid', 'INV-2024-002')->first();
                                                                \Psalm\Testing\assertType('App\\Models\\Invoice|null', $_);
}

// One bad segment → fall through to mixed (consistent with single-segment unknown
// column behaviour; the plugin doesn't emit a warning here).
function test_dynamic_where_multi_segment_with_unknown_column_falls_through(): void {
    $r = (new WorkOrder())->invoice();
    // 'nope' is not a @property on Invoice; the whole call must not be recognised
    // as fluent and the return type collapses to mixed via __call.
    $_ = $r->whereInvoiceNumberAndNope('INV-2024-001', 'x');
                                              \Psalm\Testing\assertType('mixed', $_);
}

// All segments unknown → also falls through.
function test_dynamic_where_multi_segment_all_unknown_falls_through(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->whereFooAndBar('a', 'b');
                                              \Psalm\Testing\assertType('mixed', $_);
}

// Cache key includes the ORIGINAL-case method name from the AST, so the same
// lowercase shape spelled two ways produces two different cache outcomes:
//   - whereInvoiceNumberAndStatus → splits on `(?:And|Or)(?=[A-Z])` → valid
//   - whereinvoicenumberandstatus → no capital after `and` → single segment
//     `invoicenumberandstatus`, no such column → falls through to mixed.
// PHP method dispatch is case-insensitive, so both reach the same Relation
// method, but php-parser preserves source casing and our cache key relies on
// it. A regression that lowercased the cache key would conflate these.
function test_dynamic_where_cache_key_preserves_original_case(): void {
    $r = (new WorkOrder())->invoice();
    // Splittable form: valid two-segment call, returns Relation type.
    $_a = $r->whereInvoiceNumberAndStatus('INV-2024-001', 'paid')->first();
                                                                

    // Non-splittable form: single segment that isn't a column → mixed.
    $_b = $r->whereinvoicenumberandstatus('INV-2024-001', 'paid'); \Psalm\Testing\assertType('App\\Models\\Invoice|null', $_a);
                                               \Psalm\Testing\assertType('mixed', $_b);
}

// Dynamic-name method call (`$r->{$name}('x')`) with a known string: Psalm 7.24+
// resolves the name and analyses the call as `$r->whereInvoiceNumber('x')`,
// passing the original-case Identifier to the return-type provider, so the
// handler validates the column like a direct call. A name Psalm cannot resolve
// (a non-literal string) never reaches the providers.
function test_dynamic_where_resolves_known_dynamic_method_name(): void {
    $r = (new WorkOrder())->invoice();
    $name = 'whereInvoiceNumber';
    $_ = $r->{$name}('INV-2024-001');
                                                                                                                                \Psalm\Testing\assertType('Illuminate\\Database\\Eloquent\\Relations\\HasOne<App\\Models\\Invoice, App\\Models\\WorkOrder>', $_);
}

function test_dynamic_where_unresolved_dynamic_method_name(string $name): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->{$name}('INV-2024-001');
                                              \Psalm\Testing\assertType('mixed', $_);
}
?>
