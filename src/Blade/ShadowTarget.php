<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Blade;

use Psalm\CodeLocation\Raw;

/**
 * One resolved shadow: its manifest entry plus everything needed to build a location on the
 * template that produced it. Resolving a shadow path means a registry hit AND a readable template,
 * so the two travel together rather than being re-checked at each use.
 *
 * A taint journey crosses files, so the remap resolves a target per journey step, not once per
 * issue — which is why the lookup lives behind a value object instead of the handler's locals.
 *
 * @internal
 *
 * @psalm-immutable
 */
final class ShadowTarget
{
    /** What a component tag's attribute merge and strip compile to (see ShadowIssueRelocator::isGeneratedAttributesCheck()) */
    public const COMPILED_ATTRIBUTES_CHECK = 'isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag';

    /**
     * Whether the template itself writes {@see self::COMPILED_ATTRIBUTES_CHECK}, as Blade rewrites it. Looked
     * for once here, with $attributesFromTag only: the relocator asks for each issue on that check, and the
     * search reads the whole template.
     */
    public readonly bool $templateWritesAttributesCheck;

    /**
     * @param string $templateSource   the template's bytes, which a `Raw` location indexes into
     * @param string $templateName     the display name Psalm's reporters print for the template
     * @param bool   $isComponentView  {@see PreludeBuilder::isComponentView()} on $templateSource, or
     *                                 a view {@see ComponentViewRegistry} seeds; computed once here
     *                                 rather than per issue in the relocator
     * @param string $markerPrefix     the prefix the shadow's marker comments actually carry, from
     *                                 {@see ShadowRegistry::markerPrefixFor()}. Passed in rather
     *                                 than derived from $templateSource: the prefix is a salted hash
     *                                 of the template, and $templateSource is read at relocation
     *                                 time, so a template edited since the compile would yield a
     *                                 prefix matching nothing in the shadow.
     * @param bool   $attributesFromTag {@see PreludeBuilder::declaresTagAttributes()} on the shadow
     */
    public function __construct(
        public readonly ShadowEntry $entry,
        public readonly string $templateSource,
        public readonly string $templateName,
        public readonly bool $isComponentView,
        private readonly string $markerPrefix,
        public readonly bool $attributesFromTag = false,
    ) {
        $this->templateWritesAttributesCheck = $attributesFromTag
            && TemplateSnippetMatcher::occursInWithRawTextRewrites(self::COMPILED_ATTRIBUTES_CHECK, $templateSource, $markerPrefix);
    }

    public function markerPrefix(): string
    {
        return $this->markerPrefix;
    }

    /** Template line a shadow line came from; 0 for prelude lines and anything the marker pass could not map. */
    public function templateLineFor(int $shadowLine): int
    {
        return $this->entry->lineMap[$shadowLine] ?? 0;
    }

    /**
     * A location covering that template line, or null when the template has no such line.
     *
     * @psalm-mutation-free
     */
    public function locationFor(int $templateLine): ?Raw
    {
        return TemplateLocation::atLine($this->entry->templatePath, $this->templateName, $this->templateSource, $templateLine);
    }
}
