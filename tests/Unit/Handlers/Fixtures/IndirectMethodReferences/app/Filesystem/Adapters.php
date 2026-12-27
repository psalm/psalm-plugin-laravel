<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Filesystem;

use League\Flysystem\Local\LocalFilesystemAdapter;

/** Laravel finds the URL methods with `method_exists()`. */
final class CdnAdapter extends LocalFilesystemAdapter
{
    public function getUrl(string $path): string
    {
        return $path;
    }

    public function getTemporaryUrl(string $path): string
    {
        return $path;
    }

    /** @return array{url: string, headers: array<string, string>} */
    public function temporaryUploadUrl(string $path): array
    {
        return ['url' => $path, 'headers' => []];
    }

    public function neverCalled(): void {}
}

new CdnAdapter('/tmp/cdn');
