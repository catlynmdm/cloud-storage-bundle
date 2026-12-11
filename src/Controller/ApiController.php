<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Controller;

use Catlyn\CloudStorageBundle\Config\Provider;
use Catlyn\CloudStorageBundle\Config\SettingsManager;
use Catlyn\CloudStorageBundle\Config\SettingsRepository;
use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Exception\ValidationException;
use Catlyn\CloudStorageBundle\Health\HealthChecker;
use Catlyn\CloudStorageBundle\Log\ActivityLog;
use Catlyn\CloudStorageBundle\Migration\MigrationLauncher;
use Catlyn\CloudStorageBundle\Migration\MigrationOptions;
use Catlyn\CloudStorageBundle\Migration\MigrationRunRepository;
use Catlyn\CloudStorageBundle\Security\AccessGuard;
use Catlyn\CloudStorageBundle\Security\CsrfGuard;
use Catlyn\CloudStorageBundle\Security\SecretBox;
use Catlyn\CloudStorageBundle\Storage\ConnectionTester;
use Catlyn\CloudStorageBundle\Storage\ErrorTranslator;
use Catlyn\CloudStorageBundle\Storage\StorageRouter;
use Catlyn\Model\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * JSON API behind the setup screen. The new Catlyn UI can call it directly as well.
 */
#[Route('/admin/catlyn/cloud-storage/api', name: 'catlyn_cloud_storage_api_')]
final class ApiController extends AbstractController
{
    public function __construct(
        private readonly AccessGuard $access,
        private readonly CsrfGuard $csrf,
        private readonly SettingsManager $settings,
        private readonly SettingsRepository $repository,
        private readonly ConnectionTester $tester,
        private readonly HealthChecker $health,
        private readonly MigrationRunRepository $runs,
        private readonly MigrationLauncher $launcher,
        private readonly ActivityLog $log,
        private readonly SecretBox $secrets,
        private readonly StorageRouter $router,
        private readonly ErrorTranslator $errors,
    ) {
    }

    #[Route('/state', name: 'state', methods: ['GET'])]
    public function state(Request $request): JsonResponse
    {
        return $this->guarded($request, false, fn () => $this->statePayload());
    }

    #[Route('/test', name: 'test', methods: ['POST'])]
    public function test(Request $request): JsonResponse
    {
        return $this->guarded($request, true, function (User $user) use ($request) {
            $candidate = $this->settings->fromInput($this->body($request));
            $this->settings->validate($candidate);
            $result = $this->tester->test($candidate);
            $this->log->record('connection.tested', $result['ok'] ? 'Connection test passed.' : 'Connection test failed: ' . $this->firstFailure($result), $result['ok'] ? 'info' : 'warning', ['provider' => $candidate->provider()->value, 'bucket' => $candidate->bucket(), 'ms' => $result['durationMs']], $user->getId(), $user->getName());

            return $result;
        });
    }

    #[Route('/save', name: 'save', methods: ['POST'])]
    public function save(Request $request): JsonResponse
    {
        return $this->guarded($request, true, function (User $user) use ($request) {
            $settings = $this->settings->fromInput($this->body($request));
            // While cloud storage is live, a change only lands if the new setup passes the test.
            if ($settings->isEnabled()) {
                $this->settings->validate($settings);
                $test = $this->tester->test($settings);
                if (!$test['ok']) {
                    return new JsonResponse(['ok' => false, 'message' => 'Changes were not saved because cloud storage is on and the new settings failed the connection test.', 'test' => $test], 409);
                }
            }
            $this->settings->save($settings, $user->getId(), $user->getName());

            return $this->statePayload();
        });
    }

    #[Route('/enable', name: 'enable', methods: ['POST'])]
    public function enable(Request $request): JsonResponse
    {
        return $this->guarded($request, true, function (User $user) {
            // Always re-test the saved setup right before switching, credentials may have changed since.
            $current = $this->settings->current()->with(['enabled' => true]);
            $this->settings->validate($current);
            $test = $this->tester->test($current);
            if (!$test['ok']) {
                return new JsonResponse(['ok' => false, 'message' => 'Cloud storage was not switched on because the connection test failed.', 'test' => $test], 409);
            }
            $this->settings->setEnabled(true, $user->getId(), $user->getName());

            return ['ok' => true, 'test' => $test] + $this->statePayload();
        });
    }

    #[Route('/disable', name: 'disable', methods: ['POST'])]
    public function disable(Request $request): JsonResponse
    {
        return $this->guarded($request, true, function (User $user) {
            $this->settings->setEnabled(false, $user->getId(), $user->getName());

            return ['ok' => true] + $this->statePayload();
        });
    }

    #[Route('/health', name: 'health', methods: ['GET'])]
    public function health(Request $request): JsonResponse
    {
        return $this->guarded($request, false, fn () => $this->health->check($request->query->getBoolean('live', true)));
    }

    #[Route('/migrations', name: 'migrations', methods: ['GET'])]
    public function migrations(Request $request): JsonResponse
    {
        return $this->guarded($request, false, fn () => ['runs' => $this->runs->latest(20)]);
    }

    #[Route('/migrations', name: 'migration_start', methods: ['POST'])]
    public function startMigration(Request $request): JsonResponse
    {
        return $this->guarded($request, true, function (User $user) use ($request) {
            $body = $this->body($request);
            $target = StorageTarget::tryFrom((string) ($body['storage'] ?? ''));
            if (!$target || !$this->router->hasLocal($target)) {
                throw new ValidationException(['storage' => 'Pick which files to copy.']);
            }
            $direction = (string) ($body['direction'] ?? MigrationOptions::TO_CLOUD);
            if (!\in_array($direction, [MigrationOptions::TO_CLOUD, MigrationOptions::TO_LOCAL], true)) {
                throw new ValidationException(['direction' => 'Choose whether to copy to the cloud or back to this server.']);
            }
            if ($active = $this->runs->activeFor($target->value)) {
                throw new ValidationException(['storage' => sprintf('A copy of %s is already running (run #%d).', strtolower($target->label()), $active['id'])]);
            }
            $this->settings->validate($this->settings->current());

            $run = $this->launcher->launch($target, $direction, !empty($body['dryRun']));
            $this->log->record('migration.started', sprintf('Copy of %s %s started (run #%d).', strtolower($target->label()), $direction === MigrationOptions::TO_CLOUD ? 'to the cloud' : 'back to this server', $run['id']), 'info', ['run' => $run['id']], $user->getId(), $user->getName());

            return ['run' => $run, 'command' => $this->launcher->command($target, $direction, !empty($body['dryRun']))];
        });
    }

    #[Route('/migrations/{id}/stop', name: 'migration_stop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function stopMigration(Request $request, int $id): JsonResponse
    {
        return $this->guarded($request, true, function (User $user) use ($id) {
            $stopped = $this->runs->requestStop($id);
            if ($stopped) {
                $this->log->record('migration.stop_requested', sprintf('Stop requested for run #%d.', $id), 'info', [], $user->getId(), $user->getName());
            }

            return ['ok' => $stopped, 'run' => $this->runs->find($id)];
        });
    }

    #[Route('/log', name: 'log', methods: ['GET'])]
    public function log(Request $request): JsonResponse
    {
        return $this->guarded($request, false, fn () => ['entries' => $this->log->latest(min(200, $request->query->getInt('limit', 50)))]);
    }

    private function statePayload(): array
    {
        $settings = $this->settings->current();
        $available = $this->router->availableTargets();

        return [
            'settings' => $this->settings->publicView($settings),
            'enabled' => $settings->isEnabled(),
            'version' => $this->repository->version(),
            'updatedAt' => $this->repository->updatedAt(),
            'dedicatedKey' => $this->secrets->hasDedicatedKey(),
            'providers' => array_map(static fn (Provider $p) => [
                'value' => $p->value, 'label' => $p->label(), 'installed' => $p->isInstalled(), 'package' => $p->requiredPackage(),
            ], Provider::cases()),
            'storages' => array_map(static fn (StorageTarget $t) => [
                'value' => $t->value, 'label' => $t->label(), 'help' => $t->help(), 'available' => \in_array($t, $available, true),
            ], StorageTarget::cases()),
            'runs' => $this->runs->latest(10),
            'log' => $this->log->latest(25),
        ];
    }

    private function body(Request $request): array
    {
        $data = json_decode($request->getContent() ?: '{}', true);

        return \is_array($data) ? $data : [];
    }

    private function firstFailure(array $result): string
    {
        foreach ($result['steps'] as $step) {
            if ($step['status'] === 'failed') {
                return $step['label'] . ' - ' . ($step['message'] ?? '');
            }
        }

        return '';
    }

    private function guarded(Request $request, bool $write, callable $fn): JsonResponse
    {
        try {
            $user = $this->access->denyUnlessAllowed($request);
            if ($write) {
                $this->csrf->check($request);
            }
            $data = $fn($user);
            $response = $data instanceof JsonResponse ? $data : new JsonResponse($data);
        } catch (AccessDeniedException $e) {
            $response = new JsonResponse(['message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            $response = new JsonResponse(['message' => 'Some fields need attention.', 'errors' => $e->getErrors()], 422);
        } catch (\Throwable $e) {
            $translated = $this->errors->translate($e);
            $this->log->record('error', $translated['message'], 'error', ['detail' => $translated['detail']]);
            $response = new JsonResponse(['message' => $translated['message'], 'fix' => $translated['fix'], 'detail' => $translated['detail']], 500);
        }
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
