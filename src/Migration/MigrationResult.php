<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Migration;

final class MigrationResult
{
    public int $copied = 0;
    public int $skipped = 0;
    public int $failed = 0;
    public int $bytes = 0;
    public ?int $total = null;
    public ?string $lastPath = null;
    public bool $stopped = false;
    /** @var list<array{path: string, error: string}> */
    public array $failures = [];

    public function processed(): int
    {
        return $this->copied + $this->skipped + $this->failed;
    }
}
