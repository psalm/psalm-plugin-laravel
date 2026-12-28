<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Blade;

use Illuminate\View\ViewName;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\Internal\MethodIdentifier;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\LaravelPlugin\Handlers\Views\ComponentRenderData;
use Psalm\LaravelPlugin\Handlers\Views\FrameworkViewData;
use Psalm\LaravelPlugin\Handlers\Views\ViewClassProperties;
use Psalm\LaravelPlugin\Internal\Ast\ClassMethodResolver;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * Which compiled shadow is the own view of a Blade class component, and the variables
 * `Component::data()` hands that view when the component is rendered as `<x-…>` (#1804).
 *
 * Built once at `AfterCodebasePopulated` (class storage is complete, workers not yet forked) from
 * Psalm's own storage and the declaring `render()`'s AST. A view is typed only when ALL of these
 * hold, anything else leaves it on the prelude's `mixed`:
 *
 *  - exactly one non-abstract `Component` subclass maps to the template, through a `render()` whose
 *    whole body is `return view('lit', …)` / `view()->make('lit', …)` / `View::make('lit', …)` /
 *    `$this->view('lit', …)` / `'lit'`, with literal-keyed data arrays, and whose `$this->view()`
 *    is still `Component::view()`;
 *  - no other project or tagged component's `render()` outside that shape spells the same view name;
 *  - a compiled `<x-…>` tag somewhere renders that class ({@see ComponentTagCollector}): the
 *    `data()` keys only exist on that path, never on a manual `$component->render()`;
 *  - no compiled template renders the view by name (`@include`, `@each`, `@extends`,
 *    `@component('view')`), which hands it none of the `data()` keys;
 *  - the key set is knowable ({@see ComponentRenderData::guaranteedFor()}).
 *
 * Then each guaranteed key is seeded, except a key `render()` itself passes (path A and B disagree
 * on it), a literal named-slot name (a caller's slot overrides the key), an ambient or
 * slot-owned name, and a name the template declares itself.
 *
 * Every view any component's `render()` may name, seeded or not, also gets each `@props` entry the
 * prelude typed from its literal default reset to `mixed`.
 *
 * A project `Livewire\Component` subclass (#1935) claims its `render()`'s view in the same set, so
 * a second claim or a by-name render still leaves it `mixed`. It needs no tag (Livewire always
 * calls `render()`), statements may precede `render()`'s only `return`, and its keys subtract
 * nothing (Livewire merges the public properties after them). The view is seeded with those
 * properties ({@see FrameworkViewData::livewireProperties()}) and `$this` as the component.
 *
 * Static because Psalm instantiates event handlers itself and hands them no plugin state.
 *
 * @internal
 */
final class ComponentViewRegistry
{
    private const COMPONENT = 'illuminate\view\component';

    private const VIEW_FACADE = 'illuminate\support\facades\view';

    /** Set by `ManagesComponents::componentData()` after `data()`, so never `data()`'s to type. */
    private const SLOT_OWNED = ['slot' => true, '__laravel_slots' => true];

    /** @var array<array-key, true> lowercased classes a compiled tag renders */
    private static array $tagRendered = [];

    /** @var array<array-key, true> literal named-slot names any compiled template passes */
    private static array $namedSlots = [];

    /** @var array<array-key, true> view names any compiled template renders by name */
    private static array $renderedByName = [];

    /** @var array<string, non-empty-array<string, Union>> shadow path => variable name => type */
    private static array $seeds = [];

    /** @var array<string, array<string, list<string>>> shadow path => variable name => property ids */
    private static array $propertyIds = [];

    /** @var array<string, string> lowercased component class => the view its render() returns */
    private static array $viewNames = [];

    /**
     * @param array<array-key, true> $tagRenderedClasses lowercased class => true
     * @param array<array-key, true> $namedSlots         slot name => true
     * @param array<array-key, true> $renderedByName     view name => true
     */
    public static function registerTagUsage(array $tagRenderedClasses, array $namedSlots, array $renderedByName): void
    {
        self::$tagRendered = $tagRenderedClasses;
        self::$namedSlots = $namedSlots;
        self::$renderedByName = $renderedByName;
    }

    /**
     * @return non-empty-array<string, Union>|null variable name (without $) => type
     */
    public static function seedFor(string $shadowPath): ?array
    {
        return self::$seeds[$shadowPath] ?? null;
    }

    /**
     * The property nodes a class component's own view reads its variables from (taint only; see
     * {@see ViewTaintBridge}).
     *
     * @return array<string, list<string>> variable name => property ids
     */
    public static function propertyIdsFor(string $shadowPath): array
    {
        return self::$propertyIds[$shadowPath] ?? [];
    }

    /** The one compiled view that render() of a class component returns, null when it is not known. */
    public static function viewNameFor(string $class): ?string
    {
        return self::$viewNames[\strtolower($class)] ?? null;
    }

    public static function build(Codebase $codebase): void
    {
        self::$seeds = [];
        self::$propertyIds = [];
        self::$viewNames = [];
        // Not skipped without a single `<x-…>` tag: a class's own view still needs its `@props`
        // defaults undone below, whichever way it is rendered.
        $templates = ViewReferenceRegistry::templates();

        /** @var array<string, array<string, array{0: ClassLikeStorage, 1: array<array-key, true>}>> $byTemplate template path => class => [storage, render() keys] */
        $byTemplate = [];
        /** @var array<string, list<ClassLikeStorage>> $exposing template path => every class whose render() names it */
        $exposing = [];
        /** @var array<string, true> $contested template path => true */
        $contested = [];

        foreach (\array_keys(self::$renderedByName) as $viewName) {
            $templatePath = $templates[$viewName] ?? null;

            if ($templatePath !== null) {
                $contested[$templatePath] = true;
            }
        }

        /** @var array<string, array{0: string, 1: array<array-key, true>|null, 2: bool}|null> $views declaring class (and flavour) => [view name, render() keys, calls $this->view()] */
        $views = [];
        /** @var array<string, true> $claimed template path => true, every view a component's render() may name */
        $claimed = [];
        /** @var array<string, true> $rivals template path => true, spelled by a render() outside the recognised shape */
        $rivals = [];

        foreach (ClassLikeStorageProvider::getAll() as $storage) {
            $livewire = isset($storage->parent_classes[FrameworkViewData::LIVEWIRE]);

            if ($storage->abstract || (!$livewire && !isset($storage->parent_classes[self::COMPONENT]))) {
                continue;
            }

            $render = $storage->declaring_method_ids['render'] ?? null;

            if (!$render instanceof MethodIdentifier) {
                continue;
            }

            $declaring = \strtolower($render->fq_class_name);

            if ($declaring === self::COMPONENT) {
                continue;
            }

            // An untagged component matters only as a rival claim on a project template; one from a
            // package renders that package's own views, so its file is not worth a parse. A Livewire
            // component is never tag-rendered: only a project one is read.
            if (!isset(self::$tagRendered[\strtolower($storage->name)]) && !self::declaredInProject($codebase, $render)) {
                continue;
            }

            // Keyed by flavour too: a trait's render() can serve both, read differently by each.
            $viewKey = $livewire ? $declaring . '#livewire' : $declaring;

            if (!\array_key_exists($viewKey, $views)) {
                $views[$viewKey] = self::renderedView($codebase, $render, $templates, $rivals, $livewire);
            }

            $view = $views[$viewKey];
            $templatePath = $view === null ? null : ($templates[$view[0]] ?? null);

            if ($view === null || $templatePath === null) {
                continue;
            }

            $claimed[$templatePath] = true;

            // An inherited `$this->view()` runs the CONCRETE class's view(), which may be overridden.
            if ($view[2] && !self::componentOwnsView($storage)) {
                $contested[$templatePath] = true;

                continue;
            }

            // render()'s keys shadow nothing: Livewire merges the public properties after them.
            if ($livewire) {
                $byTemplate[$templatePath][\strtolower($storage->name)] = [$storage, []];

                continue;
            }

            // Taint needs only the view: the public properties reach it whatever render() passes.
            $exposing[$templatePath][] = $storage;
            self::$viewNames[\strtolower($storage->name)] = $view[0];

            // Unknown render() keys may shadow any property, so typing would guess.
            if ($view[1] === null) {
                $contested[$templatePath] = true;

                continue;
            }

            $byTemplate[$templatePath][\strtolower($storage->name)] = [$storage, $view[1]];
        }

        $contested += $rivals;
        $claimed += $rivals;

        $shadowPaths = [];

        foreach (ShadowRegistry::shadowPaths() as $shadowPath) {
            $entry = ShadowRegistry::entryFor($shadowPath);

            if ($entry instanceof ShadowEntry) {
                $shadowPaths[$entry->templatePath] = $shadowPath;
            }
        }

        $parser = new ContractParser();

        foreach (\array_keys($claimed) as $templatePath) {
            $shadowPath = $shadowPaths[$templatePath] ?? null;
            $source = $shadowPath === null ? null : ShadowRegistry::templateSource($templatePath);
            $defaults = [];

            // `data()` and `render()`'s own data reach a class's view before `@props` falls back to a
            // default, so no literal default may type it (#1828); seeding `mixed` undoes the prelude's.
            foreach ($source === null ? [] : $parser->parseDeclarations($source)->vars as $name => $var) {
                if ($var->defaultType !== null) {
                    $defaults[$name] = Type::getMixed();
                }
            }

            if ($shadowPath !== null && $defaults !== []) {
                self::$seeds[$shadowPath] = $defaults;
            }
        }

        // Taint, not typing: every class whose `render()` names the view hands it its public properties,
        // contested or not, so two classes sharing a view each contribute theirs. `componentData()`
        // overwrites the slot names with the rendered slot, so a property of that name never arrives.
        foreach ($exposing as $templatePath => $classes) {
            $shadowPath = $shadowPaths[$templatePath] ?? null;

            if ($shadowPath === null) {
                continue;
            }

            foreach ($classes as $storage) {
                foreach (ComponentRenderData::exposedPropertyIds($codebase, $storage) as $name => $id) {
                    if (!isset(self::SLOT_OWNED[$name])) {
                        self::$propertyIds[$shadowPath][$name][] = $id;
                    }
                }
            }
        }

        foreach ($byTemplate as $templatePath => $claims) {
            $shadowPath = $shadowPaths[$templatePath] ?? null;

            // Two classes rendering one view hand it different data (whether or not they share a
            // render()); seeding either would be a guess.
            if ($shadowPath === null || isset($contested[$templatePath]) || \count($claims) !== 1) {
                continue;
            }

            [$storage, $renderKeys] = \reset($claims);

            if (!isset($storage->parent_classes[FrameworkViewData::LIVEWIRE]) && !isset(self::$tagRendered[\strtolower($storage->name)])) {
                continue;
            }

            $vars = self::seedVariables($codebase, $storage, $renderKeys, $templatePath, $parser);

            $vars += self::$seeds[$shadowPath] ?? [];

            if ($vars !== []) {
                self::$seeds[$shadowPath] = $vars;
            }
        }
    }

    public static function reset(): void
    {
        self::$tagRendered = [];
        self::$namedSlots = [];
        self::$renderedByName = [];
        self::$seeds = [];
        self::$propertyIds = [];
        self::$viewNames = [];
    }

    /**
     * @param array<array-key, true> $renderKeys
     *
     * @return array<string, Union>
     */
    private static function seedVariables(
        Codebase $codebase,
        ClassLikeStorage $storage,
        array $renderKeys,
        string $templatePath,
        ContractParser $parser,
    ): array {
        $source = ShadowRegistry::templateSource($templatePath);
        $livewire = isset($storage->parent_classes[FrameworkViewData::LIVEWIRE]);
        $guaranteed = $livewire
            ? FrameworkViewData::livewireProperties($codebase, $storage, seed: true)
            : ComponentRenderData::guaranteedFor($codebase, $storage);

        if ($source === null || $guaranteed === null) {
            return [];
        }

        // `extract()` never sets `$this`, but a Livewire view runs in a closure bound to its
        // component. The seed handler and the relocator rely on only that seed holding `$this`.
        if ($livewire) {
            $guaranteed = ['this' => new Union([new TNamedObject($storage->name)])] + $guaranteed;
        } else {
            unset($guaranteed['this']);
        }

        $contract = $parser->parseDeclarations($source)->vars;
        $raw = \array_flip(ContractParser::rawDeclaredNames($source));
        $vars = [];

        foreach ($guaranteed as $name => $type) {
            if (isset($renderKeys[$name])
                || (!$livewire && isset(self::$namedSlots[$name]))
                || isset(self::SLOT_OWNED[$name])
                || isset(PreludeBuilder::AMBIENT_TYPES[$name])
                || isset($contract[$name])
                || isset($raw[$name])
            ) {
                continue;
            }

            // renderablesAsString() rebuilds the union: keep a Livewire seed's lenient null.
            $vars[$name] = ViewClassProperties::renderablesAsString($type, $codebase)
                ->setProperties(['ignore_nullable_issues' => $type->ignore_nullable_issues]);
        }

        return $vars;
    }

    /**
     * The view a declaring `render()` returns, the keys its own data arrays pass, and whether it
     * goes through `$this->view()`. Null when the body is anything but one recognised `return` (a
     * Livewire body may run statements before its only one); then any known view name it spells is
     * marked contested, since that render may hand the same view other data.
     *
     * @param array<array-key, string> $templates view name => template path
     * @param array<string, true>      $contested template path => true, appended to
     *
     * @return array{0: string, 1: array<array-key, true>|null, 2: bool}|null
     */
    private static function renderedView(Codebase $codebase, MethodIdentifier $render, array $templates, array &$contested, bool $livewire): ?array
    {
        $resolved = ClassMethodResolver::resolve($codebase, $render);

        if ($resolved === null) {
            return null;
        }

        $stmts = $resolved['classMethod']->stmts ?? [];
        $returns = $livewire && \count($stmts) > 1 ? (new NodeFinder())->findInstanceOf($stmts, Stmt\Return_::class) : $stmts;
        // The body's last statement: a lone return nested in a closure or a block is not render()'s.
        $only = \count($returns) === 1 ? \end($stmts) : null;
        $view = $only instanceof Stmt\Return_ && $only->expr instanceof Expr ? self::viewOf($codebase, $only->expr, $resolved['methodStorage']->location?->file_path) : null;

        if ($view !== null) {
            return $view;
        }

        foreach ((new NodeFinder())->findInstanceOf($stmts, String_::class) as $string) {
            $templatePath = $templates[self::normalized($string->value)] ?? null;

            if ($templatePath !== null) {
                $contested[$templatePath] = true;
            }
        }

        return null;
    }

    /**
     * @return array{0: string, 1: array<array-key, true>|null, 2: bool}|null
     */
    private static function viewOf(Codebase $codebase, Expr $expr, ?string $filePath): ?array
    {
        // `Component::resolveView()` treats a returned string naming an existing view as that view.
        if ($expr instanceof String_) {
            $name = self::normalized($expr->value);

            // Unlike a Factory call, resolveView() does not normalize: a name the finder rejects for
            // having more than one `::` renders as inline Blade, not as the view normalize() would name.
            return $name === '' || \substr_count(\trim($expr->value), '::') > 1 ? null : [$name, [], false];
        }

        $viaThis = $expr instanceof Expr\MethodCall
            && self::isNamed($expr->name, 'view')
            && $expr->var instanceof Expr\Variable
            && $expr->var->name === 'this';

        $recognised = $viaThis
            || ($expr instanceof Expr\FuncCall && self::isViewHelper($codebase, $expr, $filePath))
            || ($expr instanceof Expr\StaticCall
                && $expr->class instanceof Name
                && \strtolower(self::resolvedName($expr->class)) === self::VIEW_FACADE
                && self::isNamed($expr->name, 'make'))
            // `view()->make(…)`: the helper's no-argument form returns the factory.
            || ($expr instanceof Expr\MethodCall
                && self::isNamed($expr->name, 'make')
                && $expr->var instanceof Expr\FuncCall
                && $expr->var->args === []
                && self::isViewHelper($codebase, $expr->var, $filePath));

        $args = $recognised && $expr instanceof Expr\CallLike ? self::viewArgs($expr) : null;

        return $args === null ? null : [$args[0], $args[1], $viaThis];
    }

    /**
     * Name, data, and merge-data arguments, positional only. The keys are null when a data argument
     * is not a literal array: the view is still known, its data is not.
     *
     * @return array{0: string, 1: array<array-key, true>|null}|null
     */
    private static function viewArgs(Expr\CallLike $call): ?array
    {
        if ($call->isFirstClassCallable()) {
            return null;
        }

        $args = $call->getRawArgs();

        if ($args === [] || \count($args) > 3) {
            return null;
        }

        $keys = [];

        foreach ($args as $position => $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return null;
            }

            if ($position === 0) {
                if (!$arg->value instanceof String_ || self::normalized($arg->value->value) === '') {
                    return null;
                }

                continue;
            }

            if (!$arg->value instanceof Expr\Array_) {
                $keys = null;

                continue;
            }

            foreach ($arg->value->items as $item) {
                if ($item->unpack || !$item->key instanceof String_) {
                    $keys = null;

                    continue 2;
                }

                if ($keys !== null) {
                    $keys[$item->key->value] = true;
                }
            }
        }

        $name = $args[0];

        return $name instanceof Arg && $name->value instanceof String_ ? [self::normalized($name->value->value), $keys] : null;
    }

    /** The key Laravel's view finder looks the name up by: `components/alert` is `components.alert`. */
    private static function normalized(string $viewName): string
    {
        return \trim(ViewName::normalize($viewName));
    }

    /** The global `view()` helper, not a same-named function of the calling namespace. */
    private static function isViewHelper(Codebase $codebase, Expr\FuncCall $call, ?string $filePath): bool
    {
        if (!$call->name instanceof Name || \strtolower($call->name->getLast()) !== 'view') {
            return false;
        }

        /** @psalm-var ?string $resolved */
        $resolved = $call->name->getAttribute('resolvedName');

        if (\is_string($resolved)) {
            return \strtolower(\ltrim($resolved, '\\')) === 'view';
        }

        if ($call->name->isFullyQualified() || $call->name->isQualified()) {
            return \strtolower($call->name->toString()) === 'view';
        }

        /** @psalm-var ?string $namespaced */
        $namespaced = $call->name->getAttribute('namespacedName');

        if (!\is_string($namespaced) || \strtolower(\ltrim($namespaced, '\\')) === 'view') {
            return true;
        }

        $functionId = \strtolower(\ltrim($namespaced, '\\'));

        // Psalm resolves the same call in that file through its own and included declarations, then stubbed ones;
        // the booted app is in this process, so a function it declared at runtime (a `require`d helper) counts too.
        if ($codebase->functions->hasStubbedFunction($functionId) || \function_exists($functionId)) {
            return false;
        }

        try {
            $declared = $filePath === null
                || isset($codebase->file_storage_provider->get($filePath)->declaring_function_ids[$functionId]);
        } catch (\InvalidArgumentException) {
            $declared = true;
        }

        return !$declared;
    }

    /**
     * @psalm-mutation-free
     */
    private static function componentOwnsView(ClassLikeStorage $storage): bool
    {
        $view = $storage->declaring_method_ids['view'] ?? null;

        return $view instanceof MethodIdentifier && \strtolower($view->fq_class_name) === self::COMPONENT;
    }

    /**
     * @psalm-mutation-free
     */
    private static function declaredInProject(Codebase $codebase, MethodIdentifier $render): bool
    {
        try {
            $file = $codebase->classlike_storage_provider->get(\strtolower($render->fq_class_name))->location?->file_path;
        } catch (\InvalidArgumentException) {
            return false;
        }

        return $file !== null && $codebase->config->isInProjectDirs($file);
    }

    private static function resolvedName(Name $name): string
    {
        /** @psalm-var ?string $resolved */
        $resolved = $name->getAttribute('resolvedName');

        return \is_string($resolved) ? \ltrim($resolved, '\\') : $name->toString();
    }

    private static function isNamed(Expr|Identifier $name, string $lowercase): bool
    {
        return $name instanceof Identifier && $name->toLowerString() === $lowercase;
    }
}
