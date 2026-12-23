<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

// View::make()/file()/first() and Factory::make()/file()/first() are narrowed to the
// concrete \Illuminate\View\View, so concrete-only methods (renderSections, withErrors,
// getPath, setPath, getFactory, getEngine, fragments) resolve without errors.

$_view = \Illuminate\Support\Facades\View::make('welcome');

$_fragment = \Illuminate\Support\Facades\View::make('welcome')->fragment('x');
assertType('\\Illuminate\\View\\View', $_view);

function _diFactory(\Illuminate\View\Factory $factory): void {
    $_make = $factory->make('welcome');

    $_file = $factory->file(__FILE__);
    assertType('\\Illuminate\\View\\View', $_make);

    $_first = $factory->first(['welcome', 'also-missing']);
    assertType('\\Illuminate\\View\\View', $_file);
    assertType('\\Illuminate\\View\\View', $_first);
}
assertType('string', $_fragment);

function _concreteOnlyMethods(\Illuminate\View\Factory $factory): void {
    $_sections = $factory->make('welcome')->renderSections();

    $_path = $factory->make('welcome')->getPath();
    assertType('array', $_sections);

    $factory->make('welcome')->withErrors([]);
    assertType('string', $_path);
    $factory->make('welcome')->setPath('/tmp/other.blade.php');

    $_factory = $factory->make('welcome')->getFactory();

    $_engine = $factory->make('welcome')->getEngine();
    assertType('\\Illuminate\\View\\Factory', $_factory);

    $factory->make('welcome')->fragments();
    assertType('\\Illuminate\\Contracts\\View\\Engine', $_engine);
}
?>
