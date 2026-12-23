<?php declare(strict_types=1);

// Ordering regression: MissingViewHandler is registered before ProducerReturnTypeHandler
// (Plugin::registerHandlers()) specifically so it gets first look at make() calls.
// MissingViewHandler's own return-type provider always answers null after emitting its
// diagnostic, so Psalm falls through to ProducerReturnTypeHandler for the type. Both
// observable effects — the MissingView issue AND the concrete narrowing — must survive.

$_missing = \Illuminate\Support\Facades\View::make('definitely-missing-view'); // error: MissingView "View 'definitely-missing-view' not found in any of the registered view paths"
                                                                

function _diFactory(\Illuminate\View\Factory $factory): void {
    $_alsoMissing = $factory->make('also-missing'); // error: MissingView "View 'also-missing' not found in any of the registered view paths"
                                                                         \Psalm\Testing\assertType('\\Illuminate\\View\\View', $_alsoMissing);
} \Psalm\Testing\assertType('\\Illuminate\\View\\View', $_missing);

// first() is in ProducerReturnTypeHandler::FAMILIES' method list too — the same
// ordering requirement applies to it, not only to make().
$_firstMissing = \Illuminate\Support\Facades\View::first(['definitely-missing-a', 'definitely-missing-b']); // error: MissingView "None of the views 'definitely-missing-a', 'definitely-missing-b' were found in any of the registered view paths"
                                                                      \Psalm\Testing\assertType('\\Illuminate\\View\\View', $_firstMissing);
?>
