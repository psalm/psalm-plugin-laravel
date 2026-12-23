<?php declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Locks in the conditional return on `Request::file($key)`:
 *
 *     $request->file()         // array<string, UploadedFile|array<UploadedFile>>
 *     $request->file('avatar') // UploadedFile|array<UploadedFile>|null
 *
 * The conditional is declared on the Request class stub (not on the
 * InteractsWithInput trait stub) because Psalm 7 collapses conditional
 * returns when the override hits a trait. See issue #925.
 */
final class RequestFileTest
{
    public function noArgFormReturnsArray(Request $request): void
    {
        $r = $request->file();
                                                                                                       \Psalm\Testing\assertType('array<string, UploadedFile|array<array-key, UploadedFile>>', $r);;
        unset($r);
    }

    public function stringKeyFormReturnsNullableUnion(Request $request): void
    {
        $r = $request->file('avatar');
                                                                                             \Psalm\Testing\assertType('UploadedFile|array<array-key, UploadedFile>|null', $r);;
        unset($r);
    }

    public function foreachOverNoArgFormYieldsNonNullEntries(Request $request): void
    {
        foreach ($request->file() as $file) {
                                                                                               \Psalm\Testing\assertType('UploadedFile|array<array-key, UploadedFile>', $file);;
            unset($file);
        }
    }

    public function allFilesMatchesNoArgShape(Request $request): void
    {
        $r = $request->allFiles();
                                                                                                       \Psalm\Testing\assertType('array<string, UploadedFile|array<array-key, UploadedFile>>', $r);;
        unset($r);
    }

    /**
     * Flow-sensitive narrowing: when $key is `string|null`, an `is null` check
     * should pick the matching conditional branch in each arm.
     */
    public function variableKeyNarrowsPerBranch(Request $request, ?string $key): void
    {
        if (null === $key) {
            $r = $request->file($key);
                                                                                                           \Psalm\Testing\assertType('array<string, UploadedFile|array<array-key, UploadedFile>>', $r);;
            unset($r);
        } else {
            $r = $request->file($key);
                                                                                                 \Psalm\Testing\assertType('UploadedFile|array<array-key, UploadedFile>|null', $r);;
            unset($r);
        }
    }

    /**
     * FormRequest inherits Request — the conditional survives subclassing,
     * which is the realistic surface for issue #925 (controllers receive a
     * FormRequest, not the base Request, in most apps).
     */
    public function formRequestSubclassPreservesNarrowing(FormRequest $request): void
    {
        $all = $request->file();
                                                                                                         \Psalm\Testing\assertType('array<string, UploadedFile|array<array-key, UploadedFile>>', $all);;
        unset($all);

        $single = $request->file('avatar');
                                                                                                  \Psalm\Testing\assertType('UploadedFile|array<array-key, UploadedFile>|null', $single);;
        unset($single);
    }

    /**
     * `hasFile()`-style narrowing: after `file($key)`, an `is_array($f)` check
     * splits the union into the array form (the array<UploadedFile> branch)
     * and the singular-or-null branch. This mirrors how Laravel's own
     * `Request::hasFile()` is implemented and how userland code reads back
     * a single-or-multi file upload.
     */
    public function isArrayCheckSplitsUnion(Request $request): void
    {
        $f = $request->file('attachments');
        if (is_array($f)) {
                                                                               \Psalm\Testing\assertType('array<array-key, UploadedFile>', $f);;
            unset($f);
        } else {
                                                                  \Psalm\Testing\assertType('UploadedFile|null', $f);;
            unset($f);
        }
    }

    /**
     * The real body is data_get($this->allFiles(), $key, $default), which returns
     * $default verbatim when the dotted key does not resolve. A non-null $default's
     * own type must appear in the return union, not just a bare `null`.
     */
    public function nonNullDefaultTypeIsThreadedThrough(Request $request): void
    {
        $r = $request->file('avatar', 'no-file-uploaded');
                                                                                                           \Psalm\Testing\assertType('\'no-file-uploaded\'|UploadedFile|array<array-key, UploadedFile>', $r);;
        unset($r);
    }
}
?>
