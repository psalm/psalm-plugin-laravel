<?php declare(strict_types=1);

use Illuminate\Mail\Attachment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

// Shapes follow what MailMessage's own setters write: from() stores [address, name],
// replyTo() appends [address, name] pairs, attach() stores a path (MailChannel accepts any Mail\Message::attach() input), attachData()
// stores raw data. $view is null until view()/text() runs and markdown() resets it.

function mail_message_properties(MailMessage $mail): void
{
                                                                              
    $view = $mail->view; \Psalm\Testing\assertType('array<array-key, mixed>|null|string', $view);

                                                                                                                            
    $from = $mail->from; \Psalm\Testing\assertType('array{0?: array<array-key, mixed>|string, 1?: null|string, ...<array-key, mixed>}', $from);

                                                                                                                                                
    $replyTo = $mail->replyTo; \Psalm\Testing\assertType('array<array-key, array{0: array<array-key, mixed>|string, 1?: null|string, ...<array-key, mixed>}>', $replyTo);

                                                                                                                                                                                                                
    $attachments = $mail->attachments; \Psalm\Testing\assertType('array<array-key, array{file: Illuminate\\Contracts\\Mail\\Attachable|Illuminate\\Mail\\Attachment|string, options: array<array-key, mixed>, ...<array-key, mixed>}>', $attachments);

                                                                                                                                                                          
    $rawAttachments = $mail->rawAttachments; \Psalm\Testing\assertType('array<array-key, array{data: resource|string, name: string, options: array<array-key, mixed>, ...<array-key, mixed>}>', $rawAttachments);

    echo \count([$view, $from, $replyTo, $attachments, $rawAttachments]);
}

// The name is optional in direct assignments, MailChannel reads it with Arr::get().
function mail_message_sender_without_name(MailMessage $mail): void
{
    $mail->from = ['noreply@example.com'];
    $mail->replyTo = [['support@example.com']];
}

// Mail\Message::from() and replyTo() take string|array, so grouped addresses pass through.
function mail_message_grouped_senders(MailMessage $mail): void
{
    $mail->from = [['author@example.com', 'coauthor@example.com']];
    $mail->replyTo = [[['billing@example.com' => 'Billing']]];
}

// The arrays need not stay lists: MailChannel only iterates them.
function mail_message_drop_attachments(MailMessage $mail): void
{
    $mail->attachments = array_filter($mail->attachments, static fn (array $a): bool => $a['file'] !== 'internal.pdf');
    $mail->attachments[] = ['file' => Attachment::fromData(static fn (): string => 'contents', 'invoice.txt'), 'options' => []];
    $mail->rawAttachments = array_filter($mail->rawAttachments, static fn (array $a): bool => $a['name'] !== 'internal.txt');
    $mail->rawAttachments[] = ['data' => 'contents', 'name' => 'invoice.txt', 'options' => [], 'id' => 42];
    $mail->replyTo = array_filter($mail->replyTo, static fn (array $r): bool => $r[0] !== 'internal@example.com');
}

// The view() branch of render() returns Mailer::render(), a plain string.
function rendered(MailMessage $mail): HtmlString|string
{
                                                            
    $html = $mail->render(); \Psalm\Testing\assertType('HtmlString|string', $html);

    return $html;
}
?>
