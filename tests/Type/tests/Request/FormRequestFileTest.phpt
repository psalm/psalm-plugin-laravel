--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
// Skip on Laravel < 12: the precise file()/allFiles() return-narrowing stub
// (declared on Illuminate\Http\Request) does not apply on Laravel 11; Psalm
// falls back to Laravel's coarser native return types. Tracked as an L11
// stub-narrowing gap, not a missing Laravel feature.
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.0.0');
--FILE--
<?php declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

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
        /** @psalm-check-type-exact $scan = UploadedFile */;
        unset($scan);

        $photo = $this->file('photo');
        /** @psalm-check-type-exact $photo = UploadedFile */;
        unset($photo);

        $picture = $this->file('picture');
        /** @psalm-check-type-exact $picture = UploadedFile */;
        unset($picture);

        $dotted = $this->file('docs.scan');
        /** @psalm-check-type-exact $dotted = UploadedFile */;
        unset($dotted);

        $blank = $this->file('blank');
        /** @psalm-check-type-exact $blank = UploadedFile|null */;
        unset($blank);

        $defaulted = $this->file('scan', 'none');
        /** @psalm-check-type-exact $defaulted = UploadedFile|'none' */;
        unset($defaulted);
    }

    public function declined(): void
    {
        $optional = $this->file('optional');
        /** @psalm-check-type-exact $optional = UploadedFile|array<array-key, UploadedFile>|null */;
        unset($optional);

        $sometimes = $this->file('sometimes');
        /** @psalm-check-type-exact $sometimes = UploadedFile|array<array-key, UploadedFile>|null */;
        unset($sometimes);

        $conditional = $this->file('conditional');
        /** @psalm-check-type-exact $conditional = UploadedFile|array<array-key, UploadedFile>|null */;
        unset($conditional);

        $text = $this->file('text');
        /** @psalm-check-type-exact $text = UploadedFile|array<array-key, UploadedFile>|null */;
        unset($text);

        $scans = $this->file('scans');
        /** @psalm-check-type-exact $scans = UploadedFile|array<array-key, UploadedFile>|null */;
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
        /** @psalm-check-type-exact $scan = UploadedFile */;
        unset($scan);

        $photo = $this->file('photo');
        /** @psalm-check-type-exact $photo = UploadedFile */;
        unset($photo);

        $upload = $this->file('upload');
        /** @psalm-check-type-exact $upload = UploadedFile */;
        unset($upload);

        $picture = $this->file('picture');
        /** @psalm-check-type-exact $picture = UploadedFile */;
        unset($picture);

        $validated = $this->validated('scan');
        /** @psalm-check-type-exact $validated = UploadedFile */;
        unset($validated);
    }

    public function declined(): void
    {
        $defaulted = $this->file('defaulted');
        /** @psalm-check-type-exact $defaulted = UploadedFile|array<array-key, UploadedFile>|null */;
        unset($defaulted);

        $optional = $this->file('optional');
        /** @psalm-check-type-exact $optional = UploadedFile|array<array-key, UploadedFile>|null */;
        unset($optional);
    }
}

final class FileOverridingRequest extends FormRequest
{
    public function rules(): array
    {
        return ['scan' => 'required|file'];
    }

    /**
     * Not `@inheritDoc`: on Psalm 6 the inherited return type wins over the native one.
     *
     * @param string|null $key
     * @param mixed $default
     */
    #[\Override]
    public function file($key = null, $default = null): string
    {
        return 'overridden';
    }
}

function readFromController(FileNarrowingRequest $request): void
{
    $scan = $request->file('scan');
    /** @psalm-check-type-exact $scan = UploadedFile */;
    unset($scan);
}

function readFromPlainRequest(Request $request): void
{
    $scan = $request->file('scan');
    /** @psalm-check-type-exact $scan = UploadedFile|array<array-key, UploadedFile>|null */;
    unset($scan);
}

function readFromOverride(FileOverridingRequest $request): void
{
    $scan = $request->file('scan');
    /** @psalm-check-type-exact $scan = string */;
    unset($scan);
}
?>
--EXPECTF--
