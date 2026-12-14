<?php

namespace App\Support;

use App\Models\StoredFile;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;

/**
 * Flysystem adapter that stores files in the `stored_files` table.
 *
 * Registered as the "local" disk in AppServiceProvider so every
 * existing Storage::disk('local') call site (POD/event photos, claim
 * evidence, staff chat attachments, documents) persists to the
 * database instead of the container filesystem, which Render wipes
 * on every redeploy.
 */
class DatabaseFilesystemAdapter implements FilesystemAdapter
{
    private function normalize(string $path): string
    {
        return trim(str_replace('\\', '/', $path), '/');
    }

    private function row(string $path): ?StoredFile
    {
        $path = $this->normalize($path);

        return $path === '' ? null : StoredFile::query()->where('path', $path)->first();
    }

    private function detectMimeType(string $contents): ?string
    {
        if ($contents === '' || ! function_exists('finfo_open')) {
            return null;
        }

        $mime = @finfo_buffer(finfo_open(FILEINFO_MIME_TYPE), $contents);

        return is_string($mime) && $mime !== '' ? $mime : null;
    }

    private function attributes(StoredFile $file): FileAttributes
    {
        $contents = (string) ($file->contents ?? '');

        return new FileAttributes(
            $file->path,
            strlen($contents),
            'private',
            $file->updated_at?->timestamp,
            $file->mime_type ?: $this->detectMimeType($contents)
        );
    }

    public function fileExists(string $path): bool
    {
        return $this->row($path) !== null;
    }

    public function directoryExists(string $path): bool
    {
        $path = $this->normalize($path);
        if ($path === '') {
            return true;
        }

        return StoredFile::query()->where('path', 'like', $path . '/%')->exists();
    }

    public function write(string $path, string $contents, Config $config): void
    {
        StoredFile::query()->updateOrCreate(
            ['path' => $this->normalize($path)],
            [
                'contents' => $contents,
                'mime_type' => $this->detectMimeType($contents),
            ]
        );
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->write($path, stream_get_contents($contents), $config);
    }

    public function read(string $path): string
    {
        $row = $this->row($path);
        if ($row === null) {
            throw UnableToReadFile::fromLocation($path, 'File not found in stored_files.');
        }

        return (string) ($row->contents ?? '');
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        StoredFile::query()->where('path', $this->normalize($path))->delete();
    }

    public function deleteDirectory(string $path): void
    {
        $path = $this->normalize($path);
        if ($path === '') {
            StoredFile::query()->delete();

            return;
        }

        StoredFile::query()
            ->where('path', $path)
            ->orWhere('path', 'like', $path . '/%')
            ->delete();
    }

    public function createDirectory(string $path, Config $config): void
    {
        // Directories are implicit in file paths.
    }

    public function setVisibility(string $path, string $visibility): void
    {
        // All stored files are private.
    }

    public function visibility(string $path): FileAttributes
    {
        $row = $this->row($path);
        if ($row === null) {
            throw UnableToRetrieveMetadata::visibility($path, 'File not found in stored_files.');
        }

        return $this->attributes($row);
    }

    public function mimeType(string $path): FileAttributes
    {
        $row = $this->row($path);
        if ($row === null) {
            throw UnableToRetrieveMetadata::mimeType($path, 'File not found in stored_files.');
        }

        return $this->attributes($row);
    }

    public function lastModified(string $path): FileAttributes
    {
        $row = $this->row($path);
        if ($row === null) {
            throw UnableToRetrieveMetadata::lastModified($path, 'File not found in stored_files.');
        }

        return $this->attributes($row);
    }

    public function fileSize(string $path): FileAttributes
    {
        $row = $this->row($path);
        if ($row === null) {
            throw UnableToRetrieveMetadata::fileSize($path, 'File not found in stored_files.');
        }

        return $this->attributes($row);
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $prefix = $this->normalize($path);
        $query = StoredFile::query()->orderBy('path');
        if ($prefix !== '') {
            $query->where('path', 'like', $prefix . '/%');
        }

        $attributes = [];
        $directories = [];
        foreach ($query->get() as $file) {
            $relative = $prefix === '' ? $file->path : substr($file->path, strlen($prefix) + 1);
            if (! $deep && str_contains($relative, '/')) {
                $directories[$prefix . ($prefix === '' ? '' : '/') . explode('/', $relative)[0]] = true;
                continue;
            }

            $attributes[] = $this->attributes($file);

            if ($deep) {
                $segments = explode('/', $file->path);
                $current = '';
                foreach (array_slice($segments, 0, -1) as $segment) {
                    $current = $current === '' ? $segment : $current . '/' . $segment;
                    $directories[$current] = true;
                }
            }
        }

        foreach (array_keys($directories) as $directory) {
            $attributes[] = new DirectoryAttributes($directory, 'private');
        }

        return $attributes;
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $row = $this->row($source);
        if ($row === null) {
            throw UnableToReadFile::fromLocation($source, 'File not found in stored_files.');
        }

        StoredFile::query()->updateOrCreate(
            ['path' => $this->normalize($destination)],
            [
                'contents' => $row->contents,
                'mime_type' => $row->mime_type,
            ]
        );
        $row->delete();
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $row = $this->row($source);
        if ($row === null) {
            throw UnableToReadFile::fromLocation($source, 'File not found in stored_files.');
        }

        StoredFile::query()->updateOrCreate(
            ['path' => $this->normalize($destination)],
            [
                'contents' => $row->contents,
                'mime_type' => $row->mime_type,
            ]
        );
    }
}
