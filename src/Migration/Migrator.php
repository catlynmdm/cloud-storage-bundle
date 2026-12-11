<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Migration;

use Catlyn\CloudStorageBundle\Config\Settings;
use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Storage\ErrorTranslator;
use Catlyn\CloudStorageBundle\Storage\StorageRouter;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;

/**
 * Copies one storage between local disk and the bucket.
 *
 * Safe to stop and run again: files already present with the same size are skipped,
 * so a rerun only moves what is missing. The source is never touched unless asked to delete.
 */
class Migrator
{
    private const SAVE_EVERY = 50;

    public function __construct(
        private readonly StorageRouter $router,
        private readonly ErrorTranslator $errors,
        private readonly ?MigrationRunRepository $runs = null,
    ) {
    }

    /**
     * @param callable(MigrationResult, ?string): void|null $onProgress
     */
    public function run(StorageTarget $target, MigrationOptions $options, ?int $runId = null, ?callable $onProgress = null, ?Settings $settings = null): MigrationResult
    {
        $settings ??= $this->router->settings();
        $cloud = $this->router->cloud($target, $settings);
        $local = $this->router->local($target);
        [$source, $destination] = $options->direction === MigrationOptions::TO_CLOUD ? [$local, $cloud] : [$cloud, $local];

        $result = new MigrationResult();
        if ($options->count) {
            $result->total = $this->count($source, $options);
        }
        if ($runId) {
            $this->runs?->start($runId, $result->total);
        }
        $onProgress && $onProgress($result, null);

        try {
            foreach ($source->listContents($options->path, true) as $item) {
                if (!$item instanceof FileAttributes) {
                    continue;
                }
                if ($options->limit !== null && $result->processed() >= $options->limit) {
                    break;
                }

                $this->copyOne($source, $destination, $item, $options, $result);
                $result->lastPath = $item->path();
                $onProgress && $onProgress($result, $item->path());

                if ($result->processed() % self::SAVE_EVERY === 0 && $runId && $this->runs) {
                    $this->runs->progress($runId, $result);
                    if ($this->runs->isStopRequested($runId)) {
                        $result->stopped = true;
                        break;
                    }
                }
                if ($result->failed >= $options->maxErrors) {
                    throw new \RuntimeException(sprintf('Stopped after %d failed files. Fix the cause and run again, finished files are skipped.', $result->failed));
                }
            }
        } catch (\Throwable $e) {
            $runId && $this->runs?->finish($runId, $result, 'failed', $this->errors->translate($e, $settings->provider())['message'] . ' ' . $e->getMessage());
            throw $e;
        }

        if ($runId && $this->runs) {
            $status = $result->stopped ? 'stopped' : ($result->failed > 0 ? 'finished_with_errors' : 'finished');
            $this->runs->finish($runId, $result, $status);
        }

        return $result;
    }

    private function copyOne(FilesystemOperator $source, FilesystemOperator $destination, FileAttributes $item, MigrationOptions $options, MigrationResult $result): void
    {
        $path = $item->path();

        try {
            $size = $item->fileSize() ?? $source->fileSize($path);

            if ($options->skipExisting && $this->sameFile($source, $destination, $path, $size, $options->verifyChecksum)) {
                ++$result->skipped;
                $this->maybeDeleteSource($source, $path, $options);

                return;
            }

            if (!$options->dryRun) {
                $this->transfer($source, $destination, $path, $size, $options->attempts);
                $this->maybeDeleteSource($source, $path, $options);
            }

            ++$result->copied;
            $result->bytes += $size;
        } catch (\Throwable $e) {
            ++$result->failed;
            if (\count($result->failures) < 200) {
                $result->failures[] = ['path' => $path, 'error' => mb_substr($this->errors->translate($e)['detail'] ?: $e->getMessage(), 0, 300)];
            }
        }
    }

    private function transfer(FilesystemOperator $source, FilesystemOperator $destination, string $path, int $size, int $attempts): void
    {
        for ($try = 1; ; ++$try) {
            $stream = null;
            try {
                $stream = $source->readStream($path);
                $destination->writeStream($path, $stream);

                // Catches truncated uploads behind flaky proxies.
                $written = $destination->fileSize($path);
                if ($written !== $size) {
                    throw new \RuntimeException(sprintf('Size mismatch after copy: expected %d bytes, got %d.', $size, $written));
                }

                return;
            } catch (\Throwable $e) {
                if ($try >= $attempts) {
                    throw $e;
                }
                usleep((int) (min(8, 2 ** $try) * 250000 + random_int(0, 250000)));
            } finally {
                if (\is_resource($stream)) {
                    fclose($stream);
                }
            }
        }
    }

    private function sameFile(FilesystemOperator $source, FilesystemOperator $destination, string $path, int $size, bool $checksum): bool
    {
        try {
            if (!$destination->fileExists($path) || $destination->fileSize($path) !== $size) {
                return false;
            }
            if ($checksum) {
                return $source->checksum($path, ['checksum_algo' => 'md5']) === $destination->checksum($path, ['checksum_algo' => 'md5']);
            }

            return true;
        } catch (FilesystemException) {
            return false;
        }
    }

    private function maybeDeleteSource(FilesystemOperator $source, string $path, MigrationOptions $options): void
    {
        if ($options->deleteSource && !$options->dryRun) {
            $source->delete($path);
        }
    }

    private function count(FilesystemOperator $source, MigrationOptions $options): ?int
    {
        try {
            $n = 0;
            foreach ($source->listContents($options->path, true) as $item) {
                if ($item instanceof FileAttributes) {
                    ++$n;
                }
            }

            return $options->limit !== null ? min($n, $options->limit) : $n;
        } catch (FilesystemException) {
            return null;
        }
    }
}
