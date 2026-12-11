<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Storage;

use Catlyn\CloudStorageBundle\Config\Settings;
use Catlyn\CloudStorageBundle\Config\SettingsRepository;
use Catlyn\CloudStorageBundle\Config\StorageTarget;
use League\Flysystem\FilesystemOperator;
use Psr\Container\ContainerInterface;

/**
 * Knows, per storage, the original local filesystem and the cloud one built from the saved setup.
 */
class StorageRouter
{
    /** @var array<string, FilesystemOperator> */
    private array $cloud = [];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AdapterFactory $factory,
        private readonly ContainerInterface $localStorages,
    ) {
    }

    public function settings(): Settings
    {
        return $this->settings->load();
    }

    public function isCloud(StorageTarget $target): bool
    {
        return $this->settings()->handles($target);
    }

    public function cloud(StorageTarget $target, ?Settings $settings = null): FilesystemOperator
    {
        $settings ??= $this->settings();
        $key = $target->value . '|' . $settings->fingerprint();

        if (\count($this->cloud) > 20) {
            $this->cloud = [];
        }

        return $this->cloud[$key] ??= $this->factory->createFilesystem($settings, $target);
    }

    public function hasLocal(StorageTarget $target): bool
    {
        return $this->localStorages->has($target->value);
    }

    public function local(StorageTarget $target): FilesystemOperator
    {
        return $this->localStorages->get($target->value);
    }

    /** @return list<StorageTarget> */
    public function availableTargets(): array
    {
        return array_values(array_filter(StorageTarget::cases(), fn (StorageTarget $t) => $this->hasLocal($t)));
    }
}
