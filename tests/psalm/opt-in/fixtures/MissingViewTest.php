<?php declare(strict_types=1);

// Missing views via view() helper — should emit MissingView
view('nonexistent'); // error: MissingView "View 'nonexistent' not found in any of the registered view paths"
view('emails.welcom'); // error: MissingView "View 'emails.welcom' not found in any of the registered view paths"

// A trailing spread must not swallow the diagnostic — the literal first
// argument is still checkable (only a leading spread hides it)
/** @psalm-var list<array<string, mixed>> $spreadData */
$spreadData = [];
view('missing-with-spread', ...$spreadData); // error: MissingView "View 'missing-with-spread' not found in any of the registered view paths"

// Reordered named arguments: the view name is not the first written argument
view(data: ['a' => 1], view: 'named-reordered-missing'); // error: MissingView "View 'named-reordered-missing' not found in any of the registered view paths"
view(mergeData: [], view: 'named-reordered-missing-2', data: []); // error: MissingView "View 'named-reordered-missing-2' not found in any of the registered view paths"

// The same named order with an existing view — reading the wrong slot must not emit
view(data: ['a' => 1], view: 'welcome');

// A named argument the handler does not read, placed first, with the view positional
view('named-positional-missing', mergeData: ['a' => 1]); // error: MissingView "View 'named-positional-missing' not found in any of the registered view paths"

// No arguments — returns factory, should not emit
view();

// Namespaced views — should be skipped even if not found
view('mail::html.header');
view('notifications::email');

// Direct Factory::make() — should emit MissingView
function test_factory_make(\Illuminate\View\Factory $factory): void {
    $factory->make('nonexistent-direct'); // error: MissingView "View 'nonexistent-direct' not found in any of the registered view paths"
}

// View facade — should emit MissingView (handler registers for facade classes)
\View::make('nonexistent-facade'); // error: MissingView "View 'nonexistent-facade' not found in any of the registered view paths"
\Illuminate\Support\Facades\View::make('nonexistent-fqcn'); // error: MissingView "View 'nonexistent-fqcn' not found in any of the registered view paths"

// View facade with valid views — should not emit
\View::make('welcome');
\Illuminate\Support\Facades\View::make('welcome');

// Laravel's finder trims the name, so a padded literal renders `welcome`
view(' welcome ');

// Namespaced views via facade — should be skipped even if not found
\View::make('mail::html.header');
\Illuminate\Support\Facades\View::make('notifications::email');
?>
