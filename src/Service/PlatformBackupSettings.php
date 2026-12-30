<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\{BackupPolicy, Utilisateur};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException, BadRequestHttpException, ConflictHttpException, UnprocessableEntityHttpException};

final class PlatformBackupSettings
{
    public function __construct(private EntityManagerInterface $em, private ActivityLogService $activity) {}

    private function authorize(Utilisateur $user): void
    {
        $db = $this->em->getConnection();
        $row = $db->fetchAssociative('SELECT actif,roles FROM utilisateur WHERE id=?'.($db->isTransactionActive() ? ' FOR UPDATE' : ''), [$user->getId()]);
        $roles = $row ? json_decode($row['roles'], true) : null;
        if (!$row || !(bool)$row['actif'] || !is_array($roles) || !in_array('ROLE_PLATFORM_ADMIN', $roles, true)) {
            throw new AccessDeniedHttpException('Platform administration permission is required.');
        }
    }
    private function policy(bool $lock): BackupPolicy
    {
        $query = $this->em->getRepository(BackupPolicy::class)->createQueryBuilder('p')->where('p.scopeKey=:scope')->setParameter('scope', 'platform')->getQuery();
        if ($lock) $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $policy = $query->getOneOrNullResult();
        if (!$policy) throw new ConflictHttpException('Platform backup settings are missing.');
        if ($lock) $this->em->refresh($policy, LockMode::PESSIMISTIC_WRITE);
        return $policy;
    }
    private function result(BackupPolicy $policy): array
    {
        $data = $policy->data();
        return ['policy' => $data, 'effective' => BackupSettings::validate(array_replace(BackupSettings::DEFAULTS, $data['settings'])),
            'defaults' => BackupSettings::DEFAULTS, 'lastSuccessfulCopyProtected' => true,
            'retainedSnapshotFilesProtected' => true, 'firstFailureAlertRequired' => true,
            'schedulerConnected' => false, 'destinationConnected' => false,
            'executionStatus' => 'settings_only', 'changesDoNotDeleteExistingCopies' => true];
    }
    public function read(Utilisateur $user): array
    {
        $this->authorize($user); return $this->result($this->policy(false));
    }
    public function update(Utilisateur $user, Request $request): array
    {
        $this->authorize($user);
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')
            || count($data) !== 3 || array_diff(array_keys($data), ['expectedVersion', 'settings', 'reason'])
            || !is_int($data['expectedVersion'] ?? null) || $data['expectedVersion'] < 0
            || !is_array($data['settings'] ?? null) || !is_string($data['reason'] ?? null)
            || trim($data['reason']) === '' || mb_strlen($data['reason']) > 1000) {
            throw new UnprocessableEntityHttpException('Supply current version, complete settings and a reason.');
        }
        $settings = BackupSettings::validate($data['settings']);
        return $this->em->wrapInTransaction(function () use ($user, $data, $settings): array {
            $this->authorize($user); $policy = $this->policy(true); $old = $policy->data();
            if ($old['version'] !== $data['expectedVersion']) throw new ConflictHttpException('Backup settings changed; reload before saving.');
            $policy->change($settings, trim($data['reason']), $user->getId()); $this->em->flush();
            $this->activity->logUpdate('BackupPolicy', $policy->getId(), $old, $policy->data());
            return $this->result($policy);
        });
    }
}
