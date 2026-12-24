--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/**
 * `Factory::make(array $data, array $rules, array $messages, array $attributes)`: the data and the rules are the
 * parameters of those names, however a named call orders them.
 */
function rulesWrittenBeforeData(\Illuminate\Http\Request $request): void {
    $agent = trim($request->header('User-Agent', ''));
    $validator = \Illuminate\Support\Facades\Validator::make(
        rules: ['agent' => ['required', 'regex:#^[a-zA-Z0-9 _.\-]+$#']],
        data: ['agent' => $agent],
    );
    if ($validator->fails()) {
        return;
    }
    echo $agent;
}

function helperWithRulesWrittenBeforeData(\Illuminate\Http\Request $request): void {
    $agent = trim($request->header('User-Agent', ''));
    $validator = validator(rules: ['agent' => 'required|regex:#^[a-z]+$#'], data: ['agent' => $agent]);
    if (!$validator->fails()) {
        echo $agent;
    }
}

/**
 * The second written argument is the messages here, not the rules: no rule validates the value, whatever the
 * messages look like.
 */
function messagesAreNotRules(\Illuminate\Http\Request $request): void {
    $agent = trim($request->header('User-Agent', ''));
    $validator = \Illuminate\Support\Facades\Validator::make(
        ['agent' => $agent],
        messages: ['agent' => 'regex:#^[a-z]+$#'],
        rules: [],
    );
    if ($validator->fails()) {
        return;
    }
    echo $agent;
}

/**
 * A spread written after the `regex:` rule can replace it (`['agent' => 'string']`), so the regex is not the
 * rule Laravel applies: the value stays tainted, whichever argument order the call uses.
 *
 * @param array<string, string> $overrides
 */
function spreadAfterTheRegexCanReplaceIt(\Illuminate\Http\Request $request, array $overrides): void {
    $agent = trim($request->header('User-Agent', ''));
    $validator = validator(rules: ['agent' => 'regex:#^[a-z]+$#', ...$overrides], data: ['agent' => $agent]);
    if (!$validator->fails()) {
        echo $agent;
    }
}

/** @param array<string, string> $overrides */
function positionalSpreadAfterTheRegexCanReplaceIt(\Illuminate\Http\Request $request, array $overrides): void {
    $agent = trim($request->header('User-Agent', ''));
    $validator = validator(['agent' => $agent], ['agent' => 'regex:#^[a-z]+$#', ...$overrides]);
    if (!$validator->fails()) {
        echo $agent;
    }
}

/**
 * A rule written after the spread replaces whatever the spread gave its key, so it still applies.
 *
 * @param array<string, string> $base
 */
function regexAfterTheSpreadStillApplies(\Illuminate\Http\Request $request, array $base): void {
    $agent = trim($request->header('User-Agent', ''));
    $validator = validator(rules: [...$base, 'agent' => 'regex:#^[a-z]+$#'], data: ['agent' => $agent]);
    if (!$validator->fails()) {
        echo $agent;
    }
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
