<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use function Psalm\Testing\assertType;

/** `file()` on a FormRequest narrows to `UploadedFile` when the rules require a file (#1784). */
final class FileNarrowingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'scan' => ['required', 'file'],
            'photo' => 'required|image|max:10',
            'picture' => 'required|mimes:jpg,png',
            'docs.scan' => 'required|file',
            'blank' => 'required|nullable|file',
            'optional' => 'nullable|file',
            'sometimes' => 'sometimes|required|file',
            'conditional' => 'required_if:scan,yes|file',
            'text' => 'required|string',
            'scans' => 'required|array',
            'scans.*' => 'file',
        ];
    }

    public function scan(): UploadedFile
    {
        return $this->file('scan');
    }

    public function narrowed(): void
    {
        $scan = $this->file('scan');
        assertType('UploadedFile', $scan); ;
        unset($scan);

        $photo = $this->file('photo');
        assertType('UploadedFile', $photo); ;
        unset($photo);

        $picture = $this->file('picture');
        assertType('UploadedFile', $picture); ;
        unset($picture);

        $dotted = $this->file('docs.scan');
        assertType('UploadedFile', $dotted); ;
        unset($dotted);

        $blank = $this->file('blank');
        assertType('UploadedFile|null', $blank); ;
        unset($blank);

        $defaulted = $this->file('scan', 'none');
        assertType('UploadedFile|\'none\'', $defaulted); ;
        unset($defaulted);
    }

    public function declined(): void
    {
        $optional = $this->file('optional');
        assertType('UploadedFile|array<array-key, UploadedFile>|null', $optional); ;
        unset($optional);

        $sometimes = $this->file('sometimes');
        assertType('UploadedFile|array<array-key, UploadedFile>|null', $sometimes); ;
        unset($sometimes);

        $conditional = $this->file('conditional');
        assertType('UploadedFile|array<array-key, UploadedFile>|null', $conditional); ;
        unset($conditional);

        $text = $this->file('text');
        assertType('UploadedFile|array<array-key, UploadedFile>|null', $text); ;
        unset($text);

        $scans = $this->file('scans');
        assertType('UploadedFile|array<array-key, UploadedFile>|null', $scans); ;
        unset($scans);
    }
}

final class FileRuleObjectRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'scan' => ['required', File::types(['pdf'])],
            'photo' => ['required', File::image()->min(10)->max(100)],
            'upload' => ['required', Rule::file()],
            'picture' => ['required', Rule::imageFile()],
            'defaulted' => ['required', File::default()],
            'optional' => [File::types(['pdf'])],
        ];
    }

    public function scan(): UploadedFile
    {
        return $this->file('scan');
    }

    public function narrowed(): void
    {
        $scan = $this->file('scan');
        assertType('UploadedFile', $scan); ;
        unset($scan);

        $photo = $this->file('photo');
        assertType('UploadedFile', $photo); ;
        unset($photo);

        $upload = $this->file('upload');
        assertType('UploadedFile', $upload); ;
        unset($upload);

        $picture = $this->file('picture');
        assertType('UploadedFile', $picture); ;
        unset($picture);

        $validated = $this->validated('scan');
        assertType('UploadedFile', $validated); ;
        unset($validated);
    }

    public function declined(): void
    {
        $defaulted = $this->file('defaulted');
        assertType('UploadedFile|array<array-key, UploadedFile>|null', $defaulted); ;
        unset($defaulted);

        $optional = $this->file('optional');
        assertType('UploadedFile|array<array-key, UploadedFile>|null', $optional); ;
        unset($optional);
    }
}

final class FileOverridingRequest extends FormRequest
{
    public function rules(): array
    {
        return ['scan' => 'required|file'];
    }

    /** @inheritDoc */
    #[\Override]
    public function file($key = null, $default = null): string
    {
        return 'overridden';
    }
}

function readFromController(FileNarrowingRequest $request): void
{
    $scan = $request->file('scan');
    assertType('UploadedFile', $scan); ;
    unset($scan);
}

function readFromPlainRequest(Request $request): void
{
    $scan = $request->file('scan');
    assertType('UploadedFile|array<array-key, UploadedFile>|null', $scan); ;
    unset($scan);
}

function readFromOverride(FileOverridingRequest $request): void
{
    $scan = $request->file('scan');
    assertType('string', $scan); ;
    unset($scan);
}
?>
