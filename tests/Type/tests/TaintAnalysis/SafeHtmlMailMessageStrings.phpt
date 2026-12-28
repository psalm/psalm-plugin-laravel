--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/** The notification template escapes strings, and a literal host fixes the URL scheme. */
function notifyWithStrings(\Illuminate\Http\Request $request): void {
    $string = (string) $request->input('name');

    (new \Illuminate\Notifications\Messages\MailMessage())
        ->greeting($string)
        ->line($string)
        ->salutation($string)
        ->action('View', 'https://example.com/' . $string);
}
?>
--EXPECTF--
