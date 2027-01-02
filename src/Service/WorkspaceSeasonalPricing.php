<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\TarifSaisonnier;
use App\Entity\SeasonalPriceCommand;
use App\Entity\Utilisateur;
use App\Entity\Voiture;
use App\Security\Workspace\WorkspaceAccess;
use App\Security\Workspace\WorkspaceAccessResolver;
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class WorkspaceSeasonalPricing
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private ActivityLogService $activity) {}

    private function access(Utilisateur $user, Request $request, bool $write = false): WorkspaceAccess
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access, $write); return $access;
    }
    private function authorize(WorkspaceAccess $access, bool $write): void
    {
        foreach (array_merge(['pricing.view', 'vehicle.view'], $write ? ['pricing.manage'] : []) as $permission) {
            if (!$access->allows($permission)) throw new AccessDeniedHttpException('Seasonal pricing permission is required.');
        }
    }

    private function query(WorkspaceAccess $access): QueryBuilder
    {
        return $this->em->getRepository(TarifSaisonnier::class)->createQueryBuilder('t')->leftJoin('t.voiture', 'v')->addSelect('v')
            ->where('t.bureau = :agency')->andWhere('t.deletedAt IS NULL')->andWhere('(t.voiture IS NULL OR (v.bureau = :agency AND v.deletedAt IS NULL))')->setParameter('agency', $access->bureau);
    }
    private function metadata(TarifSaisonnier $rule): array
    {
        return ['id' => $rule->getId(), 'libelle' => $rule->getLibelle(), 'dateDebut' => $rule->getDateDebut()->format('Y-m-d'),
            'dateFin' => $rule->getDateFin()->format('Y-m-d'), 'typeAjustement' => $rule->getTypeAjustement(), 'valeur' => $rule->getValeur(),
            'voitureId' => $rule->getVoiture()?->getId(), 'actif' => $rule->isActif(), 'version' => $rule->getWorkspaceVersion()];
    }
    public function listing(Utilisateur $user, Request $request): array
    {
        $access = $this->access($user, $request); $qb = $this->query($access);
        $search = trim($request->query->getString('search'));
        if ($search !== '') $qb->andWhere('t.libelle LIKE :search')->setParameter('search', '%'.$search.'%');
        if ($request->query->has('voitureId')) {
            $id = $request->query->getInt('voitureId');
            if ($id <= 0) throw new BadRequestHttpException('Invalid vehicle filter.');
            $qb->andWhere('v.id = :vehicle')->setParameter('vehicle', $id);
        }
        $page = max(1, $request->query->getInt('page', 1)); $limit = min(200, max(1, $request->query->getInt('limit', 20)));
        $total = (int) (clone $qb)->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();
        $rules = $qb->orderBy('t.dateDebut', 'DESC')->addOrderBy('t.id', 'DESC')->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();
        return ['data' => array_map($this->metadata(...), $rules), 'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit, 'totalPages' => max(1, (int) ceil($total / $limit))]];
    }
    public function show(Utilisateur $user, Request $request, int $id): array
    {
        $rule = $this->query($this->access($user, $request))->andWhere('t.id = :id')->setParameter('id', $id)->getQuery()->getOneOrNullResult();
        if (!$rule) throw new NotFoundHttpException('Tarif introuvable');
        return $this->metadata($rule);
    }

    public function save(Utilisateur $user, Request $request, ?int $id = null, bool $archive = false): array
    {
        $access = $this->access($user, $request, true); $data = $this->validate($request, $id === null, $archive);
        return $this->em->wrapInTransaction(function () use ($user, $access, $data, $id, $archive): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($access->bureau, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($access->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $access->membership, 'bureau' => $access->bureau]);
            if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId()); $this->authorize($current, true);
            $key=$data['requestKey']??null;$operation=$archive?'archive':($id===null?'create':'update');$input=$data;unset($input['requestKey']);
            foreach(['dateDebut','dateFin'] as $field)if(isset($input[$field]))$input[$field]=$input[$field]->format('Y-m-d');
            if($key!==null){
                $existing=$this->em->getRepository(SeasonalPriceCommand::class)->findOneBy(['companyId'=>$current->membership->getCompany()->getId(),'bureauId'=>$current->bureau->getId(),'requestKey'=>$key]);
                if($existing){
                    if(!$existing->matches($operation,$id,$key,$input))throw new ConflictHttpException('This request key identifies another seasonal pricing command.');
                    // Retained acknowledgements may target archived rules. Check original ownership
                    // without the active-only ORM filter; do not reopen ordinary reads or writes.
                    if(!$this->em->getConnection()->fetchOne('SELECT t.id FROM tarif_saisonnier t INNER JOIN bureau b ON b.id=t.bureau_id WHERE t.id=? AND t.bureau_id=? AND b.company_id=?',[$existing->getRuleId(),$current->bureau->getId(),$current->membership->getCompany()->getId()]))throw new ConflictHttpException('Seasonal command attribution requires reconciliation.');
                    return $existing->result($current->membership->getCompany()->getId(),$current->bureau->getId());
                }
            }
            $rule = $id === null ? new TarifSaisonnier() : $this->query($current)->andWhere('t.id = :id')->setParameter('id', $id)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if (!$rule) throw new NotFoundHttpException('Tarif introuvable');
            if ($id !== null) {
                $this->em->refresh($rule, LockMode::PESSIMISTIC_WRITE);
                if ($rule->getWorkspaceVersion() !== $data['expectedVersion']) throw new ConflictHttpException('The pricing rule changed; reload before editing.');
            }
            $before = $id === null ? [] : $this->metadata($rule);
            if ($archive) $rule->setDeletedAt(new \DateTimeImmutable());
            else {
                if ($id === null) $rule->setBureau($current->bureau)->setCreeAu(new \DateTimeImmutable());
                foreach (['libelle', 'dateDebut', 'dateFin', 'typeAjustement', 'valeur', 'actif'] as $field) if (array_key_exists($field, $data)) $rule->{'set'.ucfirst($field)}($data[$field]);
                if (array_key_exists('voitureId', $data)) {
                    $vehicle = $data['voitureId'] === null ? null : $this->em->getRepository(Voiture::class)->findOneBy(['id' => $data['voitureId'], 'bureau' => $current->bureau]);
                    if ($data['voitureId'] !== null && !$vehicle) throw new NotFoundHttpException('Voiture introuvable');
                    if ($vehicle) {
                        $this->em->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
                        if ($vehicle->getDeletedAt() !== null || $vehicle->getBureau()?->getId() !== $current->bureau->getId()) throw new NotFoundHttpException('Voiture introuvable');
                    }
                    $rule->setVoiture($vehicle);
                }
                if ($rule->getDateFin() < $rule->getDateDebut()) throw new UnprocessableEntityHttpException('Invalid seasonal date range.');
                if ($rule->isActif()) {
                    $conflict = $this->em->getRepository(TarifSaisonnier::class)->createQueryBuilder('overlap')->select('COUNT(overlap.id)')
                        ->where('overlap.bureau = :agency')->andWhere('overlap.deletedAt IS NULL AND overlap.actif = true')->andWhere('overlap.id <> :id')
                        ->andWhere('overlap.dateDebut <= :end AND overlap.dateFin >= :start')->setParameter('agency', $current->bureau)->setParameter('id', $id ?? 0)
                        ->setParameter('start', $rule->getDateDebut())->setParameter('end', $rule->getDateFin());
                    if ($rule->getVoiture()) $conflict->andWhere('overlap.voiture = :vehicle')->setParameter('vehicle', $rule->getVoiture());
                    else $conflict->andWhere('overlap.voiture IS NULL');
                    if ((int) $conflict->getQuery()->getSingleScalarResult() > 0) throw new ConflictHttpException('An active rule overlaps at the same pricing scope.');
                }
            }
            if (!$archive && $id !== null && $before === $this->metadata($rule)) return $this->acknowledge($rule,$current,$user,$operation,$key,$input,$this->metadata($rule));
            if ($id !== null) $rule->setWorkspaceVersion($rule->getWorkspaceVersion() + 1);
            $this->em->persist($rule); $this->em->flush();
            $after = $this->metadata($rule);
            if ($archive) $this->activity->logArchive('TarifSaisonnier', $rule->getId(), $before, $current->bureau);
            elseif ($id === null) $this->activity->logCreate('TarifSaisonnier', $rule->getId(), $after, $current->bureau);
            else $this->activity->logUpdate('TarifSaisonnier', $rule->getId(), $before, $after, $current->bureau);
            return $this->acknowledge($rule,$current,$user,$operation,$key,$input,$after);
        });
    }

    private function acknowledge(TarifSaisonnier $rule,WorkspaceAccess $a,Utilisateur $user,string $operation,?string $key,array $input,array $result): array
    {
        if($key!==null){$this->em->persist(new SeasonalPriceCommand($rule,$a->membership->getCompany()->getId(),$a->bureau->getId(),$user->getId(),$operation,$key,$input,$result));$this->em->flush();}return $result;
    }

    public function preview(Utilisateur $user, Request $request, int $vehicleId): array
    {
        $access = $this->access($user, $request); $date = $this->date($request->query->getString('date'));
        $vehicle = $this->em->getRepository(Voiture::class)->findOneBy(['id' => $vehicleId, 'bureau' => $access->bureau]);
        if (!$vehicle) throw new NotFoundHttpException('Voiture introuvable');
        $rules = $this->query($access)->andWhere('t.actif = true')->andWhere('t.dateDebut <= :date AND t.dateFin >= :date')
            ->andWhere('(t.voiture IS NULL OR t.voiture = :vehicle)')->setParameter('date', $date)->setParameter('vehicle', $vehicle)
            ->orderBy('t.voiture', 'DESC')->addOrderBy('t.id', 'DESC')->setMaxResults(2)->getQuery()->getResult();
        if (count($rules) > 1 && $rules[0]->getVoiture()?->getId() === $rules[1]->getVoiture()?->getId()) throw new ConflictHttpException('Ambiguous active seasonal rules require review.');
        $base = WorkspacePricingMoney::cents($vehicle->getPrixJour() ?? '0.00', false); $rule = $rules[0] ?? null;
        $effective = $rule ? WorkspacePricingMoney::adjusted($base, WorkspacePricingMoney::cents($rule->getValeur()), $rule->getTypeAjustement()) : $base;
        return ['vehicleId' => $vehicleId, 'date' => $date->format('Y-m-d'), 'baseDailyPrice' => WorkspacePricingMoney::format($base),
            'effectiveDailyPrice' => WorkspacePricingMoney::format($effective), 'rule' => $rule ? $this->metadata($rule) : null, 'status' => 'preview_only'];
    }

    private function date(string $value): \DateTimeImmutable
    {
        if (!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value)) throw new UnprocessableEntityHttpException('Use a valid YYYY-MM-DD date.');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) throw new UnprocessableEntityHttpException('Use a valid YYYY-MM-DD date.');
        return $date;
    }
    private function validate(Request $request, bool $creating, bool $archive): array
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        $fields = $archive ? ['expectedVersion','requestKey'] : ['libelle', 'dateDebut', 'dateFin', 'typeAjustement', 'valeur', 'voitureId', 'actif', 'expectedVersion','requestKey'];
        if (array_diff(array_keys($data), $fields)) throw new UnprocessableEntityHttpException('Unsupported pricing fields.');
        if(array_key_exists('requestKey',$data)&&(!is_string($data['requestKey'])||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$data['requestKey'])))throw new UnprocessableEntityHttpException('Use a valid optional seasonal command request key.');
        if (!$creating && !array_key_exists('expectedVersion', $data)) throw new HttpException(428, 'The current pricing version is required.');
        if (array_key_exists('expectedVersion', $data) && ($creating || !is_int($data['expectedVersion']) || $data['expectedVersion'] <= 0)) throw new UnprocessableEntityHttpException('Invalid pricing version.');
        foreach (['libelle', 'dateDebut', 'dateFin', 'typeAjustement', 'valeur'] as $field) if ($creating && !array_key_exists($field, $data)) throw new UnprocessableEntityHttpException('Required pricing fields are missing.');
        if (array_key_exists('libelle', $data)) {
            if (!is_string($data['libelle']) || trim($data['libelle']) === '' || mb_strlen($data['libelle']) > 100) throw new UnprocessableEntityHttpException('A pricing label of 1 to 100 characters is required.');
            $data['libelle'] = trim($data['libelle']);
        }
        foreach (['dateDebut', 'dateFin'] as $field) if (array_key_exists($field, $data)) {
            if (!is_string($data[$field])) throw new UnprocessableEntityHttpException('Invalid pricing dates.');
            $data[$field] = $this->date($data[$field]);
        }
        if (array_key_exists('typeAjustement', $data) && !in_array($data['typeAjustement'], ['percentage', 'fixed'], true)) throw new UnprocessableEntityHttpException('Invalid adjustment type.');
        if (array_key_exists('valeur', $data)) $data['valeur'] = WorkspacePricingMoney::format(WorkspacePricingMoney::cents($data['valeur']));
        if (array_key_exists('actif', $data) && !is_bool($data['actif'])) throw new UnprocessableEntityHttpException('actif must be boolean.');
        if (array_key_exists('voitureId', $data) && $data['voitureId'] !== null && (!is_int($data['voitureId']) || $data['voitureId'] <= 0)) throw new UnprocessableEntityHttpException('Invalid vehicle ID.');
        return $data;
    }
}
