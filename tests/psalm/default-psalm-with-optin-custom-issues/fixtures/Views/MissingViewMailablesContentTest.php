<?php declare(strict_types=1);

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Content as MailContent;

new Content(view: 'content-view-missing'); // error: MissingView "View 'content-view-missing' not found in any of the registered view paths"
new Content(html: 'content-html-view-missing'); // error: MissingView "View 'content-html-view-missing' not found in any of the registered view paths"
new Content(text: 'content-text-missing'); // error: MissingView "View 'content-text-missing' not found in any of the registered view paths"
new Content(markdown: 'content-markdown-missing'); // error: MissingView "View 'content-markdown-missing' not found in any of the registered view paths"

new Content('content-positional-view-missing', 'welcome', 'errors.503', 'welcome'); // error: MissingView "View 'content-positional-view-missing' not found in any of the registered view paths"

new Content(
    view: 'welcome',
    html: 'errors.503',
    text: 'welcome',
    markdown: 'errors.503',
    htmlString: '<h1>This is rendered HTML, not a view name.</h1>',
);

// Alias resolution reaches the same constructor contract.
new MailContent(view: 'content-alias-missing'); // error: MissingView "View 'content-alias-missing' not found in any of the registered view paths"

function _dynamicContent(?string $view): Content {
    return new Content(view: $view);
}
?>
