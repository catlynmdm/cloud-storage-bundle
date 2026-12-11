<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Config;

use Catlyn\CloudStorageBundle\Exception\ValidationException;
use Catlyn\CloudStorageBundle\Log\ActivityLog;
use Catlyn\CloudStorageBundle\Security\SecretBox;

/**
 * Turns form input into saved settings: keeps untouched secrets, seals new ones,
 * validates, and records what changed (never the secret values).
 */
class SettingsManager
{
    public function __construct(
        private readonly SettingsRepository $repository,
        private readonly SettingsValidator $validator,
        private readonly SecretBox $secrets,
        private readonly ActivityLog $log,
    ) {
    }

    public function current(): Settings
    {
        return $this->repository->load();
    }

    /**
     * Applies form input on top of the saved settings.
     * A secret field left empty keeps the saved value; {"clear": true} removes it.
     */
    public function fromInput(array $input, ?Settings $base = null): Settings
    {
        $base ??= $this->current();
        $current = $base->toArray();

        foreach (Settings::SECRET_FIELDS as $provider => $fields) {
            foreach ($fields as $field) {
                if (!isset($input[$provider]) || !\is_array($input[$provider]) || !\array_key_exists($field, $input[$provider])) {
                    continue;
                }
                $value = $input[$provider][$field];
                if (\is_array($value) && !empty($value['clear'])) {
                    $input[$provider][$field] = '';
                } elseif (!\is_string($value) || trim($value) === '') {
                    $input[$provider][$field] = $current[$provider][$field] ?? '';
                } else {
                    $input[$provider][$field] = $this->secrets->seal(trim($value));
                }
            }
        }

        // Never let the form flip the switch; enabling has its own endpoint with a mandatory test.
        unset($input['enabled']);

        return $base->with($input);
    }

    /** @throws ValidationException */
    public function validate(Settings $settings): void
    {
        $this->validator->validate($settings);
    }

    /** @throws ValidationException */
    public function save(Settings $settings, ?int $userId = null, ?string $userName = null, string $action = 'settings.saved'): int
    {
        $this->validator->validate($settings);
        $before = $this->current();
        $version = $this->repository->save($settings, $userId);

        $this->log->record($action, $this->describeChange($before, $settings), 'info', ['changed' => $this->changedKeys($before, $settings), 'version' => $version], $userId, $userName);

        return $version;
    }

    public function setEnabled(bool $enabled, ?int $userId = null, ?string $userName = null): int
    {
        $settings = $this->current()->with(['enabled' => $enabled]);
        if ($enabled) {
            $this->validator->validate($settings);
        }

        return $this->save($settings, $userId, $userName, $enabled ? 'storage.enabled' : 'storage.disabled');
    }

    /** Settings as the UI may see them: secrets replaced by a short safe description. */
    public function publicView(?Settings $settings = null): array
    {
        $data = ($settings ?? $this->current())->toArray();
        foreach (Settings::SECRET_FIELDS as $provider => $fields) {
            foreach ($fields as $field) {
                $data[$provider][$field] = $this->secrets->describe((string) ($data[$provider][$field] ?? ''));
            }
        }

        return $data;
    }

    private function describeChange(Settings $before, Settings $after): string
    {
        if ($before->isEnabled() !== $after->isEnabled()) {
            return $after->isEnabled()
                ? sprintf('Cloud storage switched on (%s, %s).', $after->provider()->label(), $after->bucket())
                : 'Cloud storage switched off. Files are read from and written to this server again.';
        }
        $keys = $this->changedKeys($before, $after);

        return $keys === [] ? 'Settings saved, nothing changed.' : 'Settings changed: ' . implode(', ', $keys) . '.';
    }

    /** @return list<string> */
    private function changedKeys(Settings $before, Settings $after): array
    {
        $a = $this->flatten($before->toArray());
        $b = $this->flatten($after->toArray());
        $keys = [];
        foreach ($b as $k => $v) {
            if (($a[$k] ?? null) !== $v) {
                $keys[] = $k;
            }
        }

        return $keys;
    }

    private function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $key = $prefix === '' ? (string) $k : $prefix . '.' . $k;
            if (\is_array($v) && !array_is_list($v)) {
                $out += $this->flatten($v, $key);
            } else {
                $out[$key] = \is_array($v) ? implode(',', $v) : $v;
            }
        }

        return $out;
    }
}
