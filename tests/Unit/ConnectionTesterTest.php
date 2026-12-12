<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Unit;

use Catlyn\CloudStorageBundle\Config\Settings;
use Catlyn\CloudStorageBundle\Security\SecretBox;
use Catlyn\CloudStorageBundle\Storage\AdapterFactory;
use Catlyn\CloudStorageBundle\Storage\ConnectionTester;
use Catlyn\CloudStorageBundle\Storage\ErrorTranslator;
use League\Flysystem\Config;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\UrlGeneration\PublicUrlGenerator;
use League\Flysystem\UrlGeneration\TemporaryUrlGenerator;
use League\Flysystem\Visibility;
use PHPUnit\Framework\TestCase;

final class ConnectionTesterTest extends TestCase
{
    public function testRoundTripPassesAndLeavesNothingBehind(): void
    {
        $adapter = new ProbeBucket();
        $result = $this->tester($adapter)->test($this->settings());

        self::assertTrue($result['ok']);
        self::assertSame(['connect', 'list', 'write', 'read', 'delete'], array_column($result['steps'], 'key'));
        self::assertSame([], iterator_to_array($adapter->listContents('', true)));
    }

    public function testReadOnlyKeyIsToldThatUploadsAreNotAllowed(): void
    {
        if (!class_exists(\Aws\S3\Exception\S3Exception::class)) {
            self::markTestSkipped('AWS SDK not installed.');
        }
        $adapter = new class extends ProbeBucket {
            public function write(string $path, string $contents, Config $config): void
            {
                throw UnableToWriteFile::atLocation($path, 'denied', new \Aws\S3\Exception\S3Exception('denied', new \Aws\Command('PutObject'), ['code' => 'AccessDenied']));
            }
        };
        $result = $this->tester($adapter)->test($this->settings());
        $steps = array_column($result['steps'], null, 'key');

        self::assertFalse($result['ok']);
        self::assertSame('ok', $steps['list']['status']);
        self::assertSame('failed', $steps['write']['status']);
        self::assertStringContainsString('not allowed to upload', $steps['write']['message']);
        self::assertStringContainsString('s3:PutObject', $steps['write']['fix']);
        self::assertArrayNotHasKey('delete', $steps, 'no clean-up step when nothing was uploaded');
    }

    public function testProbeDoesNotRetry(): void
    {
        $seen = null;
        $factory = new class(new SecretBox(null, 'test'), $seen) extends AdapterFactory {
            public function __construct(SecretBox $box, private ?Settings &$seen)
            {
                parent::__construct($box);
            }

            public function createAdapter(Settings $settings, string $prefix, string $visibility = Visibility::PRIVATE): FilesystemAdapter
            {
                $this->seen = $settings;

                return new ProbeBucket();
            }
        };
        (new ConnectionTester($factory, new ErrorTranslator()))->test($this->settings());

        self::assertSame(0, $seen->retries());
    }

    private function tester(FilesystemAdapter $adapter): ConnectionTester
    {
        $factory = new class(new SecretBox(null, 'test'), $adapter) extends AdapterFactory {
            public function __construct(SecretBox $box, private readonly FilesystemAdapter $adapter)
            {
                parent::__construct($box);
            }

            public function createAdapter(Settings $settings, string $prefix, string $visibility = Visibility::PRIVATE): FilesystemAdapter
            {
                return $this->adapter;
            }
        };

        return new ConnectionTester($factory, new ErrorTranslator());
    }

    private function settings(): Settings
    {
        return Settings::defaults()->with(['provider' => 's3', 'bucket' => 'test-bucket', 's3' => ['accessKeyId' => 'AKIATEST', 'secretAccessKey' => 'env:TEST_SECRET']]);
    }
}

/** In-memory bucket that can also hand out links, like the real adapters. */
class ProbeBucket extends InMemoryFilesystemAdapter implements PublicUrlGenerator, TemporaryUrlGenerator
{
    public function publicUrl(string $path, Config $config): string
    {
        return 'https://bucket.example.test/' . $path;
    }

    public function temporaryUrl(string $path, \DateTimeInterface $expiresAt, Config $config): string
    {
        return 'https://bucket.example.test/' . $path . '?signed=1';
    }
}
