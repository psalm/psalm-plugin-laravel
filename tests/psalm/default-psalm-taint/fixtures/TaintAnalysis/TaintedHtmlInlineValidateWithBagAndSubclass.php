<?php declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/**
 * `validateWithBag()` returns the same request input as `validate()`, and both stay sources on a Request
 * subclass, where the inline rules now give the result a shape.
 */
abstract class CustomRequest extends Request {}

class StoreRequest extends FormRequest {}

function withBag(Request $request): void {
    echo $request->validateWithBag('comment', ['body' => 'required|string'])['body']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

function subclassValidate(CustomRequest $request): void {
    echo $request->validate(['body' => 'required|string'])['body']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

function subclassWithBag(StoreRequest $request): void {
    echo $request->validateWithBag('comment', ['body' => 'required|string'])['body']; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}
?>
