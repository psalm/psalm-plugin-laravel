<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Blade;

/**
 * Decides whether a piece of a compiled shadow was written by the template author, by looking for
 * it in the raw template. Split out of {@see ShadowIssueRelocator} so the rule is testable against
 * plain strings, without a booted Psalm codebase to satisfy `CodeLocation::getSnippet()`.
 *
 * Blade rewrites the lines it compiles — `{{ $x->f(1) }}` becomes `<?php echo e($x->f(1)); ?>` —
 * so a whole shadow line is never author text. A call EXPRESSION is: the compiler wraps around it
 * and never inside it. Hence {@see self::callExpressionAt()}, which cuts the expression back out of
 * the shadow line so {@see self::occursIn()} has something the template can actually contain.
 *
 * @internal
 *
 * @psalm-external-mutation-free
 */
final class TemplateSnippetMatcher
{
    /** `BladeCompiler::compileComments()`'s pattern, for the default `{{`/`}}` content tags. */
    private const BLADE_COMMENT_PATTERN = '/\{\{--.*?--\}\}/s';

    /**
     * Whether $snippet appears in $source once both are collapsed to single-spaced text. A
     * multi-line snippet (a call spanning several lines) still matches this way; comparing
     * line-by-line instead would miss it and false-drop.
     *
     * Blade comments come out of $source first, because Blade itself removes them before it
     * compiles anything but stored `@php` blocks: `f('a', {{-- why --}} 'b')` reaches the shadow as
     * `f('a', 'b')`, so leaving the comment in the template would make the author's own call
     * unfindable.
     *
     * Marker comments come out of $snippet for the mirror-image reason: a multi-line call written
     * inside `@php` or a raw `<?php` block carries one at the head of each of its lines (#1544), and
     * no template contains those. Safe because $markerPrefix is collision-checked out of the
     * template source ({@see MarkerComment::prefixFor()}), so the strip can never reach an author's
     * own comment or string literal.
     *
     * @psalm-pure
     */
    public static function occursIn(string $snippet, string $source, string $markerPrefix): bool
    {
        $source = (string) \preg_replace(self::BLADE_COMMENT_PATTERN, '', $source);
        $snippet = MarkerComment::strip($snippet, $markerPrefix);

        return \str_contains(self::normalize($source), self::normalize($snippet));
    }

    /**
     * {@see self::occursIn()}, retried against the template as each of Blade's raw-text rewrites
     * leaves it. These reach inside an author's argument text, so a call they touched is absent from
     * the raw source and would otherwise be misread as compiler-generated (#1540):
     *
     * - `##BEGIN/END-COMPONENT-CLASS##` marker removal, last of all
     *   ({@see BladeCompiler::compileString()}).
     * - Comment removal, which skips stored `@php ... @endphp` blocks: Blade stores them first
     *   ({@see BladeCompiler::storeUncompiledBlocks()}), so a `{{-- --}}` in their string literals
     *   survives.
     * - `"` to `'` inside a component tag's `@class(...)`/`@style(...)`
     *   ({@see ComponentTagCompiler::parseComponentTagClassStatements()}); mirrored on every
     *   `@class`/`@style`, tag or not, and the tag keeps any `@@` in it.
     * - `@@foo` unescaping ({@see BladeCompiler::compileStatements()}) on inline HTML only, and for
     *   `@@outer(@@inner)` only the outer one.
     * - `@json`'s split of its argument on commas, rejoined with `, `.
     *
     * A call undergoes any subset of these, so the template is tried with markers only, with the
     * unescape alone, with comments kept, and with every rewrite; the last comparison also collapses
     * `@` runs on both sides and ignores whitespace, which covers a tag's kept `@@`, a nested `@@`
     * and `@json`'s re-spacing. A `{{-- --}}` comment holding generated text therefore keeps the
     * compiled copies, as inert markup does.
     *
     * Used only by gates where a match keeps the issue (the arity and spelling-issue gates, the
     * compiled `$attributes` check, {@see ShadowIssueRelocator::isGeneratedLiteralReceiverCall()}):
     * {@see self::occursIn()} itself backs the echo-argument gate too, in the OPPOSITE polarity (a
     * non-match keeps the issue there), and mirroring there would newly match `{{ old('@@foo') }}`
     * and drop a genuine finding instead of keeping one.
     *
     * Every comparison is additive, so it can only shrink what those gates drop, never grow it. Not
     * exhaustive: a registered precompiler, `prepareStringsForCompilationUsing()` or
     * `Blade::extend()` callback, or a custom directive expanded inside a string literal, can rewrite
     * template text arbitrarily and is not mirrored here, so a call whose text one of THOSE rewrote
     * can still be misjudged as generated.
     *
     * @psalm-pure
     */
    public static function occursInWithRawTextRewrites(string $snippet, string $source, string $markerPrefix): bool
    {
        if (self::occursIn($snippet, $source, $markerPrefix)) {
            return true;
        }

        $markers = ['##BEGIN-COMPONENT-CLASS##', '##END-COMPONENT-CLASS##'];
        $unmarked = \str_replace($markers, '', $source);

        if (self::occursIn($snippet, $unmarked, $markerPrefix)) {
            return true;
        }

        $uncommented = (string) \preg_replace(self::BLADE_COMMENT_PATTERN, '', $source);

        if (self::occursIn($snippet, \str_replace($markers, '', self::unescape($uncommented)), $markerPrefix)) {
            return true;
        }

        $normalized = self::normalize(MarkerComment::strip($snippet, $markerPrefix));

        // Comments kept: Blade never strips them inside a stored `@php` block.
        if (\str_contains(self::normalize($unmarked), $normalized)) {
            return true;
        }

        // A regex failure skips this rewrite rather than emptying the source.
        $quoted = \preg_replace_callback(
            '/@(?:class|style)(\( ( (?>[^()]+) | (?1) )* \))/x',
            static fn(array $match): string => \str_replace('"', "'", $match[0]),
            $uncommented,
        ) ?? $uncommented;

        return self::occursIn($snippet, \str_replace($markers, '', self::unescape($quoted)), $markerPrefix)
            || \str_contains(self::loose(\str_replace($markers, '', $quoted)), self::loose($normalized));
    }

    /** @psalm-pure */
    private static function unescape(string $text): string
    {
        return (string) \preg_replace('/\B@(@\w+(?:::\w+)?)/', '$1', $text);
    }

    /**
     * Whitespace removed and every run of `@` before a word collapsed to one, on both sides: Blade
     * unescapes one `@` of an outer `@@@outer(@@inner)` only, and none of the inner run.
     *
     * @psalm-pure
     */
    private static function loose(string $text): string
    {
        return (string) \preg_replace(['/\s+/', '/@{2,}(?=\w)/'], ['', '@'], $text);
    }

    /**
     * `name(...)` starting at $offset in $snippet, argument list included, or null when $offset
     * does not start such a call or the list is not closed within $snippet.
     *
     * Tokenizing rather than counting parentheses: a `)` inside a string literal or a comment must
     * not close the list, and PHP's own lexer is the only thing that gets every quoting form
     * (heredoc, interpolation, `#[...]`) right.
     *
     * Null is a decline, not "generated": the caller keeps the issue. Only a plain
     * identifier-then-arguments call is judged here, which is the shape Psalm reports
     * `TooManyArguments` on (its location is the callee-name node); a location pointing anywhere
     * else is not something this class can reason about.
     *
     * @psalm-external-mutation-free
     */
    public static function callExpressionAt(string $snippet, int $offset): ?string
    {
        if ($offset < 0 || $offset >= \strlen($snippet)) {
            return null;
        }

        try {
            // The tail is a fragment, so it routinely ends mid-construct; the plain (non-
            // TOKEN_PARSE) lexer tolerates that, but still warns on an unterminated string.
            $tokens = @\token_get_all('<?php ' . \substr($snippet, $offset));
        } catch (\Throwable) {
            return null;
        }

        \array_shift($tokens);

        $text = self::consumeCallee($tokens);

        return $text === null ? null : self::consumeArguments($tokens, $text);
    }

    /**
     * The callee name plus any whitespace up to its `(`, with both removed from $tokens; null when
     * the tokens do not start that way.
     *
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     *
     * @psalm-external-mutation-free
     */
    private static function consumeCallee(array &$tokens): ?string
    {
        $head = \array_shift($tokens);

        if (!\is_array($head) || !\in_array($head[0], [\T_STRING, \T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED], true)) {
            return null;
        }

        $text = $head[1];

        while (($next = $tokens[0] ?? null) !== null && \is_array($next) && $next[0] === \T_WHITESPACE) {
            $text .= $next[1];
            \array_shift($tokens);
        }

        return ($tokens[0] ?? null) === '(' ? $text : null;
    }

    /**
     * $text extended with the balanced `(...)` the tokens open with; null when the list runs past
     * the end of the tokens, which happens whenever the call spans more lines than the snippet.
     *
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     *
     * @psalm-pure
     */
    private static function consumeArguments(array $tokens, string $text): ?string
    {
        $depth = 0;

        foreach ($tokens as $token) {
            if (\is_array($token)) {
                // Only a single-character token IS punctuation. A T_* token's TEXT can be a bare
                // `(` — `"$label("` lexes the tail of the string as T_ENCAPSED_AND_WHITESPACE `(`
                // — and counting that opens a level that never closes, so the scan runs one `)`
                // too far and swallows the enclosing `e(` the compiler wrote.
                $text .= $token[1];

                continue;
            }

            $text .= $token;

            if ($token === '(') {
                $depth++;
            } elseif ($token === ')' && --$depth === 0) {
                return $text;
            }
        }

        return null;
    }

    /**
     * `callee(` plus everything up to $argEnd, where $argStart/$argEnd are the bounds of an
     * ARGUMENT inside $snippet, or null when the argument is not directly enclosed by a global,
     * unqualified call to $callee.
     *
     * The mirror image of {@see self::callExpressionAt()}, which reads forward from a callee-name
     * node. An argument-position issue (`PossiblyInvalidArgument` and friends) locates the argument
     * instead, and the enclosing callee sits BEFORE it: `CodeLocation` resets its preview start to
     * the beginning of the line, so the snippet always carries that preceding text.
     *
     * The slice deliberately stops at the argument's end rather than at the call's closing `)` —
     * `e(old('k')` is already enough to tell the compiler's wrapper from an author's own call, and
     * extending it would need a second tokenizer pass for nothing. It is a prefix, not a balanced
     * expression; the only consumer is {@see self::occursIn()}, a substring search.
     *
     * Null is a decline and the caller keeps the issue, so every unreadable shape fails open.
     *
     * @psalm-pure
     */
    public static function enclosingCallAt(string $snippet, int $argStart, int $argEnd, string $callee): ?string
    {
        if ($argStart < 1 || $argEnd <= $argStart || $argEnd > \strlen($snippet)) {
            return null;
        }

        $index = $argStart - 1;

        // `echo` is a language construct: it precedes its argument directly, with no parenthesis in
        // between. Every other callee reported this way is an ordinary function call.
        if (\strcasecmp($callee, 'echo') !== 0) {
            $index = self::skipSpaceBack($snippet, $index);

            if ($index < 0 || $snippet[$index] !== '(') {
                return null;
            }

            $index--;
        }

        $end = self::skipSpaceBack($snippet, $index);
        $index = $end;

        while ($index >= 0 && self::isIdentifierChar($snippet[$index])) {
            $index--;
        }

        $start = $index + 1;

        // Case-insensitive because PHP identifiers are: an author's `{{ E(old('k')) }}` compiles to
        // an inner call that really is theirs, and declining on case alone would deny it the
        // template-source check that keeps it.
        if ($start > $end || \strcasecmp(\substr($snippet, $start, $end - $start + 1), $callee) !== 0) {
            return null;
        }

        // `\e(`, `Fx::e(` and `$obj->e(` all read backwards as the bare identifier `e`, and none of
        // them is the escape helper the compiler emits. (A preceding identifier character cannot
        // occur here — the scan above would have consumed it.)
        if ($start > 0 && \in_array($snippet[$start - 1], ['\\', '$', ':', '>'], true)) {
            return null;
        }

        return \substr($snippet, $start, $argEnd - $start);
    }

    /**
     * Whether $text sits in $snippet immediately before $offset, ending exactly there. False for
     * an $offset outside the snippet: `substr()` would read a negative one from the END and clamp
     * one past the end, and either can fake a match.
     *
     * @psalm-pure
     */
    public static function endsAt(string $snippet, int $offset, string $text): bool
    {
        if ($offset < 0 || $offset > \strlen($snippet)) {
            return false;
        }

        return \str_ends_with(\substr($snippet, 0, $offset), $text);
    }

    /**
     * The index of the last non-whitespace character at or before $index, or -1.
     *
     * @psalm-pure
     */
    private static function skipSpaceBack(string $text, int $index): int
    {
        while ($index >= 0 && \ctype_space($text[$index])) {
            $index--;
        }

        return $index;
    }

    /**
     * @psalm-pure
     */
    private static function isIdentifierChar(string $char): bool
    {
        return $char === '_' || \ctype_alnum($char) || \ord($char) >= 0x80;
    }

    /**
     * @psalm-pure
     */
    private static function normalize(string $text): string
    {
        return \preg_replace('/\s+/', ' ', \trim($text)) ?? $text;
    }
}
