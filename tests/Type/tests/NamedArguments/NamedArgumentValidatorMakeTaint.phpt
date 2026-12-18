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
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
