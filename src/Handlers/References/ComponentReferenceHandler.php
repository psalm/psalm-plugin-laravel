<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\References;

use Illuminate\View\Component;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\Codebase\CodeUseGraph;
use Psalm\LaravelPlugin\Blade\ComponentViewRegistry;
use Psalm\LaravelPlugin\Blade\ReadSetResolver;
use Psalm\LaravelPlugin\Handlers\Views\ComponentRenderData;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\Plugin\EventHandler\AfterFileAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterFileAnalysisEvent;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * What Laravel does with a Blade class component that some code names (a compiled `<x-alert>` tag, `Alert::class`):
 * `Component::resolve()` constructs it, and its view reads the public members that `Component::data()` hands over.
 * All of them count as read when the view, or what the view reads, is not known. That includes every run without
 * Blade analysis.
 *
 * The edges are: code that names the component => `Alert::resolve` => constructor and members. The class node cannot
 * be their source. `Component::render()` is abstract and external, so Psalm reaches the render() of every component,
 * used or not, and with it the class: what only an unused component calls would never be reported. `Alert::resolve` is
 * a node of its own, because `Component` declares the method, and each reference to the class is repeated for it.
 *
 * Accepted gaps, still reported:
 *  - what a component uses, and the members it inherits, when only `<x-dynamic-component>` renders it, only tags use
 *    it and Blade analysis is off, or only the body of a trait names it (depending on the order of the files);
 *  - a member that only `@aware` of a nested component reads;
 *  - a member read through a variable that render() fills with `$this` (`['item' => $this]`), unless the template
 *    declares its type with a raw `@var`, or through a name that Blade owns (`$component`, `$loop`).
 *
 * Not reported: an unread member whose name the template declares or binds itself (`@props`, a local variable).
 *
 * A server that keeps the graph between runs records new edges only for the files it analyses again, so a change of a
 * template alone has no effect until it restarts. A command line run always starts with an empty graph.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2660
 * @internal
 */
final class ComponentReferenceHandler implements AfterFileAnalysisInterface
{
    #[\Override]
    public static function afterAnalyzeFile(AfterFileAnalysisEvent $event): void
    {
        $codebase = $event->getCodebase();
        $file = $event->getFileStorage();

        foreach (self::components($codebase, $file->classlikes_in_file) as $component) {
            self::recordMembers($codebase, $component, $file->file_path);
        }

        $graph = $codebase->code_use_graph;
        foreach (self::components($codebase, $file->referenced_classlikes) as $component) {
            $class = \strtolower($component->name);
            $resolve = CodeUseGraph::functionLikeNode(self::resolveId($component));
            foreach ($graph->getReferencingNodes(CodeUseGraph::classNode($class), CodeUseGraph::EDGE_USE) as $source => $_) {
                if (CodeUseGraph::getOwnerClass($source) !== $class) {
                    $graph->addEdge($source, $resolve);
                }
            }
        }
    }

    private static function recordMembers(Codebase $codebase, ClassLikeStorage $component, string $filePath): void
    {
        $resolve = new Context();
        $resolve->calling_method_id = self::resolveId($component);

        // The path ties the node to the file, so a server drops its edges when the component changes.
        $codebase->addReferenceToClass(\strtolower($component->name), null, $resolve, $filePath);
        IndirectMethodReferenceHandler::recordContainerResolution(
            $codebase,
            $resolve,
            $filePath,
            new Union([new TNamedObject($component->name)]),
        );

        $view = ComponentViewRegistry::viewNameFor($component->name);
        $reads = $view === null ? null : ReadSetResolver::reads($view);
        foreach (ComponentRenderData::membersReadBy($codebase, $component, $reads) as $member) {
            IndirectMethodReferenceRecorder::record($codebase, $resolve, $member, true);
        }
    }

    /**
     * @param array<string, string> $classes
     * @return list<ClassLikeStorage>
     * @psalm-mutation-free
     */
    private static function components(Codebase $codebase, array $classes): array
    {
        $components = [];
        foreach ($classes as $class) {
            $storage = ClassLineage::storage($codebase, $class);
            if ($storage instanceof ClassLikeStorage
                && !$storage->abstract
                && isset($storage->parent_classes[\strtolower(Component::class)])
            ) {
                $components[] = $storage;
            }
        }

        return $components;
    }

    /**
     * @return lowercase-string
     * @psalm-mutation-free
     */
    private static function resolveId(ClassLikeStorage $component): string
    {
        return \strtolower($component->name) . '::resolve';
    }
}
