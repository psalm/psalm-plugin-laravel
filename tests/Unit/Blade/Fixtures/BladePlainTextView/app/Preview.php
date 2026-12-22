<?php

declare(strict_types=1);

namespace BladePlainTextViewFixture;

use Illuminate\Http\Request;

final class Preview
{
    public function show(Request $request): void
    {
        $data = ['q' => $request->input('q')];
        view('emails.digest-text', $data);
        view('emails.digest-html', $data);
    }
}
