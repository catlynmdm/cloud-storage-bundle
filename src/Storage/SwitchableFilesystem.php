<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Storage;

use Catlyn\CloudStorageBundle\Config\StorageTarget;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\StorageAttributes;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\WhitespacePathNormalizer;

/**
 * Stands in for a Catlyn storage service (catlyn.asset.storage and friends).
 *
 * When the storage is not moved to the cloud every call goes to the original local filesystem.
 * When it is, writes go to the bucket; with read fallback on, files that were not migrated yet
 * are still read from local disk so nothing breaks halfway through a migration.
 */
class SwitchableFilesystem implements FilesystemOperator
{
    private readonly StorageTarget $target;

    public function __construct(
        string|StorageTarget $target,
        private readonly StorageRouter $router,
        private readonly FilesystemOperator $local,
    ) {
        $this->target = \is_string($target) ? StorageTarget::from($target) : $target;
    }

    public function target(): StorageTarget
    {
        return $this->target;
    }

    public function isCloud(): bool
    {
        return $this->router->isCloud($this->target);
    }

    private function primary(): FilesystemOperator
    {
        return $this->isCloud() ? $this->router->cloud($this->target) : $this->local;
    }

    private function fallbackEnabled(): bool
    {
        return $this->isCloud() && $this->router->settings()->readFallback();
    }

    /**
     * Runs a read on the bucket and retries it on local disk when the file only exists there.
     */
    private function withFallback(string $path, callable $op): mixed
    {
        if (!$this->fallbackEnabled()) {
            return $op($this->primary());
        }

        try {
            return $op($this->router->cloud($this->target));
        } catch (FilesystemException $e) {
            if ($this->localHas($path)) {
                return $op($this->local);
            }
            throw $e;
        }
    }

    private function localHas(string $path): bool
    {
        try {
            return $this->local->fileExists($path);
        } catch (FilesystemException) {
            return false;
        }
    }

    public function fileExists(string $location): bool
    {
        if ($this->primary()->fileExists($location)) {
            return true;
        }

        return $this->fallbackEnabled() && $this->localHas($location);
    }

    public function directoryExists(string $location): bool
    {
        if ($this->primary()->directoryExists($location)) {
            return true;
        }

        return $this->fallbackEnabled() && $this->local->directoryExists($location);
    }

    public function has(string $location): bool
    {
        return $this->fileExists($location) || $this->directoryExists($location);
    }

    public function read(string $location): string
    {
        return $this->withFallback($location, static fn (FilesystemOperator $fs) => $fs->read($location));
    }

    public function readStream(string $location)
    {
        return $this->withFallback($location, static fn (FilesystemOperator $fs) => $fs->readStream($location));
    }

    public function listContents(string $location, bool $deep = self::LIST_SHALLOW): DirectoryListing
    {
        if (!$this->fallbackEnabled()) {
            return $this->primary()->listContents($location, $deep);
        }

        $cloud = $this->router->cloud($this->target);
        $local = $this->local;

        // Merge both sides while the migration is running, cloud entries win.
        return new DirectoryListing((static function () use ($cloud, $local, $location, $deep) {
            $seen = [];
            foreach ($cloud->listContents($location, $deep) as $item) {
                $seen[$item->path()] = true;
                yield $item;
            }
            try {
                /** @var StorageAttributes $item */
                foreach ($local->listContents($location, $deep) as $item) {
                    if (!isset($seen[$item->path()])) {
                        yield $item;
                    }
                }
            } catch (FilesystemException) {
                // Local folder may be gone already after a finished migration.
            }
        })());
    }

    public function lastModified(string $path): int
    {
        return $this->withFallback($path, static fn (FilesystemOperator $fs) => $fs->lastModified($path));
    }

    public function fileSize(string $path): int
    {
        return $this->withFallback($path, static fn (FilesystemOperator $fs) => $fs->fileSize($path));
    }

    public function mimeType(string $path): string
    {
        return $this->withFallback($path, static fn (FilesystemOperator $fs) => $fs->mimeType($path));
    }

    public function visibility(string $path): string
    {
        return $this->withFallback($path, static fn (FilesystemOperator $fs) => $fs->visibility($path));
    }

    public function write(string $location, string $contents, array $config = []): void
    {
        $this->primary()->write($location, $contents, $config);
    }

    public function writeStream(string $location, $contents, array $config = []): void
    {
        $this->primary()->writeStream($location, $contents, $config);
    }

    public function setVisibility(string $path, string $visibility): void
    {
        $this->primary()->setVisibility($path, $visibility);
    }

    public function delete(string $location): void
    {
        $this->primary()->delete($location);

        // Stops a deleted file from coming back through the local fallback.
        if ($this->fallbackEnabled()) {
            try {
                $this->local->delete($location);
            } catch (UnableToDeleteFile) {
            }
        }
    }

    public function deleteDirectory(string $location): void
    {
        $this->primary()->deleteDirectory($location);

        if ($this->fallbackEnabled()) {
            try {
                $this->local->deleteDirectory($location);
            } catch (FilesystemException) {
            }
        }
    }

    public function createDirectory(string $location, array $config = []): void
    {
        $this->primary()->createDirectory($location, $config);
    }

    public function move(string $source, string $destination, array $config = []): void
    {
        if ($this->fallbackEnabled() && !$this->router->cloud($this->target)->fileExists($source) && $this->localHas($source)) {
            $this->copyFromLocal($source, $destination, $config);
            $this->local->delete($source);

            return;
        }

        try {
            $this->primary()->move($source, $destination, $config);
        } catch (UnableToMoveFile $e) {
            if (!$this->isCloud() || !$this->moveDirectory($source, $destination, $config)) {
                throw $e;
            }
        }
    }

    /**
     * Buckets have no folders to rename, so a folder is moved file by file. Catlyn relies on this
     * to take the thumbnails along when an asset or folder is moved.
     */
    private function moveDirectory(string $source, string $destination, array $config): bool
    {
        $normalizer = new WhitespacePathNormalizer();
        $from = $normalizer->normalizePath($source);
        $to = $normalizer->normalizePath($destination);
        if ($from === '' || $from === $to) {
            return false;
        }

        $files = [];
        foreach ($this->listContents($from, self::LIST_DEEP) as $item) {
            if ($item->isFile() && str_starts_with($item->path(), $from . '/')) {
                $files[] = $item->path();
            }
        }
        if ($files === []) {
            return false;
        }

        foreach ($files as $path) {
            $this->move($path, $to . substr($path, \strlen($from)), $config);
        }
        $this->deleteDirectory($from);

        return true;
    }

    public function copy(string $source, string $destination, array $config = []): void
    {
        if ($this->fallbackEnabled() && !$this->router->cloud($this->target)->fileExists($source) && $this->localHas($source)) {
            $this->copyFromLocal($source, $destination, $config);

            return;
        }

        $this->primary()->copy($source, $destination, $config);
    }

    private function copyFromLocal(string $source, string $destination, array $config): void
    {
        $stream = $this->local->readStream($source);
        try {
            $this->router->cloud($this->target)->writeStream($destination, $stream, $config);
        } finally {
            if (\is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function publicUrl(string $path, array $config = []): string
    {
        return $this->primary()->publicUrl($path, $config);
    }

    public function temporaryUrl(string $path, \DateTimeInterface $expiresAt, array $config = []): string
    {
        return $this->primary()->temporaryUrl($path, $expiresAt, $config);
    }

    public function checksum(string $path, array $config = []): string
    {
        return $this->withFallback($path, static fn (FilesystemOperator $fs) => $fs->checksum($path, $config));
    }
}
