<?php declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * What a raw query stores in a column is what the queries reading that column give, and only that.
 * It is kept apart from the taint suite: the tables are shared by the whole program, and another
 * fixture's unprepared() statement may write any column.
 */
function storeComment(\Illuminate\Http\Request $request): void {
    DB::insert('INSERT INTO comments (author, body) VALUES (?, ?)', ['admin', $request->input('body')]);
}

function showComment(): void {
    $comment = DB::selectOne('SELECT author, body FROM comments');
    if ($comment === null) {
        return;
    }
    echo (string) $comment->body; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    echo (string) $comment->author;
    echo (string) DB::scalar('SELECT title FROM comments');
}
?>
