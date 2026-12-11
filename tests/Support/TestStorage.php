<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Support;

use Catlyn\CloudStorageBundle\Config\Settings;
use Catlyn\CloudStorageBundle\Config\SettingsRepository;
use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Security\SecretBox;
use Catlyn\CloudStorageBundle\Storage\AdapterFactory;
use Catlyn\CloudStorageBundle\Storage\StorageRouter;
use Doctrine\DBAL\DriverManager;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Psr\Container\ContainerInterface;

/**
 * In-memory stand-ins for the local storage and the cloud bucket.
 */
final class TestStorage
{
    public Settings $settings;
    public FilesystemOperator $local;
    public FilesystemOperator $cloud;
    public StorageRouter $router;

    public function __construct(array $settings = [])
    {
        $this->settings = Settings::fromArray(array_replace_recursive([
            'enabled' => true,
            'provider' => 's3',
            'bucket' => 'test-bucket',
            'storages' => ['asset', 'thumbnail'],
            's3' => ['accessKeyId' => 'AKIATEST', 'secretAccessKey' => 'env:TEST_SECRET'],
        ], $settings));
        $this->local = new Filesystem(new InMemoryFilesystemAdapter());
        $this->cloud = new Filesystem(new InMemoryFilesystemAdapter(), [], null, $urls = new FakeUrls(), $urls);

        $self = $this;
        $repo = new class(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $self) extends SettingsRepository {
            public function __construct($db, private readonly TestStorage $storage)
            {
                parent::__construct($db);
            }

            public function load(): Settings
            {
                return $this->storage->settings;
            }
        };
        $factory = new class(new SecretBox(null, 'test-secret'), $self) extends AdapterFactory {
            public function __construct(SecretBox $box, private readonly TestStorage $storage)
            {
                parent::__construct($box);
            }

            public function createFilesystem(Settings $settings, StorageTarget $target): FilesystemOperator
            {
                return $this->storage->cloud;
            }
        };
        $locals = new class($self) implements ContainerInterface {
            public function __construct(private readonly TestStorage $storage)
            {
            }

            public function get(string $id): FilesystemOperator
            {
                return $this->storage->local;
            }

            public function has(string $id): bool
            {
                return \in_array($id, ['asset', 'thumbnail', 'version'], true);
            }
        };

        $this->router = new StorageRouter($repo, $factory, $locals);
    }

    public function set(array $changes): void
    {
        $this->settings = $this->settings->with($changes);
    }
}
