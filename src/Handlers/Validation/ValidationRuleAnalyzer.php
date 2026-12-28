<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Validation;

use PhpParser\Node;
use Psalm\DocComment;
use Psalm\Exception\DocblockParseException;
use Psalm\Internal\Analyzer\ProjectAnalyzer;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\Type;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Atomic\TFalse;
use Psalm\Type\Atomic\TFloat;
use Psalm\Type\Atomic\TInt;
use Psalm\Type\Atomic\TIntRange;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TLiteralInt;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNumericString;
use Psalm\Type\Atomic\TTrue;
use Psalm\Type\TaintKind;
use Psalm\Type\TaintKindGroup;
use Psalm\Type\Union;

/**
 * Reads validation rules from FormRequest classes or inline validate() calls,
 * parses rule strings, and resolves them to Psalm types and taint escape bitmasks.
 *
 * Mirrors the architecture of {@see \Psalm\LaravelPlugin\Handlers\Console\CommandDefinitionAnalyzer}:
 * reads AST from source files, walks class hierarchy, caches results.
 */
final class ValidationRuleAnalyzer
{
    /**
     * Synthetic segment prefix used by extractRulePairsFromArrayNode to encode
     * a custom Rule object (e.g. `new EmailWithDnsRule()` or `X::make(...)`)
     * as a string segment consumable by resolveRuleSegments. Rule names in
     * Laravel cannot contain a colon followed by a backslash-separated FQN,
     * so there is no collision risk with real rule names.
     */
    private const CLASS_SEGMENT_PREFIX = 'class:';

    /**
     * Synthetic segment prefix carrying an already-resolved taint-escape kind
     * list (comma-separated), used for closure rules whose
     * `@psalm-taint-escape` docblock has no addressable class name to look up
     * later. Psalm 6 taints are `list<string>`, so the payload is the kind
     * names themselves rather than Psalm 7's OR-ed bitmask. Same collision
     * argument as {@see CLASS_SEGMENT_PREFIX}: no Laravel rule is named
     * `escape-kinds`.
     */
    private const ESCAPE_SEGMENT_PREFIX = 'escape-kinds:';

    /**
     * Authoritative taint-escape table for first-party Laravel rule classes
     * whose object form carries the same safety guarantees as their string-rule
     * equivalent in {@see ruleToRemovedTaints()}. Consulted before any class
     * docblock lookup — Laravel's own Rule classes do not and should not carry
     * `@psalm-taint-escape` annotations.
     *
     * Keys are lowercase FQNs (matching {@see classRuleRemovedTaints()}'s
     * cache-key convention). Any class not listed here falls through to the
     * user-authored docblock path and contributes 0 unless annotated.
     */
    private const FIRST_PARTY_RULE_ESCAPES = [
        // Mirrors the 'email' string rule: Laravel's email validators reject
        // raw whitespace and control characters, so the value is safe for
        // header/cookie sinks. Other taints (HTML, SQL, …) are preserved.
        'illuminate\\validation\\rules\\email' => [TaintKind::INPUT_HEADER, TaintKind::INPUT_COOKIE],
        // Mirrors the 'numeric' string rule: the value contains no meta-chars.
        'illuminate\\validation\\rules\\numeric' => TaintKindGroup::ALL_INPUT,
        // Mirrors the 'in:' string rule: whitelist-bounded values.
        'illuminate\\validation\\rules\\in' => TaintKindGroup::ALL_INPUT,
        // Mirrors the 'date' / 'date_format' string rules: the object form
        // always emits at least one of those via Rules\Date::__toString(),
        // and every fluent method on Rules\Date (format, past, future,
        // beforeToday, between, …) returns $this and only adds
        // before/after/before_or_equal/after_or_equal constraints — all of
        // which are themselves ALL_INPUT-escaped in ruleToRemovedTaints().
        'illuminate\\validation\\rules\\date' => TaintKindGroup::ALL_INPUT,
        // Mirrors the 'enum' synthetic segment: when validation succeeds, the
        // validated value is necessarily a developer-declared case backing
        // value (a source-code constant — same trust model as Rule::in([...])).
        // UnitEnum scalar input is rejected outright by Enum::passes() because
        // the rule short-circuits when the enum has no `tryFrom`, so no value
        // reaches the sink either way for pure UnitEnums. The escape is
        // therefore sound for both branches. Covers the fallback class: path
        // when the enum class argument isn't statically resolvable (e.g.
        // `new Enum($variable)`).
        'illuminate\\validation\\rules\\enum' => TaintKindGroup::ALL_INPUT,
    ];

    /**
     * Map from {@see \Illuminate\Validation\Rule} facade method name to the
     * concrete `Illuminate\Validation\Rules\*` class it returns. Drives the
     * fluent-builder resolution in {@see resolveRuleObjectClassName()}.
     *
     * Only methods whose return class is a single, stable `Rules\*` type are
     * listed. `Rule::when()`, `Rule::unique()`, `Rule::exists()`,
     * `Rule::dimensions()`, etc. are intentionally excluded because their
     * output has no value-shape guarantee that would warrant taint escape.
     *
     * Method-name keys are lowercased (PHP method lookup is case-insensitive).
     * Values are stored as exact-case FQNs; the lowercase form used by
     * {@see FIRST_PARTY_RULE_ESCAPES} is derived in {@see classRuleRemovedTaints()}.
     */
    private const RULE_FACADE_METHOD_RETURN_CLASS = [
        'email' => \Illuminate\Validation\Rules\Email::class,
        'in' => \Illuminate\Validation\Rules\In::class,
        'notin' => \Illuminate\Validation\Rules\NotIn::class,
        'numeric' => \Illuminate\Validation\Rules\Numeric::class,
        'date' => \Illuminate\Validation\Rules\Date::class,
        'enum' => \Illuminate\Validation\Rules\Enum::class,
    ];

    /**
     * Lowercased FQN of the Rule facade, pre-computed to avoid calling
     * {@see \strtolower()} on a class constant for every resolved static call.
     * Kept as a companion to {@see RULE_FACADE_METHOD_RETURN_CLASS}.
     */
    private const RULE_FACADE_LOWER_FQN = 'illuminate\\validation\\rule';

    /** @var array<string, array<string, ResolvedRule>|null> */
    private static array $cache = [];

    /**
     * Lowercase FQNs of the {@see $cache} entries whose rule map is open (see {@see extractRulePairsFromArrayNode()}).
     *
     * @var array<string, true>
     */
    private static array $openRuleMaps = [];

    /**
     * Per-class cache of the deduplicated `@psalm-taint-escape` taint kinds
     * read from a Rule class's own docblock. Keyed by lowercase FQN.
     *
     * @var array<string, list<string>>
     */
    private static array $classTaintCache = [];

    public static function reset(): void
    {
        self::$cache = [];
        self::$openRuleMaps = [];
        self::$classTaintCache = [];
    }

    /**
     * All input-related taint kinds — delegates to Psalm's own canonical list.
     *
     * Using TaintKindGroup::ALL_INPUT (Psalm 6 public API) avoids duplicating
     * the list and automatically picks up any new INPUT_* kinds added in
     * future Psalm 6.x releases.
     *
     * @return list<string>
     * @psalm-pure
     */
    public static function allInputTaints(): array
    {
        return TaintKindGroup::ALL_INPUT;
    }

    /**
     * Get resolved rules for a FormRequest subclass by reading its rules() method from AST.
     *
     * @param class-string $formRequestClass
     * @param-out bool $open whether fields beyond the returned ones may be validated (see
     *     {@see extractRulePairsFromArrayNode()})
     * @return array<string, ResolvedRule>|null  field => ResolvedRule, null if unresolvable
     */
    public static function getRulesForFormRequest(string $formRequestClass, ?bool &$open = null): ?array
    {
        $cacheKey = \strtolower($formRequestClass);

        if (\array_key_exists($cacheKey, self::$cache)) {
            $open = isset(self::$openRuleMaps[$cacheKey]);

            return self::$cache[$cacheKey];
        }

        $rawRules = self::extractRulesFromClass($formRequestClass, $open);

        if ($open) {
            self::$openRuleMaps[$cacheKey] = true;
        }

        return self::$cache[$cacheKey] = $rawRules === null ? null : self::resolveRules($rawRules, $open);
    }

    /**
     * Parse rules from an inline validate() call's `$rules` argument: the one at `$rulesPosition` (0 for
     * `validate()`, 1 for `validateWithBag()`) or the one named `rules`, wherever a named call put it.
     *
     * Expects the argument to be an array literal with string keys.
     *
     * `self::` rule keys resolve against `$contextClass`, the class calling validate().
     *
     * @param list<Node\Arg> $args
     * @param-out bool $open whether fields beyond the returned ones may be validated (see
     *     {@see extractRulePairsFromArrayNode()})
     * @return array<string, ResolvedRule>|null
     */
    public static function getRulesFromValidateArgs(
        array $args,
        int $rulesPosition = 0,
        ?string $contextClass = null,
        ?bool &$open = null,
    ): ?array {
        $open = false;
        $rulesExpr = ArgUtil::byNameOrPosition($args, $rulesPosition, 'rules')?->value;

        if (!$rulesExpr instanceof Node\Expr\Array_) {
            return null;
        }

        $rawRules = self::extractRulePairsFromArrayNode($rulesExpr, $contextClass, $open);

        if ($rawRules === null) {
            return null;
        }

        return self::resolveRules($rawRules, $open);
    }

    /**
     * What the rules of an inline validate() call prove about each top-level key of the array it returns:
     * key => removed taints, or null when they don't name every key.
     *
     * Apart from {@see getRulesFromValidateArgs()}, which drops the rules it can't read: a type may miss a field,
     * but a missed field here would lose its taint. So a field with an unreadable rule removes nothing. Neither does
     * a key with nested rules (`items.*.id`): Laravel returns unlisted data beside them unless the key has an
     * `array` rule and the nested rules match the input.
     *
     * @param list<Node\Arg> $args
     *
     * @return array<string, list<string>>|null
     */
    public static function getRemovedTaintsFromValidateArgs(array $args, int $rulesPosition, ?string $contextClass): ?array
    {
        $rulesExpr = ArgUtil::byNameOrPosition($args, $rulesPosition, 'rules')?->value;

        if (!$rulesExpr instanceof Node\Expr\Array_) {
            return null;
        }

        $rawRules = self::extractRulePairsFromArrayNode($rulesExpr, $contextClass, $open) ?? [];
        $removedTaints = [];

        foreach ($rulesExpr->items as $item) {
            $key = $item?->key;
            $field = $key instanceof Node\Expr ? self::literalRuleKey($key, $contextClass) : null;

            // `*` stands for keys the client chooses, `\.` for a dot in the key itself
            if ($field === null || \str_starts_with($field, '*') || \str_contains($field, '\\')) {
                return null;
            }

            $root = \explode('.', $field, 2)[0];
            $removedTaints[$root] = \array_values(\array_intersect(
                $removedTaints[$root] ?? self::allInputTaints(),
                $root === $field ? self::resolveRuleSegments($rawRules[$field] ?? [])->removedTaints : [],
            ));
        }

        return $removedTaints;
    }

    /**
     * Look up a resolved rule for an accessor key, with a fallback for
     * indexed access to wildcard-array-shaped fields.
     *
     * `resolveRules()` stores the element rule of a `'field.*'` pattern under
     * the parent key `'field'` (so a whole-array read like
     * `$request->input('field')` resolves directly). An indexed read
     * (`$request->input('field.0')`) arrives with the full dotted key; when
     * the exact-key lookup misses, strip a single trailing `.\d+` segment and
     * retry under the parent key. That covers the leaf-wildcard case
     * highlighted in issue #838 — bulk-input endpoints (mass invite, tag
     * arrays, address-book import) where `'field.*'` is the idiomatic rule.
     *
     * The fallback is deliberately scoped to one trailing numeric segment.
     * Nested wildcards (`'addresses.*.email'` accessed as
     * `'addresses.0.email'`) and wildcards with non-numeric segments
     * (`'preferences.*.email'` accessed as `'preferences.us-west.email'`)
     * are out of scope — see issue #838's "Out of scope" section. The
     * nested case is locked in by
     * `SafeInlineValidateNestedWildcardKnownLimitation.phpt` so any future
     * deeper-walk implementation is a deliberate, reviewed change.
     *
     * Narrow-case soundness note: on a scalar rule like
     * `'phone' => 'digits:10'`, a dotted read `$request->input('phone.0')`
     * would also strip to `'phone'` and apply the scalar rule's escape.
     * Laravel's `input()` with a dotted key on a scalar field returns
     * `null` at runtime, so no actual validated data flows through the
     * sink in that construction — there is no practical exploitation
     * vector for the false-negative direction, and the precision cost of
     * tracking wildcard origin in the rule map isn't worth it today.
     *
     * @param array<string, ResolvedRule> $rules
     *
     * @psalm-pure
     */
    public static function lookupRuleByKey(array $rules, string $key): ?ResolvedRule
    {
        $rule = $rules[$key] ?? null;

        if ($rule !== null) {
            return $rule;
        }

        // Hot path: this runs for every keyed accessor read where rules exist.
        // Hand-rolled scan beats `preg_match('/^(.+)\.\d+$/')`: the vast majority
        // of keys (any without a numeric trailing segment) bail out on the cheap
        // last-char check before any allocation. Equivalent to the regex:
        // require at least one char before the last '.', and a 1+ digit suffix.
        $lastDot = \strrpos($key, '.');

        if ($lastDot === false || $lastDot === 0) {
            return null;
        }

        $suffix = \substr($key, $lastDot + 1);

        if ($suffix === '' || !\ctype_digit($suffix)) {
            return null;
        }

        return $rules[\substr($key, 0, $lastDot)] ?? null;
    }

    /**
     * Resolves a list of rule segments (already split from pipe-delimited or array format)
     * into a ResolvedRule with inferred type, taint escape bitmask, and modifier flags.
     *
     * @param list<string> $segments
     */
    public static function resolveRuleSegments(
        array $segments,
        bool $returnedWhole = false,
        bool $openMap = false,
    ): ResolvedRule {
        $arrayKeys = [];
        $type = null;
        /** @var list<string> $removedTaints */
        $removedTaints = [];
        $nullable = false;
        $sometimes = false;
        $required = false;
        // Numeric-range accumulator; order-independent (min:1|integer == integer|min:1).
        $hasNumericRule = false;
        $lower = null;
        $upper = null;
        // Explicit 'integer' rule only (narrower than $hasNumericRule above) —
        // gates integer()'s int-component extraction: 'numeric'/'accepted'/etc.
        // can produce int-family atoms without forcing the raw value to be
        // int-formatted, so (int) casting it isn't lossless.
        $hasIntegerRule = false;
        // exclude* rule present — see guaranteesPresence()'s docblock.
        $excluded = false;
        // Explicit unconditional 'accepted'/'declined' rule only (not the
        // _if variants) — gates boolean()'s literal-precision narrowing in
        // ValidatedTypeHandler::resolveSelfBoolean(). #1234 follow-up item 6.
        $hasAcceptedRule = false;
        $hasDeclinedRule = false;

        foreach ($segments as $segment) {
            $segment = \trim($segment);

            if ($segment === '') {
                continue;
            }

            // Synthetic segment for a custom Rule object. Contributes only to
            // the taint escape set — the rule's runtime behavior (type,
            // nullable, required) is opaque to the plugin.
            if (\str_starts_with($segment, self::CLASS_SEGMENT_PREFIX)) {
                $removedTaints = \array_values(\array_unique(\array_merge(
                    $removedTaints,
                    self::classRuleRemovedTaints(
                        \substr($segment, \strlen(self::CLASS_SEGMENT_PREFIX)),
                    ),
                )));

                continue;
            }

            // Synthetic segment for an annotated closure rule. The kind list was
            // already resolved at extraction time — a closure has no name to
            // look up here.
            if (\str_starts_with($segment, self::ESCAPE_SEGMENT_PREFIX)) {
                // Only names from the built-in kind set are ours. A malformed
                // payload yields nothing and falls through to the normal rule
                // path, so a userland rule that happens to be named
                // `escape-kinds` degrades to an unknown (no-op) rule instead of
                // silently erasing taint kinds.
                $kinds = \array_values(\array_intersect(
                    \explode(',', \substr($segment, \strlen(self::ESCAPE_SEGMENT_PREFIX))),
                    self::knownTaintKinds(),
                ));

                if ($kinds !== []) {
                    $removedTaints = \array_values(\array_unique(\array_merge($removedTaints, $kinds)));

                    continue;
                }
            }

            [$ruleName, $ruleParam] = self::splitRule($segment);

            if ($ruleName === 'array' && $ruleParam !== null) {
                $arrayKeys[] = \explode(',', $ruleParam);
            }

            // Modifiers
            if ($ruleName === 'nullable') {
                $nullable = true;

                continue;
            }

            if ($ruleName === 'sometimes') {
                $sometimes = true;

                continue;
            }

            // Unconditional presence rules — field is guaranteed to exist in validated() output.
            // Conditional variants (required_if, present_with, accepted_if, etc.) depend on
            // runtime conditions we cannot evaluate statically — they don't guarantee presence.
            // Keep in sync with Laravel's validation rules in Illuminate\Validation\Concerns\ValidatesAttributes.
            if (\in_array($ruleName, ['required', 'present', 'accepted', 'declined'], true)) {
                $required = true;
            }

            // Bare 'accepted'/'declined' only — accepted_if/declined_if are
            // conditional, so the literal they'd otherwise authorize isn't
            // guaranteed either way.
            if ($ruleName === 'accepted') {
                $hasAcceptedRule = true;
            }

            if ($ruleName === 'declined') {
                $hasDeclinedRule = true;
            }

            // exclude/exclude_if/exclude_unless/exclude_with/exclude_without —
            // simple prefix match (Laravel has no other rule name starting with
            // "exclude"). Any of these present, unconditionally or not, means
            // the Validator may skip this field's other rules entirely once it
            // fires — so presence can no longer be treated as guaranteed.
            if (\str_starts_with($ruleName, 'exclude')) {
                $excluded = true;
            }

            // Gate: min/max/etc. are overloaded (string length, array count,
            // file size) elsewhere — only narrow when integer/numeric is present.
            if ($ruleName === 'integer' || $ruleName === 'numeric') {
                $hasNumericRule = true;
            }

            if ($ruleName === 'integer') {
                $hasIntegerRule = true;
            }

            [$lower, $upper] = self::accumulateRangeBound($ruleName, $ruleParam, $lower, $upper);

            // Type-bearing rules (first one wins for type, all accumulate taint)
            $ruleType = self::ruleToType($ruleName, $ruleParam);

            if ($ruleType instanceof Union && !$type instanceof Union) {
                $type = $ruleType;
            }

            $removedTaints = \array_values(\array_unique(\array_merge(
                $removedTaints,
                self::ruleToRemovedTaints($ruleName),
            )));
        }

        // Default: if no type rule matched, return mixed (don't narrow)
        $type ??= Type::getMixed();

        if ($hasNumericRule) {
            $type = self::applyNumericRangeNarrowing($type, $lower, $upper);
        }

        // nullable modifier: add null to type union
        if ($nullable) {
            $type = Type::combineUnionTypes($type, Type::getNull());
        }

        return new ResolvedRule(
            $type,
            $removedTaints,
            $nullable,
            $sometimes,
            $required,
            $hasIntegerRule,
            $excluded,
            $hasAcceptedRule,
            $hasDeclinedRule,
            returnedWhole: $returnedWhole,
            // An open rule map closes nothing
            arrayKeys: $openMap ? [] : $arrayKeys,
        );
    }

    /**
     * Laravel looks for the exact strings: `array:a,b` or `Array` don't limit the value to the listed children.
     *
     * @param list<string> $segments
     *
     * @psalm-pure
     */
    private static function keepsUnlisted(array $segments): bool
    {
        return !\in_array('array', $segments, true) && !\in_array('list', $segments, true);
    }

    /**
     * Whether `$key` or a dotted ancestor of it has a rule that isn't a plain `array` / `list`, so Laravel returns the
     * value at `$key` with its unlisted keys (`Validator::validated()`). A null entry is a rule that can't be read.
     *
     * @param array<string, list<string>|null> $rawRules
     *
     * @psalm-pure
     */
    private static function isReturnedWhole(array $rawRules, string $key): bool
    {
        while (true) {
            if (\array_key_exists($key, $rawRules) && self::keepsUnlisted($rawRules[$key] ?? [])) {
                return true;
            }

            $dot = \strrpos($key, '.');

            if ($dot === false) {
                return false;
            }

            $key = \substr($key, 0, $dot);
        }
    }

    /**
     * Replaces the bare `int` atomic with the accumulated range; float/
     * numeric-string untouched. Exact-class match (not `instanceof`) since
     * TLiteralInt/TIntRange extend TInt — an earlier rule's literal
     * (accepted/boolean) would otherwise get widened instead of kept.
     *
     * @psalm-pure
     */
    private static function applyNumericRangeNarrowing(Union $type, ?int $lower, ?int $upper): Union
    {
        if ($lower === null && $upper === null) {
            return $type;
        }

        // Conflicting bounds (min:5|max:3) — keep the un-ranged type.
        if ($lower !== null && $upper !== null && $lower > $upper) {
            return $type;
        }

        $rangeAtomic = $lower !== null && $lower === $upper
            ? new TLiteralInt($lower)
            : new TIntRange($lower, $upper);

        $atomics = [];

        foreach ($type->getAtomicTypes() as $atomic) {
            $atomics[] = $atomic::class === TInt::class ? $rangeAtomic : $atomic;
        }

        return new Union($atomics);
    }

    /**
     * Folds one range rule into [lower, upper]. A malformed param
     * ({@see intLiteralParam()}) is skipped, not an abort.
     *
     * @return array{0: ?int, 1: ?int}
     * @psalm-pure
     */
    private static function accumulateRangeBound(string $rule, ?string $param, ?int $lower, ?int $upper): array
    {
        return match ($rule) {
            'min', 'gte' => [self::tightenLower($lower, self::intLiteralParam($param)), $upper],
            'max', 'lte' => [$lower, self::tightenUpper($upper, self::intLiteralParam($param))],
            // gt/lt are exclusive — shift one step in (PHP_INT_MAX/MIN guarded).
            'gt' => [self::tightenLower($lower, self::exclusiveLowerBound($param)), $upper],
            'lt' => [$lower, self::tightenUpper($upper, self::exclusiveUpperBound($param))],
            'size' => self::accumulateExactBound($param, $lower, $upper),
            'between' => self::accumulateBetweenBound($param, $lower, $upper),
            default => [$lower, $upper],
        };
    }

    /** @psalm-pure */
    private static function exclusiveLowerBound(?string $param): ?int
    {
        $value = self::intLiteralParam($param);

        return $value === null || $value === \PHP_INT_MAX ? null : $value + 1;
    }

    /** @psalm-pure */
    private static function exclusiveUpperBound(?string $param): ?int
    {
        $value = self::intLiteralParam($param);

        return $value === null || $value === \PHP_INT_MIN ? null : $value - 1;
    }

    /**
     * size:N sets both bounds to N.
     *
     * @return array{0: ?int, 1: ?int}
     * @psalm-pure
     */
    private static function accumulateExactBound(?string $param, ?int $lower, ?int $upper): array
    {
        $value = self::intLiteralParam($param);

        if ($value === null) {
            return [$lower, $upper];
        }

        return [self::tightenLower($lower, $value), self::tightenUpper($upper, $value)];
    }

    /**
     * between:A,B — exactly two comma-separated integer literals, else skipped.
     *
     * @return array{0: ?int, 1: ?int}
     * @psalm-pure
     */
    private static function accumulateBetweenBound(?string $param, ?int $lower, ?int $upper): array
    {
        if ($param === null) {
            return [$lower, $upper];
        }

        $parts = \explode(',', $param);

        if (\count($parts) !== 2) {
            return [$lower, $upper];
        }

        $min = self::intLiteralParam($parts[0]);
        $max = self::intLiteralParam($parts[1]);

        if ($min === null || $max === null) {
            return [$lower, $upper];
        }

        return [self::tightenLower($lower, $min), self::tightenUpper($upper, $max)];
    }

    /**
     * Larger of the two; an absent bound loses to a present one.
     *
     * @psalm-pure
     */
    private static function tightenLower(?int $current, ?int $candidate): ?int
    {
        if ($candidate === null) {
            return $current;
        }

        return $current === null ? $candidate : \max($current, $candidate);
    }

    /**
     * Smaller of the two; an absent bound loses to a present one.
     *
     * @psalm-pure
     */
    private static function tightenUpper(?int $current, ?int $candidate): ?int
    {
        if ($candidate === null) {
            return $current;
        }

        return $current === null ? $candidate : \min($current, $candidate);
    }

    /**
     * Integer-literal param, or null (e.g. `1.5`, `gt:other_field`).
     *
     * @psalm-pure
     */
    private static function intLiteralParam(?string $param): ?int
    {
        if ($param === null || \preg_match('/^-?\d+$/', $param) !== 1) {
            return null;
        }

        $value = (int) $param;

        // Reject non-round-tripping params: an overflowing digit string
        // (e.g. lt:9223372036854775808, one past PHP_INT_MAX) silently
        // saturates via the cast instead of erroring, which would produce a
        // wrong bound. Also rejects leading-zero forms (min:007) — no bound
        // contributed is sound, just slightly less precise.
        if ((string) $value !== $param) {
            return null;
        }

        return $value;
    }

    /**
     * Map a validation rule name to a Psalm type.
     *
     * Adding a new rule = adding one line to this match.
     */
    private static function ruleToType(string $rule, ?string $param): ?Union
    {
        return match ($rule) {
            'string' => Type::getString(),
            'integer' => new Union([new TInt(), new TNumericString()]),
            'numeric' => new Union([new TInt(), new TFloat(), new TNumericString()]),
            'decimal', 'digits', 'digits_between' => new Union([new TNumericString()]),
            // Laravel's boolean rule accepts: true, false, 0, 1, '0', '1'
            'boolean' => self::booleanRuleType(),
            // Laravel's accepted rule accepts: 'yes', 'on', 1, '1', true
            'accepted' => self::acceptedRuleType(),
            // Laravel's declined rule accepts: 'no', 'off', 0, '0', false
            'declined' => self::declinedRuleType(),
            'array' => new Union([
                new TArray([Type::getArrayKey(), Type::getMixed()]),
            ]),
            'list' => new Union([
                Type::getListAtomic(Type::getMixed()),
            ]),
            'file', 'image', 'mimes', 'mimetypes' => new Union([
                new TNamedObject(\Illuminate\Http\UploadedFile::class),
            ]),
            'in' => self::inRuleToLiteralUnion($param),
            'enum' => self::enumRuleToType($param),
            'uuid',
            'ulid',
            'alpha',
            'alpha_num',
            'alpha_dash',
            'hex_color',
            'mac_address',
            'date',
            'date_format',
            'before',
            'before_or_equal',
            'after',
            'after_or_equal',
            'date_equals',
            'timezone',
            'email',
            'url',
            'active_url',
            'ip',
            'ipv4',
            'ipv6',
            'json',
            => Type::getString(),
            default => null,
        };
    }

    /**
     * Map a validation rule name to a list of escaped taint kinds.
     *
     * Returns the set of taint kinds that this rule makes safe.
     * Adding a new rule = adding one line to this match.
     *
     * @return list<string>
     * @psalm-pure
     */
    private static function ruleToRemovedTaints(string $rule): array
    {
        return match ($rule) {
            // Safe across every INPUT_* kind. Two distinct rationales feed
            // into this same arm:
            //   1. Character-constrained rules (integer, numeric, boolean,
            //      uuid, alpha*, hex_color, date*, timezone, …) — values
            //      cannot contain any meta-characters that matter to known
            //      input sinks.
            //   2. Whitelist / provenance rules ('in', 'enum') — the
            //      validated value is one of a fixed set of developer-
            //      authored whitelist values (source-code constants), so it
            //      is trusted by provenance regardless of content. The
            //      per-rule inline comments below spell the rationale out
            //      where it's non-obvious.
            'integer',
            'numeric',
            'boolean',
            'decimal',
            'digits',
            'digits_between',
            // not accepted_if/declined_if: any value passes while their condition does not hold
            'accepted',
            'declined',
            'uuid',
            'ulid',
            'alpha',
            'alpha_num',
            'alpha_dash',
            'hex_color',
            'mac_address',
            'date',
            'date_format',
            'before',
            'before_or_equal',
            'after',
            'after_or_equal',
            'date_equals',
            'timezone',
            'in',
            // Enum rule (synthetic `enum:FQN` segment): the validated value is
            // necessarily one of the developer-declared case backing values —
            // i.e. a source-code constant. Same trust model as Rule::in([...]):
            // we treat developer-authored whitelist values as trusted, even
            // when an individual case happens to spell something risky like
            // `case Evil = "'; DROP TABLE--"`. The escape is about provenance
            // (source code, not user input), not a character-level guarantee.
            // Pure UnitEnums never reach a sink via scalar input — passes()
            // short-circuits without `tryFrom` — so the escape is vacuous for
            // that branch and sound on both. Mirrors the 'in' escape.
            'enum',
            => self::allInputTaints(),
            // IP literals: restricted to digits / dots / colons / hex letters.
            // Safe everywhere except SSRF — a syntactically valid IP can still
            // resolve to an internal host (169.254.169.254, 127.0.0.1, ::1, etc.).
            'ip', 'ipv4', 'ipv6' => \array_values(\array_diff(
                self::allInputTaints(),
                [TaintKind::INPUT_SSRF],
            )),
            // Emails: Laravel's email validators reject raw whitespace and control
            // characters, which is sufficient to prevent CRLF header injection in
            // practice. We only escape header (and cookie, which is header-framed)
            // taint — RFC 5322 quoted local parts can still embed quotes, angle
            // brackets and shell meta, so SQL / HTML / LDAP / XPath / SHELL / SSRF
            // taint is preserved.
            // Caveat: RFCValidation technically permits folding whitespace (CRLF+WSP)
            // inside quoted-strings; if that matters, switch the rule to
            // `email:strict` or `email:filter`. The plugin does not yet distinguish
            // these modes, so we take the pragmatic stance.
            'email' => [TaintKind::INPUT_HEADER, TaintKind::INPUT_COOKIE],
            // URLs: filter_var / RFC validation rejects CRLF and raw whitespace,
            // so it's safe for header/cookie sinks. A validated URL is still the
            // primary SSRF vector, and path / query components may carry HTML,
            // SQL, shell, or XPath payloads — those taints are preserved.
            'url', 'active_url' => [TaintKind::INPUT_HEADER, TaintKind::INPUT_COOKIE],
            // file, image, mimes, mimetypes → keep taint (file names/paths/contents are user-controlled)
            // string, json, regex, required, max, min, etc. → keep all taint
            default => [],
        };
    }

    /**
     * Resolve the synthetic `enum:FQN` rule segment to the literal-union type
     * the enum's backing values produce in validated() output.
     *
     * Laravel's `Rules\Enum::passes()` accepts a raw scalar and runs it through
     * `BackingEnum::tryFrom()` without mutating the validator's data, so the
     * value stored in validated() is the original scalar — *not* an enum
     * instance — and its type is exactly the enum's backing type. We narrow
     * further to the literal union of the case backing values, mirroring how
     * `'in:a,b,c'` already narrows whitelist string rules.
     *
     * Unit enums (no `tryFrom`) intentionally fall back to `mixed`: Laravel's
     * `passes()` short-circuits to `false` for any scalar input when
     * `method_exists($type, 'tryFrom')` is false, so the only way a UnitEnum
     * field survives validation is via programmatic `$request->merge(...)`
     * with an instance — that's an enum object, not a `string` case name as
     * the `__toString()` form suggests. Returning `mixed` keeps us sound for
     * both paths until Laravel grows real UnitEnum name-matching.
     *
     * Soundness escapes (return `mixed` or the base backing type):
     *   - Class not resolvable in the codebase (mistyped FQN, scan order race) → mixed.
     *   - Class is not an enum (no `enum_cases`)                                → mixed.
     *   - `enum_type` is set but a case's value can't be resolved (deferred
     *     constant expression, unresolvable docblock)                          → fall back
     *     to the base backing type (`int` or `string`) so we never over-narrow.
     */
    private static function enumRuleToType(?string $param): Union
    {
        if ($param === null || $param === '') {
            return Type::getMixed();
        }

        $enumFqn = \ltrim($param, '\\');

        try {
            $codebase = ProjectAnalyzer::getInstance()->getCodebase();
        } catch (\RuntimeException|\Error) {
            return Type::getMixed();
        }

        try {
            $storage = $codebase->classlike_storage_provider->get(\strtolower($enumFqn));
        } catch (\InvalidArgumentException) {
            return Type::getMixed();
        }

        if ($storage->enum_cases === []) {
            // Either not an enum at all, or an enum with no cases declared yet
            // (rare; the rule is degenerate but harmless — leave as mixed).
            return Type::getMixed();
        }

        $atomics = [];

        if ($storage->enum_type === 'int') {
            foreach ($storage->enum_cases as $case) {
                try {
                    $value = $case->getValue($codebase->classlikes);
                } catch (\UnexpectedValueException) {
                    return Type::getInt();
                }

                if (!$value instanceof TLiteralInt) {
                    return Type::getInt();
                }

                $atomics[] = $value;
            }

            // $atomics is guaranteed non-empty here: enum_cases was verified
            // non-empty above, every loop iteration either returns early or
            // pushes one atomic, so reaching this line means at least one push.
            return new Union($atomics);
        }

        if ($storage->enum_type === 'string') {
            foreach ($storage->enum_cases as $case) {
                try {
                    $value = $case->getValue($codebase->classlikes);
                } catch (\UnexpectedValueException) {
                    return Type::getString();
                }

                if (!$value instanceof TLiteralString) {
                    return Type::getString();
                }

                $atomics[] = $value;
            }

            return new Union($atomics);
        }

        // Pure UnitEnum (enum_type === null): see the soundness note in the
        // docblock — Laravel's Enum rule rejects all scalar UnitEnum input, so
        // any narrowing here would be wrong for one of the runtime paths.
        return Type::getMixed();
    }

    /**
     * Convert an 'in:a,b,c' parameter to a literal string union type.
     */
    private static function inRuleToLiteralUnion(?string $param): Union
    {
        if ($param === null || $param === '') {
            return Type::getString();
        }

        try {
            $values = \explode(',', $param);
            $atomics = \array_map(static fn(string $v): TLiteralString => TLiteralString::make(\trim($v)), $values);

            return new Union($atomics);
        } catch (\UnexpectedValueException|\InvalidArgumentException) {
            // TLiteralString::make() requires Psalm Config to be initialized.
            // When called outside of Psalm analysis context (e.g. unit tests),
            // fall back to a plain string type.
            return Type::getString();
        }
    }

    /**
     * Build the type for Laravel's boolean validation rule.
     *
     * Accepts: true, false, 0, 1, '0', '1'. TLiteralString requires Psalm Config,
     * so we fall back to bool|int when running outside analysis context (unit tests).
     *
     * @psalm-external-mutation-free
     */
    private static function booleanRuleType(): Union
    {
        try {
            return Type::combineUnionTypes(Type::getBool(), new Union([
                new TLiteralInt(0),
                new TLiteralInt(1),
                TLiteralString::make('0'),
                TLiteralString::make('1'),
            ]));
        } catch (\UnexpectedValueException|\InvalidArgumentException) {
            return Type::combineUnionTypes(Type::getBool(), new Union([new TLiteralInt(0), new TLiteralInt(1)]));
        }
    }

    /**
     * Build the type for Laravel's accepted validation rule.
     *
     * Accepts: 'yes', 'on', 1, '1', true, 'true'.
     *
     * @psalm-external-mutation-free
     */
    private static function acceptedRuleType(): Union
    {
        try {
            return new Union([
                new TTrue(),
                new TLiteralInt(1),
                TLiteralString::make('yes'),
                TLiteralString::make('on'),
                TLiteralString::make('1'),
                TLiteralString::make('true'),
            ]);
        } catch (\UnexpectedValueException|\InvalidArgumentException) {
            return Type::combineUnionTypes(Type::getTrue(), new Union([new TLiteralInt(1)]));
        }
    }

    /**
     * Build the type for Laravel's declined validation rule.
     *
     * Accepts: 'no', 'off', 0, '0', false, 'false'.
     *
     * @psalm-external-mutation-free
     */
    private static function declinedRuleType(): Union
    {
        try {
            return new Union([
                new TFalse(),
                new TLiteralInt(0),
                TLiteralString::make('no'),
                TLiteralString::make('off'),
                TLiteralString::make('0'),
                TLiteralString::make('false'),
            ]);
        } catch (\UnexpectedValueException|\InvalidArgumentException) {
            return Type::combineUnionTypes(Type::getFalse(), new Union([new TLiteralInt(0)]));
        }
    }

    /**
     * Split a rule segment into name and optional parameter.
     *
     * 'in:a,b,c' → ['in', 'a,b,c']
     * 'required' → ['required', null]
     * 'max:255'  → ['max', '255']
     *
     * @return array{string, string|null}
     * @psalm-pure
     */
    private static function splitRule(string $segment): array
    {
        $colonPos = \strpos($segment, ':');

        if ($colonPos === false) {
            return [\strtolower($segment), null];
        }

        return [
            \strtolower(\substr($segment, 0, $colonPos)),
            \substr($segment, $colonPos + 1),
        ];
    }

    /**
     * Convert a flat rule map (which may contain wildcards) into resolved rules.
     *
     * Handles single-level wildcards:
     *   'items.*' → wraps in list<T>
     *   'items.*.name' → builds list<array{name: T}>
     *
     * The element shape stays open when a child gets no type of its own (`items.*.tags.*`,
     * `items.*.owner.name`, an unreadable rule), in an open rule map (see
     * {@see extractRulePairsFromArrayNode()}), which may validate children it doesn't list, and when Laravel returns
     * the elements whole (see {@see isReturnedWhole()}).
     *
     * @param array<string, list<string>|null> $rawRules field => rule segments, null for an unreadable parent rule
     * @return array<string, ResolvedRule>
     */
    private static function resolveRules(array $rawRules, bool $open): array
    {
        // Separate top-level fields from wildcard paths
        $topLevel = [];
        // Keyed by parent field name → list of [childField, resolvedRule]
        /** @var array<string, array<string, ResolvedRule>> $wildcardChildren */
        $wildcardChildren = [];
        /** @var array<string, true> $openElements */
        $openElements = [];
        /** @var array<string, ResolvedRule> $wildcardDirect */
        $wildcardDirect = [];

        foreach ($rawRules as $field => $segments) {
            // Not a rule of the result: it says nothing about presence, type or taint
            if ($segments === null) {
                if (!\str_ends_with($field, '.*')) {
                    $topLevel[$field] = new ResolvedRule(Type::getMixed(), [], false, false, returnedWhole: true, unreadable: true);
                }

                continue;
            }

            // 'items.*.name' pattern
            if (\str_contains($field, '.*.')) {
                $dotStarPos = \strpos($field, '.*.');
                \assert($dotStarPos !== false);
                $parent = \substr($field, 0, $dotStarPos);
                $child = \substr($field, $dotStarPos + 3);

                if (!self::givesElementKeyType($field, $segments)) {
                    $openElements[$parent] = true;

                    continue;
                }

                $wildcardChildren[$parent][$child] = self::resolveRuleSegments($segments);

                continue;
            }

            // 'items.*' pattern (direct wildcard element)
            if (\str_ends_with($field, '.*')) {
                $parent = \substr($field, 0, -2);
                $wildcardDirect[$parent] = self::resolveRuleSegments($segments);

                continue;
            }

            // Regular top-level field
            $topLevel[$field] = self::resolveRuleSegments($segments, self::isReturnedWhole($rawRules, $field), $open);
        }

        // Build list types from wildcards
        foreach ($wildcardDirect as $parent => $elementRule) {
            $parentRule = $topLevel[$parent] ?? null;

            $listType = new Union([
                Type::getListAtomic($elementRule->type),
            ]);

            if ($parentRule?->nullable) {
                $listType = Type::combineUnionTypes($listType, Type::getNull());
            }

            $topLevel[$parent] = new ResolvedRule(
                $listType,
                $elementRule->removedTaints,
                $parentRule?->nullable ?? false,
                $parentRule?->sometimes ?? false,
                $parentRule?->required ?? false,
                false,
                $parentRule?->excluded ?? false,
                returnedWhole: self::isReturnedWhole($rawRules, $parent),
            );
        }

        // Build list<array{...}> types from wildcard children
        foreach ($wildcardChildren as $parent => $children) {
            if ($children === []) {
                continue;
            }

            $parentRule = $topLevel[$parent] ?? null;

            /** @var non-empty-array<string, Union> $properties */
            $properties = [];

            foreach ($children as $childField => $childRule) {
                $childType = $childRule->type;

                if (!$childRule->guaranteesPresence()) {
                    $childType = $childType->setPossiblyUndefined(true);
                }

                $properties[$childField] = $childType;
            }

            $nullable = $parentRule->nullable ?? false;
            $openList = self::elementList($properties, true, $nullable);
            $openElement = $open || isset($openElements[$parent])
                || self::isReturnedWhole($rawRules, $parent . '.*')
                && !(($wildcardDirect[$parent] ?? null)?->allowsOnly($properties) ?? false);

            $topLevel[$parent] = new ResolvedRule(
                $openElement ? $openList : self::elementList($properties, false, $nullable),
                // The rules of the children say nothing about the other keys of an element, nor about the client's keys
                [],
                $nullable,
                $parentRule->sometimes ?? false,
                $parentRule->required ?? false,
                false,
                $parentRule->excluded ?? false,
                rawType: $openList,
                returnedWhole: self::isReturnedWhole($rawRules, $parent),
            );
        }

        return $topLevel;
    }

    /**
     * @param non-empty-array<string, Union> $properties
     *
     * @psalm-external-mutation-free
     */
    private static function elementList(array $properties, bool $open, bool $nullable): Union
    {
        $element = TKeyedArray::make($properties, fallback_params: $open ? [Type::getArrayKey(), Type::getMixed()] : null);
        $list = new Union([Type::getListAtomic(new Union([$element]))]);

        return $nullable ? Type::combineUnionTypes($list, Type::getNull()) : $list;
    }

    /**
     * Whether the rule of a wildcard child (`items.*.name`) types a key of the element. Not when it couldn't be read,
     * nor when the child is nested itself (`items.*.owner.name`, `items.*.tags.*`).
     *
     * @param list<string> $segments
     *
     * @psalm-pure
     */
    private static function givesElementKeyType(string $field, array $segments): bool
    {
        return $segments !== [] && \preg_match('/\.\*\..*[.*]/', $field) !== 1;
    }

    /**
     * Extract the rules() method's return array from a FormRequest class AST.
     * Walks the class hierarchy (child → parent) to find the first declaration.
     *
     * @param class-string $formRequestClass
     * @param-out bool $open
     * @return array<string, list<string>|null>|null  field => rule segments, null for a parent rule that can't be read
     */
    private static function extractRulesFromClass(string $formRequestClass, ?bool &$open): ?array
    {
        $open = false;

        try {
            $codebase = ProjectAnalyzer::getInstance()->getCodebase();
        } catch (\RuntimeException|\Error) {
            return null;
        }

        $currentClass = \strtolower($formRequestClass);

        while ($currentClass !== '') {
            try {
                $storage = $codebase->classlike_storage_provider->get($currentClass);
            } catch (\InvalidArgumentException) {
                break;
            }

            $filePath = $storage->location?->file_path;

            if (isset($storage->methods['rules']) && $filePath !== null) {
                try {
                    $statements = $codebase->getStatementsForFile($filePath);
                    $arrayNode = self::findRulesMethodReturn($statements, $storage->name);

                    if ($arrayNode instanceof \PhpParser\Node\Expr\Array_) {
                        // `self::` is the class declaring rules()
                        return self::extractRulePairsFromArrayNode($arrayNode, $storage->name, $open);
                    }
                } catch (\InvalidArgumentException|\UnexpectedValueException) {
                    // File unreadable — fall through to parent
                }
            }

            $currentClass = \strtolower($storage->parent_class ?? '');
        }

        return null;
    }

    /**
     * Walk AST statements to find the rules() method's return array in the given class.
     *
     * @param list<Node\Stmt> $statements
     * @psalm-mutation-free
     */
    private static function findRulesMethodReturn(array $statements, string $className): ?Node\Expr\Array_
    {
        foreach ($statements as $stmt) {
            if ($stmt instanceof Node\Stmt\Namespace_) {
                $result = self::findRulesInNamespace($stmt, $className);

                if ($result instanceof \PhpParser\Node\Expr\Array_) {
                    return $result;
                }

                continue;
            }

            if (!$stmt instanceof Node\Stmt\Class_) {
                continue;
            }

            if (!self::classNameMatches($stmt, $className, '')) {
                continue;
            }

            return self::findRulesReturnInClass($stmt);
        }

        return null;
    }

    /** @psalm-mutation-free */
    private static function findRulesInNamespace(Node\Stmt\Namespace_ $namespace, string $className): ?Node\Expr\Array_
    {
        $namespaceName = $namespace->name?->toString() ?? '';

        foreach ($namespace->stmts as $stmt) {
            if (!$stmt instanceof Node\Stmt\Class_) {
                continue;
            }

            if (!self::classNameMatches($stmt, $className, $namespaceName)) {
                continue;
            }

            return self::findRulesReturnInClass($stmt);
        }

        return null;
    }

    /** @psalm-mutation-free */
    private static function classNameMatches(Node\Stmt\Class_ $class, string $expectedFqcn, string $namespace): bool
    {
        $shortName = $class->name?->toString() ?? '';
        $fqcn = $namespace !== '' ? $namespace . '\\' . $shortName : $shortName;

        return \strtolower($fqcn) === \strtolower($expectedFqcn);
    }

    /**
     * Find the rules() method in a class and extract the returned array expression.
     * Only handles simple cases: a method with a single return statement returning an array literal.
     *
     * @psalm-mutation-free
     */
    private static function findRulesReturnInClass(Node\Stmt\Class_ $class): ?Node\Expr\Array_
    {
        foreach ($class->stmts as $classStmt) {
            if (!$classStmt instanceof Node\Stmt\ClassMethod) {
                continue;
            }

            if (\strtolower($classStmt->name->name) !== 'rules') {
                continue;
            }

            // Walk method body looking for a return statement with an array
            if ($classStmt->stmts === null) {
                return null;
            }

            foreach ($classStmt->stmts as $methodStmt) {
                if ($methodStmt instanceof Node\Stmt\Return_ && $methodStmt->expr instanceof Node\Expr\Array_) {
                    return $methodStmt->expr;
                }
            }

            return null;
        }

        return null;
    }

    /**
     * Convert a PhpParser array expression to field → rule segments pairs.
     *
     * Handles both formats:
     *   'field' => 'required|string'       → ['field' => ['required', 'string']]
     *   'field' => ['required', 'string']  → ['field' => ['required', 'string']]
     *
     * A field keeps the rules of the last item given its key, as PHP does. A spread
     * (`...$overrides`) or a key that can't be told (see {@see literalRuleKey()})
     * may replace any rule written before it, so it drops them all; rules written
     * after it still hold. The map is then open: Laravel validates fields it
     * doesn't list.
     *
     * Not `@psalm-mutation-free` because resolving a Rule object's class name
     * reads `resolvedName` attributes via PhpParser's impure `getAttribute()`.
     *
     * @param-out bool $open
     * @return array<string, list<string>|null>|null null for a parent rule that can't be read
     */
    private static function extractRulePairsFromArrayNode(Node\Expr\Array_ $array, ?string $selfClass, ?bool &$open): ?array
    {
        $rules = [];
        $open = false;
        $roots = [];
        $declared = [];

        foreach ($array->items as $item) {
            if ($item === null) {
                continue;
            }

            // An implicit key (`[..., 'x']`) is above every integer key, so it replaces no field
            if ($item->key === null && !$item->unpack) {
                continue;
            }

            $fieldName = $item->key === null ? null : self::literalRuleKey($item->key, $selfClass);

            if ($fieldName === null) {
                $rules = [];
                $roots = [];
                $declared = [];
                $open = true;

                continue;
            }

            unset($rules[$fieldName]);

            if (\str_starts_with($fieldName, '*')) {
                // The client chooses the keys, beside the listed ones
                $open = true;
            } elseif (!\str_contains($fieldName, '\\')) {
                $roots[\explode('.', $fieldName, 2)[0]] = true;
                $declared[$fieldName] = true;

                // Kept without segments until its rule is read: the element has a key that can't be typed
                if (\str_contains($fieldName, '.*.')) {
                    $rules[$fieldName] = [];
                }
            }

            // Value: string literal → pipe-delimited rules
            if ($item->value instanceof Node\Scalar\String_) {
                $rules[$fieldName] = \explode('|', $item->value->value);

                continue;
            }

            // Value: array of strings → rule segments
            if ($item->value instanceof Node\Expr\Array_) {
                $segments = [];

                foreach ($item->value->items as $ruleItem) {
                    if ($ruleItem === null) {
                        continue;
                    }

                    if ($ruleItem->value instanceof Node\Scalar\String_) {
                        $segments[] = $ruleItem->value->value;

                        continue;
                    }

                    // Closure rule — the body is opaque, so the only escape it
                    // can contribute is the one the developer asserts in a
                    // docblock on the literal.
                    if (self::isClosureLike($ruleItem->value)) {
                        $escapeKinds = self::closureRuleRemovedTaints($ruleItem);

                        if ($escapeKinds !== []) {
                            $segments[] = self::ESCAPE_SEGMENT_PREFIX . \implode(',', $escapeKinds);
                        }

                        continue;
                    }

                    // Rule::in(...) / Rule::notIn(...) / `new In([...])` / `new NotIn([...])`
                    // with statically-extractable string literals — emit the equivalent
                    // 'in:a,b,c' / 'not_in:a,b,c' segment so resolveRuleSegments narrows
                    // the type via the existing string-rule path. Falls through to the
                    // class: segment when the arguments aren't statically resolvable
                    // (variables, enum cases, Arrayable, spread, comma-bearing values, …).
                    $inLikeSegment = self::tryExtractInLikeRuleSegment($ruleItem->value);

                    if ($inLikeSegment !== null) {
                        $segments[] = $inLikeSegment;

                        continue;
                    }

                    // `Rule::enum(EnumClass::class)` / `new Enum(EnumClass::class)` —
                    // emit a synthetic `enum:FQN` segment so resolveRuleSegments can
                    // narrow validated() output to the enum's backing-type literal union
                    // via {@see enumRuleToType()}. Falls through to the class: segment
                    // when the constructor argument is not a static `::class` literal.
                    $enumSegment = self::tryExtractEnumRuleSegment($ruleItem->value);

                    if ($enumSegment !== null) {
                        $segments[] = $enumSegment;

                        continue;
                    }

                    if (self::isFileRuleObject($ruleItem->value)) {
                        $segments[] = 'file';

                        continue;
                    }

                    // Custom Rule object — capture the class FQN so resolveRuleSegments
                    // can OR the class's own @psalm-taint-escape bits into removedTaints.
                    $ruleClassFqn = self::resolveRuleObjectClassName($ruleItem->value);

                    if ($ruleClassFqn !== null) {
                        $segments[] = self::CLASS_SEGMENT_PREFIX . $ruleClassFqn;
                    }
                }

                if ($segments !== []) {
                    $rules[$fieldName] = $segments;
                }

                continue;
            }

            // Value: a bare closure as the whole field rule. Laravel accepts
            // this alongside the array form, so the annotation has to be read
            // here too; the escape is then the field's only rule segment.
            if (self::isClosureLike($item->value)) {
                $escapeKinds = self::closureRuleRemovedTaints($item);

                if ($escapeKinds !== []) {
                    $rules[$fieldName] = [self::ESCAPE_SEGMENT_PREFIX . \implode(',', $escapeKinds)];
                }

                continue;
            }

            // Value is a variable, function call, or unsupported Rule expression — cannot resolve statically
        }

        // A key with no rule that gives it a type is still validated: without segments it is optional and mixed
        foreach ($rules as $fieldName => $segments) {
            if (!\str_contains($fieldName, '.*.') || self::givesElementKeyType($fieldName, $segments)) {
                unset($roots[\explode('.', $fieldName, 2)[0]]);
            }
        }

        foreach (\array_keys($roots) as $root) {
            $rules[$root] = [];
        }

        // A parent whose rule can't be read may be returned whole: record it as null
        foreach (\array_keys($rules) as $key) {
            while (($dot = \strrpos($key, '.')) !== false) {
                $key = \substr($key, 0, $dot);

                if (isset($declared[$key]) && !\array_key_exists($key, $rules)) {
                    $rules[$key] = null;
                }
            }
        }

        return $rules !== [] ? $rules : null;
    }

    /**
     * The field a rules-array key names: a string literal, or a `self::`/`Foo::` class constant whose inferred type
     * is one. Null when it can't be told: `static::` (a subclass can redefine the constant) and `parent::`, and an
     * integer-like top-level key (`'0'`, `'0.name'`), which PHP stores as an int key.
     */
    private static function literalRuleKey(Node\Expr $key, ?string $selfClass): ?string
    {
        if ($key instanceof Node\Scalar\String_) {
            $field = $key->value;
        } elseif (
            $key instanceof Node\Expr\ClassConstFetch
            && $key->class instanceof Node\Name
            && $key->name instanceof Node\Identifier
        ) {
            $field = self::classConstantString($key->class, $key->name->name, $selfClass);
        } else {
            return null;
        }

        if ($field === null) {
            return null;
        }

        $root = \explode('.', $field, 2)[0];

        return (string) (int) $root === $root ? null : $field;
    }

    /** The literal string value of the constant `$class::$name`, or null. */
    private static function classConstantString(Node\Name $class, string $name, ?string $selfClass): ?string
    {
        $className = match ($class->toLowerString()) {
            'self' => $selfClass,
            'static', 'parent' => null,
            default => $class->getAttribute('resolvedName'),
        };

        if (!\is_string($className)) {
            return null;
        }

        try {
            $type = ProjectAnalyzer::getInstance()->getCodebase()->classlike_storage_provider
                ->get(\strtolower($className))
                ->constants[$name]
                ->inferred_type ?? null;
        } catch (\RuntimeException|\InvalidArgumentException) {
            return null;
        }

        return $type?->isSingleStringLiteral() ? $type->getSingleStringLiteral()->value : null;
    }

    /**
     * If the expression is one of:
     *   - `Rule::in(...)`  / `Rule::notIn(...)` static call
     *   - `new \Illuminate\Validation\Rules\In(...)`  / `new NotIn(...)`
     * (optionally wrapped in outer fluent method calls), and the arguments
     * are all string literals, return the equivalent `in:a,b,c` /
     * `not_in:a,b,c` rule segment. Returns null for any unsupported shape.
     *
     * Reusing the string-rule segment funnels both forms through the same
     * {@see inRuleToLiteralUnion()} narrowing and {@see ruleToRemovedTaints()}
     * escape path that `'in:a,b,c'` already takes. Identical taint contribution
     * for `in` (`TaintKind::ALL_INPUT` from both the class table and the rule
     * table) and `not_in` (0 from both) means swapping segment forms cannot
     * regress taint analysis.
     *
     * Forms supported:
     *   - `Rule::in('a', 'b')`         variadic
     *   - `Rule::in('a')`              single
     *   - `Rule::in(['a', 'b'])`       array literal
     *   - `new In(['a', 'b'])`         constructor with array literal
     *   - `new In('a', 'b')`           constructor with variadic-style args
     *     (Laravel's In falls back to `func_get_args()` when the first
     *     argument isn't an array — see Rules\In::__construct).
     *
     * Bails (returns null) for:
     *   - Any non-string-literal argument (variables, enum cases, method calls,
     *     `Arrayable` arguments, …).
     *   - Spread / unpacked args (`Rule::in(...$values)` or `Rule::in([...$x])`).
     *   - Associative array literals (`Rule::in(['a' => 'b'])`).
     *   - Empty argument lists (`Rule::in()`, `Rule::in([])`).
     *   - Values whose `'in:a,b,c'` round-trip is lossy (commas, whitespace
     *     edges, empty strings) — see {@see isLosslessInValue()}.
     */
    private static function tryExtractInLikeRuleSegment(Node\Expr $expr): ?string
    {
        // Unwrap outer fluent calls — same convention as resolveRuleObjectClassName.
        // In and NotIn have no fluent setters in Laravel today (only __construct
        // and __toString), so this loop is defensive future-proofing: a future
        // Laravel version, a user-authored subclass, or a `__call`-magic chain
        // would carry the In/NotIn root through the outer method calls.
        while ($expr instanceof Node\Expr\MethodCall || $expr instanceof Node\Expr\NullsafeMethodCall) {
            $expr = $expr->var;
        }

        $detected = self::detectInLikeRuleRoot($expr);

        if ($detected === null) {
            return null;
        }

        [$ruleName, $args] = $detected;

        $values = self::extractStringLiteralArgs($args);

        if ($values === null) {
            return null;
        }

        return $ruleName . ':' . \implode(',', $values);
    }

    /**
     * Inspect an already-fluent-unwrapped expression and detect whether it is
     * an `in` / `not_in` rule construct in either the `Rule::in(...)` static
     * call form or the `new \Illuminate\Validation\Rules\In(...)` constructor
     * form. Returns the canonical rule name (`'in'` or `'not_in'`) together
     * with the construct's positional argument list, or null when the
     * expression doesn't match either shape.
     *
     * Keeping detection in one place means a future `Rule::between(...)` /
     * `new Between(...)` extension only has to extend two short maps below
     * (the facade-method map and the constructor-FQN map), not duplicate the
     * AST walk.
     *
     * @return array{0: 'in'|'not_in', 1: list<Node\Arg|Node\VariadicPlaceholder|Node\ArgPlaceholder>}|null
     */
    private static function detectInLikeRuleRoot(Node\Expr $expr): ?array
    {
        if (
            $expr instanceof Node\Expr\StaticCall
            && $expr->class instanceof Node\Name
            && $expr->name instanceof Node\Identifier
        ) {
            /** @var string|null $resolved */
            $resolved = $expr->class->getAttribute('resolvedName');

            if (\is_string($resolved) && \strtolower($resolved) === self::RULE_FACADE_LOWER_FQN) {
                $ruleName = match (\strtolower($expr->name->name)) {
                    'in' => 'in',
                    'notin' => 'not_in',
                    default => null,
                };

                if ($ruleName !== null) {
                    return [$ruleName, \array_values($expr->args)];
                }
            }
        }

        if ($expr instanceof Node\Expr\New_ && $expr->class instanceof Node\Name) {
            /** @var string|null $resolved */
            $resolved = $expr->class->getAttribute('resolvedName');

            if (\is_string($resolved)) {
                $ruleName = match (\strtolower($resolved)) {
                    'illuminate\\validation\\rules\\in' => 'in',
                    'illuminate\\validation\\rules\\notin' => 'not_in',
                    default => null,
                };

                if ($ruleName !== null) {
                    return [$ruleName, \array_values($expr->args)];
                }
            }
        }

        return null;
    }

    /**
     * If the expression is `Rule::enum(EnumClass::class)` or
     * `new \Illuminate\Validation\Rules\Enum(EnumClass::class)` (optionally
     * wrapped in outer fluent method calls) whose first argument is a
     * resolvable `::class` literal, return the synthetic `enum:FQN` rule
     * segment. The {@see enumRuleToType()} resolver then narrows the
     * validated() output to the enum's backing-type literal union.
     *
     * The outer fluent unwrap collapses `Rule::enum(X)->only(...)` /
     * `->except(...)` to its `Rule::enum(X)` root, so the emitted segment
     * narrows to the full case set rather than the runtime subset. That's a
     * sound superset (the runtime subset is contained in the full case set,
     * so no false positives reach downstream consumers) and a deliberate
     * trade-off in favour of zero false positives over peak precision.
     *
     * Bails (returns null) for:
     *   - First argument is not a `Class::class` literal (variable, string,
     *     method call, …) → fall through to the class: segment so taint
     *     still escapes via {@see FIRST_PARTY_RULE_ESCAPES}.
     *   - Class reference is not statically resolvable (`$class::class`,
     *     dynamic `::class`).
     */
    private static function tryExtractEnumRuleSegment(Node\Expr $expr): ?string
    {
        // Unwrap fluent calls so `Rule::enum(...)->only(...)` resolves to its
        // `Rule::enum(...)` root. Mirrors tryExtractInLikeRuleSegment().
        while ($expr instanceof Node\Expr\MethodCall || $expr instanceof Node\Expr\NullsafeMethodCall) {
            $expr = $expr->var;
        }

        $args = self::detectEnumRuleArgs($expr);

        if ($args === null || $args === []) {
            return null;
        }

        $firstArg = $args[0];

        if (!$firstArg instanceof Node\Arg || $firstArg->unpack) {
            return null;
        }

        $enumFqn = self::resolveClassConstLiteral($firstArg->value);

        if ($enumFqn === null) {
            return null;
        }

        return 'enum:' . $enumFqn;
    }

    /**
     * Inspect an already-fluent-unwrapped expression and return the positional
     * argument list iff the expression is one of the two Enum-rule construct
     * shapes (`Rule::enum(...)` or `new Illuminate\Validation\Rules\Enum(...)`).
     * Returns null when the expression isn't an enum-rule root.
     *
     * @return list<Node\Arg|Node\VariadicPlaceholder|Node\ArgPlaceholder>|null
     */
    private static function detectEnumRuleArgs(Node\Expr $expr): ?array
    {
        if (
            $expr instanceof Node\Expr\StaticCall
            && $expr->class instanceof Node\Name
            && $expr->name instanceof Node\Identifier
        ) {
            /** @var string|null $resolved */
            $resolved = $expr->class->getAttribute('resolvedName');

            if (
                \is_string($resolved)
                && \strtolower($resolved) === self::RULE_FACADE_LOWER_FQN
                && \strtolower($expr->name->name) === 'enum'
            ) {
                return \array_values($expr->args);
            }
        }

        if ($expr instanceof Node\Expr\New_ && $expr->class instanceof Node\Name) {
            /** @var string|null $resolved */
            $resolved = $expr->class->getAttribute('resolvedName');

            if (\is_string($resolved) && \strtolower($resolved) === 'illuminate\\validation\\rules\\enum') {
                return \array_values($expr->args);
            }
        }

        return null;
    }

    /**
     * A first-party `File` rule object, which always validates `file` first. `File::default()` and `defaults()` are
     * excluded: they return whatever rule the registered callback yields.
     */
    private static function isFileRuleObject(Node\Expr $expr): bool
    {
        while ($expr instanceof Node\Expr\MethodCall || $expr instanceof Node\Expr\NullsafeMethodCall) {
            $expr = $expr->var;
        }

        if (
            !$expr instanceof Node\Expr\New_ && !$expr instanceof Node\Expr\StaticCall
            || !$expr->class instanceof Node\Name
        ) {
            return false;
        }

        /** @var string|null $resolved */
        $resolved = $expr->class->getAttribute('resolvedName');
        $class = \strtolower($resolved ?? '');

        if ($expr instanceof Node\Expr\New_) {
            return $class === 'illuminate\\validation\\rules\\file' || $class === 'illuminate\\validation\\rules\\imagefile';
        }

        if (!$expr->name instanceof Node\Identifier) {
            return false;
        }

        $method = \strtolower($expr->name->name);

        return match ($class) {
            'illuminate\\validation\\rules\\file' => $method === 'types' || $method === 'image',
            self::RULE_FACADE_LOWER_FQN => $method === 'file' || $method === 'imagefile',
            default => false,
        };
    }

    /**
     * Resolve a `ClassName::class` literal to its FQN. Returns null for any
     * other expression (variable `::class`, method call result, plain string).
     *
     * Not `@psalm-mutation-free` because `Node\Name::getAttribute()` reads
     * mutable attribute state on the AST node — same reason
     * {@see resolveRuleObjectClassName()} isn't annotated as pure.
     */
    private static function resolveClassConstLiteral(Node\Expr $expr): ?string
    {
        if (
            !$expr instanceof Node\Expr\ClassConstFetch
            || !$expr->name instanceof Node\Identifier
            || \strtolower($expr->name->name) !== 'class'
            || !$expr->class instanceof Node\Name
        ) {
            return null;
        }

        /** @var string|null $resolved */
        $resolved = $expr->class->getAttribute('resolvedName');

        return \is_string($resolved) ? \ltrim($resolved, '\\') : null;
    }

    /**
     * Extract a list of string literals from a static call's argument list,
     * accepting either variadic strings or a single array-literal of strings.
     *
     * Returns null when the argument list is unsupported (non-string-literal,
     * spread, associative key, empty list) or when any value would lose
     * fidelity through the `'in:a,b,c'` segment encoding.
     *
     * @param list<Node\Arg|Node\VariadicPlaceholder|Node\ArgPlaceholder> $args
     * @return non-empty-list<string>|null
     *
     * @psalm-mutation-free
     */
    private static function extractStringLiteralArgs(array $args): ?array
    {
        if ($args === []) {
            return null;
        }

        // Single array argument: Rule::in(['a', 'b']).
        $first = $args[0];

        if (
            \count($args) === 1
            && $first instanceof Node\Arg
            && !$first->unpack
            && $first->value instanceof Node\Expr\Array_
        ) {
            return self::extractStringLiteralArrayItems($first->value);
        }

        // Variadic / single string args: Rule::in('a', 'b').
        $values = [];

        foreach ($args as $arg) {
            if (
                !$arg instanceof Node\Arg
                || $arg->unpack
                || !$arg->value instanceof Node\Scalar\String_
                || !self::isLosslessInValue($arg->value->value)
            ) {
                return null;
            }

            $values[] = $arg->value->value;
        }

        // The early `$args === []` guard plus a foreach with no early-return
        // guarantees at least one push, so $values is non-empty here.
        return $values;
    }

    /**
     * Walk an array literal's items and collect string-literal values, bailing
     * on any non-string item, spread, associative key, empty list, or value
     * that would lose fidelity through the `'in:a,b,c'` segment encoding.
     *
     * @return non-empty-list<string>|null
     *
     * @psalm-mutation-free
     */
    private static function extractStringLiteralArrayItems(Node\Expr\Array_ $array): ?array
    {
        $values = [];

        foreach ($array->items as $item) {
            if (
                $item === null
                || $item->unpack
                || $item->key !== null
                || !$item->value instanceof Node\Scalar\String_
                || !self::isLosslessInValue($item->value->value)
            ) {
                return null;
            }

            $values[] = $item->value->value;
        }

        return $values === [] ? null : $values;
    }

    /**
     * Filter out values whose meaning would change once funnelled through the
     * `'in:a,b,c'` string-rule encoding. Lossy cases:
     *
     *   - empty string — `'in:'` is parsed as a parameter-less rule, so
     *     `inRuleToLiteralUnion()` returns the unconstrained `string` type
     *     rather than the singleton `''`.
     *   - leading / trailing whitespace — `inRuleToLiteralUnion()` calls
     *     `\trim()` on each comma-separated segment, so `Rule::in([' a'])`
     *     would silently narrow to `'a'`. Laravel preserves whitespace at
     *     runtime (its `__toString()` quotes each value and the parser uses
     *     `str_getcsv()`), so trimming would produce a type that excludes
     *     a value the runtime accepts.
     *   - comma — splits one whitelist entry into multiple narrowed values
     *     (`'a,b'` → `'a'|'b'`). The fluent form is the canonical workaround
     *     for comma-bearing whitelists, so it must round-trip to `mixed`.
     *
     * Bailed values fall through to the existing `class:` segment, which
     * preserves taint behaviour while leaving the type as `mixed`.
     *
     * @psalm-pure
     */
    private static function isLosslessInValue(string $value): bool
    {
        return $value !== '' && !\str_contains($value, ',') && $value === \trim($value);
    }

    /**
     * Resolve the class FQN of a Rule object expression in a rules() array.
     *
     * Recognises, in order:
     *   - `new App\Rules\X()` → `App\Rules\X`
     *   - `App\Rules\X::make(...)` (user-authored static factory) → `App\Rules\X`
     *   - `Illuminate\Validation\Rule::email()` and the other Rule-facade
     *     fluent builders → the concrete `Rules\*` class from
     *     {@see RULE_FACADE_METHOD_RETURN_CLASS}.
     *   - Any chain of the form `<root>->fluent()->fluent()` (including the
     *     nullsafe variant `?->`) where `<root>` is one of the above, by
     *     unwrapping the outer method-call nodes. Laravel's first-party
     *     fluent builders (`Email::preventSpoofing`, `Numeric::between`, …)
     *     return `$this`, so the chain's top-level value is always an
     *     instance of the root's class. User-authored `X::make()->y()`
     *     chains remain best-effort: if `y()` returns a different class
     *     (decorator pattern) the analyzer will read `X`'s docblock, which
     *     is the same soundness caveat as the existing `X::make()` path.
     *
     * For a user-authored `X::make(...)` we read the docblock of `X` itself,
     * which is sound for the common `new self()` / `new static()` factory
     * pattern. The Rule-facade special case bypasses that assumption because
     * `Rule::email()` returns `Rules\Email`, not `Rule` itself.
     *
     * Unmapped Rule-facade methods (`Rule::unique()`, `Rule::exists()`, …)
     * fall back to the `Rule` class itself: the docblock path then finds no
     * `@psalm-taint-escape` and contributes 0 bits. This preserves the
     * presence of the field in the rules map so downstream type inference
     * still narrows `validated()` output for fields guarded only by these
     * builders.
     *
     * Dynamic (`new $class()`) or other unhandled expressions return null,
     * matching the parser limits elsewhere in {@see extractRulePairsFromArrayNode()}.
     */
    private static function resolveRuleObjectClassName(Node\Expr $expr): ?string
    {
        // Unwrap outer fluent calls (standard and nullsafe): chained calls
        // like `Rule::email()->preventSpoofing()` or `Rule::email()?->strict()`
        // resolve to the class of the innermost receiver.
        while ($expr instanceof Node\Expr\MethodCall || $expr instanceof Node\Expr\NullsafeMethodCall) {
            $expr = $expr->var;
        }

        if ($expr instanceof Node\Expr\New_ && $expr->class instanceof Node\Name) {
            /** @var string|null $resolved */
            $resolved = $expr->class->getAttribute('resolvedName');

            return \is_string($resolved) ? $resolved : null;
        }

        if ($expr instanceof Node\Expr\StaticCall && $expr->class instanceof Node\Name) {
            /** @var string|null $resolved */
            $resolved = $expr->class->getAttribute('resolvedName');

            if (!\is_string($resolved)) {
                return null;
            }

            // Laravel's Rule facade: translate `Rule::email()` to the concrete
            // `Rules\Email` class, so the escape table can match. Unmapped
            // methods on Rule (unique, exists, dimensions, when, …) fall back
            // to Rule itself so the field still surfaces as a rule segment;
            // the docblock path then contributes 0 bits since Rule carries no
            // `@psalm-taint-escape` annotation.
            if (\strtolower($resolved) === self::RULE_FACADE_LOWER_FQN) {
                if (!$expr->name instanceof Node\Identifier) {
                    return $resolved;
                }

                return self::RULE_FACADE_METHOD_RETURN_CLASS[\strtolower($expr->name->name)] ?? $resolved;
            }

            return $resolved;
        }

        return null;
    }

    /**
     * Read `@psalm-taint-escape <kind>` annotations from a Rule class's own
     * docblock and return the deduplicated list of taint kinds they cover.
     *
     * Psalm stores `removed_taints` on FunctionLikeStorage only — class-level
     * escapes are not part of ClassLikeStorage — so we parse the class's raw
     * docblock here. Tag semantics live in {@see escapeKindsFromDoc()}.
     *
     * The FQN is treated as an opaque string — if the class does not exist in
     * the codebase, the storage lookup below fails and we return [].
     *
     * @return list<string>
     */
    private static function classRuleRemovedTaints(string $classFqn): array
    {
        $cacheKey = \strtolower($classFqn);

        if (\array_key_exists($cacheKey, self::$classTaintCache)) {
            return self::$classTaintCache[$cacheKey];
        }

        // First-party Laravel rule classes: short-circuit the docblock lookup.
        // Laravel's own `Illuminate\Validation\Rules\*` classes carry no
        // `@psalm-taint-escape` annotation, so without this authoritative
        // table the object form of a built-in rule (`new Rules\Email()`,
        // `Rule::numeric()`, …) would silently lose the taint-escape that
        // its string equivalent ('email', 'numeric') already provides.
        if (isset(self::FIRST_PARTY_RULE_ESCAPES[$cacheKey])) {
            return self::$classTaintCache[$cacheKey] = self::FIRST_PARTY_RULE_ESCAPES[$cacheKey];
        }

        try {
            $codebase = ProjectAnalyzer::getInstance()->getCodebase();
        } catch (\RuntimeException|\Error) {
            return self::$classTaintCache[$cacheKey] = [];
        }

        try {
            $storage = $codebase->classlike_storage_provider->get($cacheKey);
        } catch (\InvalidArgumentException) {
            return self::$classTaintCache[$cacheKey] = [];
        }

        $filePath = $storage->location?->file_path;

        if ($filePath === null) {
            return self::$classTaintCache[$cacheKey] = [];
        }

        try {
            $statements = $codebase->getStatementsForFile($filePath);
        } catch (\InvalidArgumentException|\UnexpectedValueException) {
            return self::$classTaintCache[$cacheKey] = [];
        }

        $classNode = self::findClassNode($statements, $storage->name);

        if (!$classNode instanceof \PhpParser\Node\Stmt\Class_) {
            return self::$classTaintCache[$cacheKey] = [];
        }

        $docComment = $classNode->getDocComment();

        if (!$docComment instanceof \PhpParser\Comment\Doc) {
            return self::$classTaintCache[$cacheKey] = [];
        }

        return self::$classTaintCache[$cacheKey] = self::escapeKindsFromDoc($docComment);
    }

    /**
     * A closure literal usable as a validation rule.
     *
     * @psalm-assert-if-true Node\Expr\ArrowFunction|Node\Expr\Closure $expr
     * @psalm-pure
     */
    private static function isClosureLike(Node\Expr $expr): bool
    {
        return $expr instanceof Node\Expr\Closure || $expr instanceof Node\Expr\ArrowFunction;
    }

    /**
     * Read `@psalm-taint-escape <kind>` annotations from a closure rule literal
     * in a rules array. Same trust model and tag semantics as
     * {@see classRuleRemovedTaints()}: the closure body is opaque to static
     * analysis, so the developer's assertion is all there is.
     *
     * PhpParser attaches a comment to whichever node STARTS at the comment's
     * offset, so the docblock lands on either half of the array item depending
     * on shape, and both have to be read:
     *
     *   - `['rule', /** doc *\/ fn () => …]` — item and value start together,
     *     so the item carries it.
     *   - `'field' => /** doc *\/ fn () => …` — the item starts back at the key
     *     token, so the value carries it. Same for a parenthesized value.
     *
     * Psalm's own `ReflectorVisitor` reads the item and `FunctionLikeNodeScanner`
     * then prefers the closure node's own comment, covering the same two halves.
     *
     * @return list<string>
     */
    private static function closureRuleRemovedTaints(Node\ArrayItem $ruleItem): array
    {
        $docComment = $ruleItem->getDocComment() ?? $ruleItem->value->getDocComment();

        if (!$docComment instanceof \PhpParser\Comment\Doc) {
            return [];
        }

        return self::escapeKindsFromDoc($docComment);
    }

    /**
     * Collect the taint kinds named by every bare `@psalm-taint-escape` tag in
     * a docblock, deduplicated.
     *
     * Only the bare form (`@psalm-taint-escape header`) is honoured; the
     * conditional form (`@psalm-taint-escape (...)`) is parameter-scoped and
     * has nothing to bind to on a rule, whose contribution is to a single
     * validated field rather than to a return value.
     *
     * Unknown kinds are silently dropped. Unlike Psalm's own
     * `Codebase::getOrRegisterTaint()` (used in FunctionLikeDocblockScanner),
     * which registers unfamiliar names as custom taint kinds, this lookup
     * honours only the built-in INPUT_* / *_SECRET kind set. A mistyped kind
     * (e.g. `heder` instead of `header`) contributes no escape and therefore
     * leaves taint intact, which produces extra reports (the false-positive
     * direction) — double-check spellings against the kind table in
     * `docs/contributing/taint-analysis.md`.
     *
     * @return list<string>
     */
    private static function escapeKindsFromDoc(\PhpParser\Comment\Doc $docComment): array
    {
        try {
            $parsed = DocComment::parsePreservingLength($docComment, true);
        } catch (DocblockParseException) {
            return [];
        }

        $escapeTags = $parsed->tags['psalm-taint-escape'] ?? [];

        $allowed = self::knownTaintKinds();
        /** @var list<string> $kinds */
        $kinds = [];

        foreach ($escapeTags as $tagLine) {
            $kind = \trim($tagLine);

            if ($kind === '' || $kind[0] === '(') {
                continue;
            }

            // Psalm's parser keeps only the first whitespace-separated token.
            $kind = \explode(' ', $kind)[0];

            // The `input` group alias expands to every INPUT_* taint kind,
            // matching Psalm's own `Codebase::getOrRegisterTaint()` semantics.
            if ($kind === TaintKindGroup::GROUP_INPUT) {
                foreach (TaintKindGroup::ALL_INPUT as $inputKind) {
                    if (!\in_array($inputKind, $kinds, true)) {
                        $kinds[] = $inputKind;
                    }
                }

                continue;
            }

            if (\in_array($kind, $allowed, true) && !\in_array($kind, $kinds, true)) {
                $kinds[] = $kind;
            }
        }

        return $kinds;
    }

    /**
     * Built-in taint kind set honoured by class-level `@psalm-taint-escape`
     * annotations. Mirrors {@see TaintKind}'s INPUT_* / *_SECRET constants.
     *
     * @return list<string>
     */
    private static function knownTaintKinds(): array
    {
        return [
            ...TaintKindGroup::ALL_INPUT,
            TaintKind::USER_SECRET,
            TaintKind::SYSTEM_SECRET,
        ];
    }

    /**
     * Locate the class AST node for a known FQN inside the given file's statements.
     *
     * @param list<Node\Stmt> $statements
     * @psalm-mutation-free
     */
    private static function findClassNode(array $statements, string $className): ?Node\Stmt\Class_
    {
        foreach ($statements as $stmt) {
            if ($stmt instanceof Node\Stmt\Namespace_) {
                $namespaceName = $stmt->name?->toString() ?? '';

                foreach ($stmt->stmts as $nsStmt) {
                    if (
                        $nsStmt instanceof Node\Stmt\Class_
                        && self::classNameMatches($nsStmt, $className, $namespaceName)
                    ) {
                        return $nsStmt;
                    }
                }

                continue;
            }

            if ($stmt instanceof Node\Stmt\Class_ && self::classNameMatches($stmt, $className, '')) {
                return $stmt;
            }
        }

        return null;
    }
}
