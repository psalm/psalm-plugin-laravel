<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Validation;

use Psalm\Type\Union;

/**
 * Represents the resolved type and taint information for a single validated field.
 *
 * @psalm-immutable
 */
final readonly class ResolvedRule
{
    /**
     * @param Union $type              The inferred Psalm type for the validated value
     * @param list<string> $removedTaints TaintKind strings (e.g. TaintKind::INPUT_HTML) that this rule escapes
     * @param bool  $nullable          Whether the 'nullable' modifier was present
     * @param bool  $sometimes         Whether the field may be absent from validated output
     * @param bool  $required          Whether 'required' (or similar presence rule) was present
     * @param bool  $hasIntegerRule    Whether an explicit 'integer' rule was present
     * @param bool  $excluded          Whether an exclude/exclude_if/exclude_unless/exclude_with/exclude_without rule was present
     * @param bool  $hasAcceptedRule   Whether an explicit unconditional 'accepted' rule was present (not accepted_if)
     * @param bool  $hasDeclinedRule   Whether an explicit unconditional 'declined' rule was present (not declined_if)
     * @param Union|null $rawType      The type of the field in the request itself, when it differs from `$type`:
     *                                 only the validated output leaves out the keys that no rule lists
     * @param bool  $returnedWhole     Whether nested rules leave the validated value whole, unlisted keys included: the
     *                                 field or a dotted ancestor has a rule that isn't a plain `array` / `list`. A level
     *                                 is closed again by {@see allowsOnly()}
     * @param bool  $unreadable        Stands for a parent rule that can't be read: it only opens the shape, and says
     *                                 nothing about presence or type
     * @param list<list<string>> $arrayKeys The keys each `array:k1,k2` rule of the field allows
     */
    public function __construct(
        public Union $type,
        public array $removedTaints,
        public bool $nullable,
        public bool $sometimes,
        public bool $required = false,
        public bool $hasIntegerRule = false,
        public bool $excluded = false,
        public bool $hasAcceptedRule = false,
        public bool $hasDeclinedRule = false,
        public ?Union $rawType = null,
        public bool $returnedWhole = false,
        public bool $unreadable = false,
        public array $arrayKeys = [],
    ) {}

    /**
     * Whether an `array:` rule rejects every key but these, so validated data has no other.
     *
     * @param array<array-key, mixed> $properties
     *
     * @psalm-mutation-free
     */
    public function allowsOnly(array $properties): bool
    {
        foreach ($this->arrayKeys as $keys) {
            if (\array_diff($keys, \array_keys($properties)) === []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the rule unconditionally guarantees that the field will be
     * present in the validated output — `required` / `present` / `accepted`
     * / `declined` without a `sometimes` override, and without an
     * exclude/exclude_if/exclude_unless/exclude_with/exclude_without rule
     * (Laravel's Validator skips the field's other rules entirely once an
     * unconditional `exclude` fires, so no presence/type guarantee survives).
     *
     * Source of truth for the gate that drives both type narrowing and
     * taint escape on `$this->input('key')` / `$this->key` reads: the two
     * paths must agree, otherwise users can see narrowed types without
     * matching taint behaviour (or vice-versa).
     *
     * @psalm-mutation-free
     */
    public function guaranteesPresence(): bool
    {
        return $this->required && !$this->sometimes && !$this->excluded;
    }
}
