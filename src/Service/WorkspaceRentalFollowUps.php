<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\RentalFollowUp;
use App\Entity\RentalPriceAcceptance;
use App\Entity\Reservation;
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

final class WorkspaceRentalFollowUps
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context, private WorkspaceAccessResolver $resolver, private ActivityLogService $activity) {}

    private function authorize(WorkspaceAccess $access, bool $write, bool $approve = false): void
    {
        foreach (['rental.view', 'customer.view', 'vehicle.view', 'rental.follow_up_view', ...($write ? ['rental.follow_up_record'] : []), ...($approve ? ['rental.customer_validate', 'pricing.view', 'policy.view'] : [])] as $permission) {
            if (!$access->allows($permission)) throw new AccessDeniedHttpException('Rental follow-up permission is required.');
        }
    }
    private function source(WorkspaceAccess $access, int $id, bool $lock): Reservation
    {
        $q = $this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r', 'v', 'c')
            ->innerJoin('r.voiture', 'v')->innerJoin('r.client', 'c')->where('r.id = :id AND r.deletedAt IS NULL')
            ->andWhere('v.bureau = :agency AND v.deletedAt IS NULL AND c.bureau = :agency AND c.deletedAt IS NULL')
            ->andWhere('(r.bureau IS NULL OR r.bureau = :agency)')->setParameter('id', $id)->setParameter('agency', $access->bureau)->getQuery();
        if ($lock) $q->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $r = $q->getOneOrNullResult();
        if (!$r) throw new NotFoundHttpException('Réservation introuvable');
        if ($lock) $this->em->refresh($r, LockMode::PESSIMISTIC_WRITE);
        return $r;
    }
    public function listing(Utilisateur $user, Request $request, int $id): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access, false); $r = $this->source($access, $id, false);
        $q = $this->em->getRepository(RentalFollowUp::class)->createQueryBuilder('f')->leftJoin('f.acceptedPrice', 'p')->addSelect('p')
            ->where('f.reservation = :r AND f.companyId = :company AND f.bureauId = :agency')->setParameter('r', $r)
            ->setParameter('company', $access->membership->getCompany()->getId())->setParameter('agency', $access->bureau->getId());
        $total = (int) (clone $q)->select('COUNT(f.id)')->getQuery()->getSingleScalarResult();
        $page = max(1, $request->query->getInt('page', 1)); $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $rows = $q->orderBy('f.id', 'DESC')->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();
        return ['latestDecision' => $this->latestDecision($access, $r)?->data(), 'data' => array_map(fn(RentalFollowUp $f) => $f->data(), $rows), 'requestVersion' => $r->getWorkspaceDraftVersion(),
            'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit]];
    }
    /** Advisory on GET; final confirmation repeats this lookup using current row locks. */
    public function latestDecision(WorkspaceAccess $access, Reservation $r, bool $lock = false): ?RentalFollowUp
    {
        $q = $this->em->getRepository(RentalFollowUp::class)->createQueryBuilder('f')
            ->where('f.reservation = :r AND f.companyId = :company AND f.bureauId = :agency')
            ->andWhere('f.outcome IN (:decisions)')->setParameter('r', $r)->setParameter('company', $access->membership->getCompany()->getId())
            ->setParameter('agency', $access->bureau->getId())->setParameter('decisions', ['customer_approved', 'customer_declined'])
            ->orderBy('f.id', 'DESC')->setMaxResults(1)->getQuery();
        if ($lock) {
            if (!$this->em->getConnection()->isTransactionActive()) throw new \LogicException('Decision locking requires a transaction.');
            $q->setLockMode(LockMode::PESSIMISTIC_WRITE);
        }
        $decision = $q->getOneOrNullResult();
        if ($lock && $decision) $this->em->refresh($decision, LockMode::PESSIMISTIC_WRITE);
        return $decision;
    }

    private function instant(mixed $value): \DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:0[0-9]|1[0-4]):[0-5][0-9])\z/', $value)) throw new UnprocessableEntityHttpException('Use an explicit-offset ISO date/time.');
        $text = str_ends_with($value, 'Z') ? substr($value, 0, -1).'+00:00' : $value;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $text);
        if (!$date || $date->format('Y-m-d\TH:i:sP') !== $text) throw new UnprocessableEntityHttpException('Invalid follow-up date/time.');
        $date = $date->setTimezone(new \DateTimeZone('UTC'));
        if ((int) $date->format('Y') < 1000 || (int) $date->format('Y') > 9999) throw new UnprocessableEntityHttpException('Follow-up date/time exceeds storage limits.');
        return $date;
    }
    private function payload(Request $request): array
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($data), ['expectedVersion', 'outcome', 'notes', 'occurredAt', 'nextFollowUpAt', 'acceptedPriceId'])) throw new UnprocessableEntityHttpException('Unsupported follow-up fields.');
        if (!array_key_exists('expectedVersion', $data)) throw new HttpException(428, 'The current request version is required.');
        if (!is_int($data['expectedVersion']) || $data['expectedVersion'] < 1) throw new UnprocessableEntityHttpException('Invalid request version.');
        if (!in_array($data['outcome'] ?? null, ['no_answer', 'callback_requested', 'information', 'customer_approved', 'customer_declined'], true)) throw new UnprocessableEntityHttpException('Invalid call outcome.');
        $notes = $data['notes'] ?? null;
        if ($notes !== null && (!is_string($notes) || mb_strlen($notes) > 2000)) throw new UnprocessableEntityHttpException('Notes must contain at most 2000 characters.');
        $data['notes'] = $notes === null || trim($notes) === '' ? null : trim($notes);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $data['occurredAt'] = array_key_exists('occurredAt', $data) ? $this->instant($data['occurredAt']) : $now;
        $data['nextFollowUpAt'] = isset($data['nextFollowUpAt']) ? $this->instant($data['nextFollowUpAt']) : null;
        if ($data['occurredAt'] > $now || ($data['nextFollowUpAt'] !== null && $data['nextFollowUpAt'] <= $data['occurredAt']) || ($data['outcome'] === 'callback_requested' && $data['nextFollowUpAt'] === null)) throw new UnprocessableEntityHttpException('Check call and next follow-up times.');
        if (array_key_exists('acceptedPriceId', $data) && (!is_int($data['acceptedPriceId']) || $data['acceptedPriceId'] < 1 || !in_array($data['outcome'], ['customer_approved', 'customer_declined'], true))) throw new UnprocessableEntityHttpException('Invalid accepted price reference.');
        if ($data['outcome'] === 'customer_approved' && !isset($data['acceptedPriceId'])) throw new UnprocessableEntityHttpException('Customer approval must identify the accepted price.');
        return $data;
    }
    public function record(Utilisateur $user, Request $request, int $id): array
    {
        $access = $this->context->selectedAgency($user, $request); $this->authorize($access, true); $data = $this->payload($request);
        $approve = $data['outcome'] === 'customer_approved'; $this->authorize($access, true, $approve);
        return $this->em->wrapInTransaction(function () use ($access, $user, $id, $data, $approve): array {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($access->bureau, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($access->membership, LockMode::PESSIMISTIC_WRITE);
            $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy(['membership' => $access->membership, 'bureau' => $access->bureau]);
            if ($assignment) $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId()); $this->authorize($current, true, $approve);
            $r = $this->source($current, $id, true);
            if ($r->getWorkspaceDraftVersion() === null || $r->getReservationStatus() !== 'pending' || $r->getTotal() !== '0.00'
                || WorkspacePricingMoney::cents($r->getMontantPaye() ?? '0.00', false) !== 0
                || $this->em->getConnection()->fetchOne('SELECT id FROM paiement WHERE reservation_id = ? LIMIT 1 FOR UPDATE', [$id])) throw new ConflictHttpException('Use the dedicated operational follow-up workflow for this record.');
            if ($r->getWorkspaceDraftVersion() !== $data['expectedVersion']) throw new ConflictHttpException('The request changed; reload before recording the call.');
            $price = null;
            if (in_array($data['outcome'], ['customer_approved', 'customer_declined'], true)) {
                $price = $this->em->getRepository(RentalPriceAcceptance::class)->createQueryBuilder('p')->where('p.reservation = :r')->setParameter('r', $r)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
                if ($price) $this->em->refresh($price, LockMode::PESSIMISTIC_WRITE);
                if (($price && !$price->matchesScope($current->membership->getCompany()->getId(), $current->bureau->getId()))
                    || (isset($data['acceptedPriceId']) && $data['acceptedPriceId'] !== $price?->getId()) || ($approve && !$price)) throw new ConflictHttpException('Review the current accepted price before recording this decision.');
            }
            $version = $r->getWorkspaceDraftVersion() + 1;
            $entry = new RentalFollowUp($r, $price, $user->getId(), $current->membership->getCompany()->getId(), $current->bureau->getId(), $version, $data['outcome'], $data['notes'], $data['occurredAt'], $data['nextFollowUpAt']);
            $this->em->persist($entry); $r->setWorkspaceDraftVersion($version)->setEditAu(new \DateTimeImmutable()); $this->em->flush();
            $this->activity->logCreate('RentalFollowUp', $entry->getId(), ['outcome' => $data['outcome'], 'actorUserId' => $user->getId(), 'requestVersion' => $version, 'acceptedPriceId' => $price?->getId()], $current->bureau);
            return $entry->data();
        });
    }
}
