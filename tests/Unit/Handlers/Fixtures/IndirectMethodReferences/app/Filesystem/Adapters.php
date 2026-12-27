<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Filesystem;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;

/** Laravel finds the URL methods with `method_exists()`. */
final class CdnAdapter extends LocalFilesystemAdapter
{
    public function getUrl(string $cdnPath): string
    {
        return 'https://cdn.example/' . $cdnPath;
    }

    public function getTemporaryUrl(string $path, \DateTimeInterface $expiration, array $options): string
    {
        return $path . '?expires=' . $expiration->getTimestamp() . '&' . \http_build_query($options);
    }

    /** @return array{url: string, headers: array<string, string>} */
    public function temporaryUploadUrl(string $path, \DateTimeInterface $expiration, array $options): array
    {
        return ['url' => $path . '?expires=' . $expiration->getTimestamp() . '&' . \http_build_query($options), 'headers' => []];
    }

    public function neverCalled(): void {}
}

/** `method_exists()` finds a protected method, then the call from outside is an Error. */
final class ProtectedUrlAdapter extends LocalFilesystemAdapter
{
    protected function getUrl(string $path): string
    {
        return $path;
    }
}

final class NotAnAdapter
{
    public function getUrl(): string
    {
        return 'https://example.com';
    }
}

final class UnreferencedAdapter extends LocalFilesystemAdapter
{
    public function getUrl(string $path): string
    {
        return $path;
    }
}

Storage::extend('cdn', static function (Application $_app, array $config): FilesystemAdapter {
    $adapter = new CdnAdapter('/tmp/cdn');

    return new FilesystemAdapter(new Filesystem($adapter), $adapter, $config);
});

new ProtectedUrlAdapter('/tmp/protected');
new NotAnAdapter();
