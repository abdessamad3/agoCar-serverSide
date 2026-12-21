<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\AgencyRentalPolicy;
use App\Entity\Company;
use App\Entity\RentalPolicy;
use App\Entity\RentalPolicyChange;
use App\Entity\Utilisateur;
use App\Security\Workspace\WorkspaceAccess;
use App\Security\Workspace\WorkspaceAccessResolver;
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Versioned policy configuration only; accepted rental snapshots are never changed. */
final class WorkspaceRentalPolicies
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context, private WorkspaceAccessResolver $resolver) {}

    private function access(Utilisateur $user, Request $request, bool $write = false): WorkspaceAccess
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access, $write); return $access;
    }
    private function authorize(WorkspaceAccess $access, bool $write): void
    {
        if (!$access->allows('policy.view') || ($write && !$access->allows('policy.manage'))) throw new AccessDeniedHttpException('Rental policy permission is required.');
    }
    private function companyRow(Company $company, bool $lock = false): ?RentalPolicy
    {
        $query = $this->em->getRepository(RentalPolicy::class)->createQueryBuilder('p')->where('p.company = :company')->setParameter('company', $company)->getQuery();
        if ($lock) $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $row = $query->getOneOrNullResult();
        if ($lock && $row) $this->em->refresh($row, LockMode::PESSIMISTIC_WRITE);
        return $row;
    }
    private function agencyRow(WorkspaceAccess $access, bool $lock = false): ?AgencyRentalPolicy
    {
        $query = $this->em->getRepository(AgencyRentalPolicy::class)->createQueryBuilder('p')->where('p.bureau = :bureau')->setParameter('bureau', $access->bureau)->getQuery();
        if ($lock) $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $row = $query->getOneOrNullResult();
        if ($lock && $row) $this->em->refresh($row, LockMode::PESSIMISTIC_WRITE);
        return $row;
    }
    private function raw(?RentalPolicy $row): array
    {
        return ['platformValues' => $row?->getPlatformValues() ?? [], 'companyValues' => $row?->getCompanyValues() ?? [], 'delegation' => $row?->getDelegation()];
    }
    private function result(?RentalPolicy $company, ?AgencyRentalPolicy $agency = null): array
    {
        $raw = $this->raw($company); $values = array_replace(RentalPolicyDefinition::DEFAULTS, $raw['platformValues']);
        $sources = array_fill_keys(array_keys($values), 'default');
        foreach ($raw['platformValues'] as $key => $unused) $sources[$key] = 'platform';
        $bounds = $raw['delegation'] ?? RentalPolicyDefinition::defaultsDelegation(); $inactive = [];
        foreach (['company' => $raw['companyValues'], 'agency' => $agency?->getValues() ?? []] as $scope => $overrides) {
            foreach ($overrides as $key => $value) {
                if (RentalPolicyDefinition::permitted($key, $value, $bounds)) { $values[$key] = $value; $sources[$key] = $scope; }
                else $inactive[$scope][$key] = $value;
            }
        }
        return ['effective' => $values, 'sources' => $sources, 'companyVersion' => $company?->getVersion() ?? 0,
            'agencyVersion' => $agency?->getVersion() ?? 0, 'platformValues' => $raw['platformValues'], 'companyOverrides' => $raw['companyValues'],
            'agencyOverrides' => $agency?->getValues() ?? [], 'editableBounds' => $bounds, 'inactiveOverrides' => $inactive,
            'status' => 'partially_integrated', 'enforcedIn' => ['refundReceiptPrintLimit' => ['refund_receipt_delivery'], 'preparationMinutes' => ['fleet_period_filter', 'pending_request_write', 'confirmation'],
                'minimumRentalDays' => ['price_acceptance', 'confirmation'], 'minimumAdvanceHours' => ['price_acceptance', 'confirmation'],
                'cancellationRulesEnabled' => ['accepted_agreement_snapshot', 'cancellation_fee_review'], 'cancellationFeeType' => ['accepted_agreement_snapshot', 'cancellation_fee_review'], 'cancellationFeeValue' => ['accepted_agreement_snapshot', 'cancellation_fee_review']]];
    }
    /** Internal booking review: caller must lock/revalidate the workspace first. */
    public function lockedPricingSnapshot(WorkspaceAccess $access): array
    {
        if (!$this->em->getConnection()->isTransactionActive()) throw new \LogicException('Pricing snapshots require a transaction.');
        $company = $access->membership->getCompany(); $this->em->refresh($company, LockMode::PESSIMISTIC_WRITE);
        $result = $this->result($this->companyRow($company, true), $this->agencyRow($access, true));
        return array_intersect_key($result, array_flip(['effective', 'sources', 'companyVersion', 'agencyVersion']));
    }

    /** Internal operational rules; callers expose availability, not policy configuration. */
    public function availabilityValues(WorkspaceAccess $access): array
    {
        return $this->result($this->companyRow($access->membership->getCompany()), $this->agencyRow($access))['effective'];
    }

    public function read(Utilisateur $user, Request $request): array
    {
        $access = $this->access($user, $request);
        return $this->result($this->companyRow($access->membership->getCompany()), $this->agencyRow($access));
    }
    private function platformActor(Utilisateur $user): void
    {
        $db = $this->em->getConnection();
        $state = $db->fetchAssociative('SELECT actif, roles FROM utilisateur WHERE id = ?'.($db->isTransactionActive() ? ' FOR UPDATE' : ''), [$user->getId()]);
        $roles = $state ? json_decode($state['roles'], true) : [];
        if (!$state || !(bool) $state['actif'] || !is_array($roles) || !in_array('ROLE_PLATFORM_ADMIN', $roles, true)) throw new AccessDeniedHttpException('Platform administration permission is required.');
    }
    public function platformRead(Utilisateur $user, int $companyId): array
    {
        $this->platformActor($user); $company = $this->em->find(Company::class, $companyId);
        if (!$company) throw new NotFoundHttpException('Company not found.');
        return $this->result($this->companyRow($company));
    }
    private function payload(Request $request, bool $platform): array
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        $allowed = ['expectedVersion', 'values', 'resetKeys', 'reason', $platform ? 'delegation' : 'scope'];
        if (array_diff(array_keys($data), $allowed)) throw new UnprocessableEntityHttpException('Unsupported policy fields.');
        if (!array_key_exists('expectedVersion', $data)) throw new HttpException(428, 'The current policy version is required.');
        if (!is_int($data['expectedVersion']) || $data['expectedVersion'] < 0) throw new UnprocessableEntityHttpException('Invalid policy version.');
        $values = $data['values'] ?? []; $reset = $data['resetKeys'] ?? [];
        if (!is_array($values) || !is_array($reset) || !array_is_list($reset)) throw new UnprocessableEntityHttpException('Invalid policy values or reset list.');
        foreach ($values as $key => &$value) { if (!is_string($key)) throw new UnprocessableEntityHttpException('Policy values must be a field map.'); $value = RentalPolicyDefinition::value($key, $value); }
        unset($value);
        foreach ($reset as $key) if (!is_string($key) || !array_key_exists($key, RentalPolicyDefinition::DEFAULTS) || array_key_exists($key, $values)) throw new UnprocessableEntityHttpException('Invalid or conflicting reset key.');
        $reason = $data['reason'] ?? ($platform ? null : 'Rental policy update');
        if (!is_string($reason) || trim($reason) === '' || mb_strlen($reason) > 1000) throw new UnprocessableEntityHttpException('A reason of 1 to 1000 characters is required.');
        if ($platform && array_key_exists('delegation', $data)) $data['delegation'] = RentalPolicyDefinition::bounds($data['delegation']);
        if (!$platform && !in_array($data['scope'] ?? null, ['company', 'agency'], true)) throw new UnprocessableEntityHttpException('Choose company or agency scope explicitly.');
        ksort($values); $data['values'] = $values; $data['resetKeys'] = array_values(array_unique($reset)); $data['reason'] = trim($reason);
        return $data;
    }
    private function merge(array $old, array $data): array
    {
        foreach ($data['resetKeys'] as $key) unset($old[$key]);
        $values = array_replace($old, $data['values']); ksort($values); return $values;
    }
    private function audit(Utilisateur $user, Company $company, ?int $agency, string $scope, string $reason, array $before, array $after): void
    {
        $this->em->persist(new RentalPolicyChange($user->getId(), $company->getId(), $agency, $scope, $reason, $before, $after));
        $this->em->flush();
    }
    public function platformUpdate(Utilisateur $user, int $companyId, Request $request): array
    {
        $this->platformActor($user); $data = $this->payload($request, true);
        return $this->em->wrapInTransaction(function () use ($user, $companyId, $data): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->platformActor($user);
            $company = $this->em->find(Company::class, $companyId);
            if (!$company) throw new NotFoundHttpException('Company not found.');
            $this->em->refresh($company, LockMode::PESSIMISTIC_WRITE);
            $row = $this->companyRow($company, true); $version = $row?->getVersion() ?? 0;
            if ($version !== $data['expectedVersion']) throw new ConflictHttpException('The company policy changed; reload before editing.');
            $before = $this->raw($row); $working = $row ?? new RentalPolicy($company);
            $working->setPlatformValues($this->merge($working->getPlatformValues(), $data));
            if (array_key_exists('delegation', $data)) $working->setDelegation($data['delegation']);
            if ($before === $this->raw($working)) return $this->result($row);
            if ($row) $working->advanceVersion();
            $this->em->persist($working); $this->em->flush();
            $this->audit($user, $company, null, 'platform', $data['reason'], $before + ['version' => $version], $this->raw($working) + ['version' => $working->getVersion()]);
            return $this->result($working);
        });
    }
    public function update(Utilisateur $user, Request $request): array
    {
        $access = $this->access($user, $request, true); $data = $this->payload($request, false);
        return $this->em->wrapInTransaction(function () use ($access, $user, $data): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($access->bureau, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($access->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $access->membership, 'bureau' => $access->bureau]);
            if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId()); $this->authorize($current, true);
            if ($data['scope'] === 'company' && !$current->membership->isOwner()) throw new AccessDeniedHttpException('Only the company owner may change company-wide overrides.');
            $company = $current->membership->getCompany(); $this->em->refresh($company, LockMode::PESSIMISTIC_WRITE);
            $root = $this->companyRow($company, true); $agency = $this->agencyRow($current, true);
            $bounds = $root?->getDelegation() ?? RentalPolicyDefinition::defaultsDelegation();
            foreach ($data['values'] as $key => $value) if (!RentalPolicyDefinition::permitted($key, $value, $bounds)) throw new AccessDeniedHttpException('The platform has not delegated this field/value.');
            foreach ($data['resetKeys'] as $key) if (!isset($bounds[$key])) throw new AccessDeniedHttpException('The platform has not delegated this field.');
            $row = $data['scope'] === 'company' ? $root : $agency; $version = $row?->getVersion() ?? 0;
            if ($version !== $data['expectedVersion']) throw new ConflictHttpException('The policy changed; reload before editing.');
            $old = $data['scope'] === 'company' ? ($root?->getCompanyValues() ?? []) : ($agency?->getValues() ?? []);
            $new = $this->merge($old, $data);
            if ($new === $old) return $this->result($root, $agency);
            if ($data['scope'] === 'company') { $working = $root ?? new RentalPolicy($company); $working->setCompanyValues($new); $root = $working; }
            else { $working = $agency ?? new AgencyRentalPolicy($current->bureau); $working->setValues($new); $agency = $working; }
            if ($row) $working->advanceVersion();
            $this->em->persist($working); $this->em->flush();
            $this->audit($user, $company, $data['scope'] === 'agency' ? $current->bureau->getId() : null, $data['scope'], $data['reason'], ['values' => $old, 'version' => $version], ['values' => $new, 'version' => $working->getVersion()]);
            return $this->result($root, $agency);
        });
    }
}
