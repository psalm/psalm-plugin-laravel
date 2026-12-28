--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/** The notification template prints the greeting, the lines and the salutation with `{{ }}`, which escapes a string. */
function notifyWithStrings(\Illuminate\Http\Request $request): void {
    $string = (string) $request->input('name');

    (new \Illuminate\Notifications\Messages\MailMessage())
        ->greeting($string)
        ->line($string)
        ->salutation($string);
}
?>
--EXPECTF--
