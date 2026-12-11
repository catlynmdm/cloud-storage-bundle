<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Unit;

use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Migration\MigrationOptions;
use Catlyn\CloudStorageBundle\Migration\Migrator;
use Catlyn\CloudStorageBundle\Storage\ErrorTranslator;
use Catlyn\CloudStorageBundle\Tests\Support\TestStorage;
use PHPUnit\Framework\TestCase;

final class MigratorTest extends TestCase
{
    private TestStorage $env;
    private Migrator $migrator;

    protected function setUp(): void
    {
        $this->env = new TestStorage(['enabled' => false]);
        $this->migrator = new Migrator($this->env->router, new ErrorTranslator());
        $this->env->local->write('a/1.jpg', 'one');
        $this->env->local->write('a/2.jpg', 'two!');
        $this->env->local->write('b/3.pdf', 'three');
    }

    public function testCopiesEverythingToTheBucket(): void
    {
        $r = $this->migrator->run(StorageTarget::Asset, new MigrationOptions());

        self::assertSame([3, 0, 0, 12, 3], [$r->copied, $r->skipped, $r->failed, $r->bytes, $r->total]);
        self::assertSame('two!', $this->env->cloud->read('a/2.jpg'));
        self::assertTrue($this->env->local->fileExists('a/2.jpg'), 'source is kept by default');
    }

    public function testRerunSkipsFilesAlreadyCopied(): void
    {
        $this->migrator->run(StorageTarget::Asset, new MigrationOptions());
        $this->env->local->write('b/4.pdf', 'new');
        $r = $this->migrator->run(StorageTarget::Asset, new MigrationOptions());

        self::assertSame(1, $r->copied);
        self::assertSame(3, $r->skipped);
    }

    public function testChangedFilesAreCopiedAgain(): void
    {
        $this->env->cloud->write('a/1.jpg', 'stale content');
        $r = $this->migrator->run(StorageTarget::Asset, new MigrationOptions(path: 'a'));

        self::assertSame(2, $r->copied);
        self::assertSame('one', $this->env->cloud->read('a/1.jpg'));
    }

    public function testChecksumCatchesSameSizeChanges(): void
    {
        $this->env->cloud->write('a/1.jpg', 'ONE');

        $plain = $this->migrator->run(StorageTarget::Asset, new MigrationOptions(path: 'a', dryRun: true));
        $verified = $this->migrator->run(StorageTarget::Asset, new MigrationOptions(path: 'a', dryRun: true, verifyChecksum: true));

        self::assertSame(1, $plain->skipped);
        self::assertSame(0, $verified->skipped);
    }

    public function testDryRunWritesNothing(): void
    {
        $r = $this->migrator->run(StorageTarget::Asset, new MigrationOptions(dryRun: true));

        self::assertSame(3, $r->copied);
        self::assertFalse($this->env->cloud->fileExists('a/1.jpg'));
    }

    public function testLimitAndPath(): void
    {
        $r = $this->migrator->run(StorageTarget::Asset, new MigrationOptions(path: 'a', limit: 1));

        self::assertSame(1, $r->processed());
        self::assertSame(1, $r->total);
        self::assertFalse($this->env->cloud->fileExists('b/3.pdf'));
    }

    public function testCopyBackToLocalAndDeleteSource(): void
    {
        $this->env->cloud->write('c/9.jpg', 'nine');
        $r = $this->migrator->run(StorageTarget::Asset, new MigrationOptions(direction: MigrationOptions::TO_LOCAL, path: 'c', deleteSource: true));

        self::assertSame(1, $r->copied);
        self::assertSame('nine', $this->env->local->read('c/9.jpg'));
        self::assertFalse($this->env->cloud->fileExists('c/9.jpg'));
    }

    public function testProgressCallbackSeesEveryFile(): void
    {
        $seen = [];
        $this->migrator->run(StorageTarget::Asset, new MigrationOptions(), null, function ($result, ?string $path) use (&$seen) {
            $path && $seen[] = $path;
        });
        sort($seen);

        self::assertSame(['a/1.jpg', 'a/2.jpg', 'b/3.pdf'], $seen);
    }
}
