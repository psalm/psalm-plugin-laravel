<?php declare(strict_types=1);

use Illuminate\Notifications\Messages\MailMessage;

function _viewData(): void {
    $m = (new MailMessage())->view('x', ['a' => 1]);
    $d = $m->viewData;
                                                            
    echo count($d); \Psalm\Testing\assertType('array<string, mixed>', $d);

    $m->view('x', ['a', 'b']); // error: InvalidArgument "Argument 2 of Illuminate\Notifications\Messages\MailMessage::view expects array<string, mixed>, but list{'a', 'b'} provided"
    $m->markdown('x', ['a', 'b']); // error: InvalidArgument "Argument 2 of Illuminate\Notifications\Messages\MailMessage::markdown expects array<string, mixed>, but list{'a', 'b'} provided"
    $m->text('x', ['a', 'b']); // error: InvalidArgument "Argument 2 of Illuminate\Notifications\Messages\MailMessage::text expects array<string, mixed>, but list{'a', 'b'} provided"
}
?>
