<?php declare(strict_types=1);

// View::make()/file()/first() and Factory::make()/file()/first() are narrowed to the
// concrete \Illuminate\View\View, so concrete-only methods (renderSections, withErrors,
// getPath, setPath, getFactory, getEngine, fragments) resolve without errors.

$_view = \Illuminate\Support\Facades\View::make('welcome');
                                                             

$_fragment = \Illuminate\Support\Facades\View::make('welcome')->fragment('x'); \Psalm\Testing\assertType('\\Illuminate\\View\\View', $_view);
                                                  

function _diFactory(\Illuminate\View\Factory $factory): void {
    $_make = $factory->make('welcome');
                                                                 

    $_file = $factory->file(__FILE__); \Psalm\Testing\assertType('\\Illuminate\\View\\View', $_make);
                                                                 

    $_first = $factory->first(['welcome', 'also-missing']); \Psalm\Testing\assertType('\\Illuminate\\View\\View', $_file);
                                                                   \Psalm\Testing\assertType('\\Illuminate\\View\\View', $_first);
} \Psalm\Testing\assertType('string', $_fragment);

function _concreteOnlyMethods(\Illuminate\View\Factory $factory): void {
    $_sections = $factory->make('welcome')->renderSections();
                                                     

    $_path = $factory->make('welcome')->getPath(); \Psalm\Testing\assertType('array', $_sections);
                                                  

    $factory->make('welcome')->withErrors([]); \Psalm\Testing\assertType('string', $_path);
    $factory->make('welcome')->setPath('/tmp/other.blade.php');

    $_factory = $factory->make('welcome')->getFactory();
                                                                       

    $_engine = $factory->make('welcome')->getEngine(); \Psalm\Testing\assertType('\\Illuminate\\View\\Factory', $_factory);
                                                                               

    $factory->make('welcome')->fragments(); \Psalm\Testing\assertType('\\Illuminate\\Contracts\\View\\Engine', $_engine);
}
?>
