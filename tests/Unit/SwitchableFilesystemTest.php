<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Unit;

use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Storage\SwitchableFilesystem;
use Catlyn\CloudStorageBundle\Tests\Support\TestStorage;
use League\Flysystem\StorageAttributes;
use League\Flysystem\UnableToReadFile;
use PHPUnit\Framework\TestCase;

final class SwitchableFilesystemTest extends TestCase
{
    private TestStorage $env;
    private SwitchableFilesystem $fs;

    protected function setUp(): void
    {
        $this->env = new TestStorage();
        $this->fs = new SwitchableFilesystem(StorageTarget::Asset, $this->env->router, $this->env->local);
    }

    public function testSwitchedOffEverythingStaysLocal(): void
    {
        $this->env->set(['enabled' => false]);
        $this->fs->write('a.jpg', 'local');

        self::assertFalse($this->fs->isCloud());
        self::assertTrue($this->env->local->fileExists('a.jpg'));
        self::assertFalse($this->env->cloud->fileExists('a.jpg'));
    }

    public function testStorageNotSelectedStaysLocal(): void
    {
        $fs = new SwitchableFilesystem(StorageTarget::Version, $this->env->router, $this->env->local);
        $fs->write('v/1', 'x');

        self::assertTrue($this->env->local->fileExists('v/1'));
        self::assertFalse($this->env->cloud->fileExists('v/1'));
    }

    public function testSwitchedOnWritesGoToTheBucket(): void
    {
        $this->fs->write('products/shoe.jpg', 'cloud');

        self::assertTrue($this->env->cloud->fileExists('products/shoe.jpg'));
        self::assertFalse($this->env->local->fileExists('products/shoe.jpg'));
        self::assertSame('cloud', $this->fs->read('products/shoe.jpg'));
    }

    public function testFilesNotYetCopiedAreReadFromLocalDisk(): void
    {
        $this->env->local->write('old.jpg', 'legacy');

        self::assertTrue($this->fs->fileExists('old.jpg'));
        self::assertSame('legacy', $this->fs->read('old.jpg'));
        self::assertSame(6, $this->fs->fileSize('old.jpg'));
    }

    public function testFallbackCanBeTurnedOff(): void
    {
        $this->env->set(['readFallback' => false]);
        $this->env->local->write('old.jpg', 'legacy');

        self::assertFalse($this->fs->fileExists('old.jpg'));
        $this->expectException(UnableToReadFile::class);
        $this->fs->read('old.jpg');
    }

    public function testListingMergesBothSidesWithoutDuplicates(): void
    {
        $this->env->local->write('dir/a.jpg', 'a');
        $this->env->local->write('dir/b.jpg', 'b');
        $this->env->cloud->write('dir/b.jpg', 'b');
        $this->env->cloud->write('dir/c.jpg', 'c');

        $paths = $this->fs->listContents('dir', true)->filter(fn (StorageAttributes $i) => $i->isFile())->map(fn (StorageAttributes $i) => $i->path())->toArray();
        sort($paths);

        self::assertSame(['dir/a.jpg', 'dir/b.jpg', 'dir/c.jpg'], $paths);
    }

    public function testDeleteRemovesBothCopies(): void
    {
        $this->env->local->write('x.jpg', '1');
        $this->env->cloud->write('x.jpg', '1');
        $this->fs->delete('x.jpg');

        self::assertFalse($this->env->cloud->fileExists('x.jpg'));
        self::assertFalse($this->env->local->fileExists('x.jpg'), 'a deleted file must not come back through the fallback');
    }

    public function testMovingAFileThatIsOnlyLocalUploadsIt(): void
    {
        $this->env->local->write('from.jpg', 'data');
        $this->fs->move('from.jpg', 'to.jpg');

        self::assertSame('data', $this->env->cloud->read('to.jpg'));
        self::assertFalse($this->env->local->fileExists('from.jpg'));
    }
}
