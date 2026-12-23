<?php declare(strict_types=1);

/** @psalm-taint-source input */
function userInput(): string
{
    return '';
}

final class ImportController
{
    public function __invoke(): void
    {
        echo userInput(); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    }
}
?>
