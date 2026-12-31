<?php

namespace App\Controller\Api;

use App\Entity\Client;
use App\Service\WorkspaceCustomerWriter;
use App\Service\WorkspaceCustomerReads;
use App\Service\WorkspaceCustomerDocuments;
use App\Service\PrivateCustomerDocumentStorage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Security\Workspace\WorkspaceAccess;
use App\Security\Workspace\WorkspaceMode;
use App\Security\Workspace\WorkspaceRequestContext;
use App\Entity\ClientDocument;
use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Repository\ClientRepository;
use App\Repository\ClientDocumentRepository;
use App\Repository\PaiementRepository;
use App\Repository\ReservationRepository;
use App\Service\ActivityLogService;
use App\Trait\BureauAwareTrait;
use App\Trait\PaginationTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/client', name: 'app_api_client_')]
#[IsGranted('WORKSPACE_OR_LEGACY_STAFF')]
class ClientController extends AbstractController
{
    use BureauAwareTrait;
    use PaginationTrait;

    public function __construct(
        private ActivityLogService $activityLog,
        private ReservationRepository $reservationRepo,
        private PaiementRepository $paiementRepo,
        private WorkspaceMode $workspaceMode,
        private WorkspaceRequestContext $workspaceContext,
        private WorkspaceCustomerWriter $customerWriter,
        private WorkspaceCustomerDocuments $customerDocuments,
        private WorkspaceCustomerReads $customerReads,
        private PrivateCustomerDocumentStorage $documentStorage,
    ) {}

    private function scopedReadResponse(array $data): JsonResponse
    {
        $response=$this->json($data);$response->headers->set('Cache-Control','private, no-store');$response->headers->set('Vary','Authorization, X-Company-ID, X-Agency-ID');return $response;
    }

    private function readWorkspace(Request $request): ?WorkspaceAccess
    {
        if (!$this->workspaceMode->isEnabled() && !$this->getUser()->isScopedAccessEnabled()) return null;
        $access = $this->workspaceContext->selectedAgency($this->getUser(), $request);
        if (!$access->allows('customer.view')) throw $this->createAccessDeniedException('Customer viewing permission is required.');
        return $access;
    }

    /** Bureau-locked staff/managers may only touch clients belonging to their own
     *  bureau. True admins (getEffectiveBureauId() === null) are unrestricted. */
    private function assertBureauAccess(Client $client): void
    {
        $bureauId = $this->getEffectiveBureauId();
        if ($bureauId === null) return;

        if ($client->getBureau()?->getId() !== $bureauId) {
            throw $this->createNotFoundException('Client introuvable');
        }
    }

    private function snapshotClient(Client $c): array
    {
        return [
            'nom'            => $c->getNom(),
            'cin'            => $c->getCin(),
            'passeport'      => $c->getPasseport(),
            'permisConduite' => $c->getPermisConduite(),
            'nationalite'    => $c->getNationalite(),
            'telephone'      => $c->getTelephone(),
        ];
    }

    /** True when the given expiration date exists and is today or in the past. */
    private function isExpired(?\DateTimeImmutable $expiration): bool
    {
        return $expiration !== null && $expiration <= new \DateTimeImmutable('today');
    }

    private function serializeClient(Client $c, ?float $outstandingDebt = null, bool $includeFinancial = true): array
    {
        return [
            'id'                   => $c->getId(),
            'bureauId'             => $c->getBureau()?->getId(),
            'nom'                  => $c->getNom(),
            'prenom'               => $c->getPrenom(),
            'email'                => $c->getEmail(),
            'cin'                  => $c->getCin(),
            'cinDelivreLe'         => $c->getCinDelivreLe()?->format('Y-m-d'),
            'cinDelivreA'          => $c->getCinDelivreA(),
            'cinExpiration'        => $c->getCinExpiration()?->format('Y-m-d'),
            'cinExpired'           => $this->isExpired($c->getCinExpiration()),
            'passeport'            => $c->getPasseport(),
            'passeportDelivreLe'   => $c->getPasseportDelivreLe()?->format('Y-m-d'),
            'passeportDelivreA'    => $c->getPasseportDelivreA(),
            'passeportExpiration'  => $c->getPasseportExpiration()?->format('Y-m-d'),
            'passeportExpired'     => $this->isExpired($c->getPasseportExpiration()),
            'permisConduite'       => $c->getPermisConduite(),
            'permisDelivreLe'      => $c->getPermisDelivreLe()?->format('Y-m-d'),
            'permisDelivreA'       => $c->getPermisDelivreA(),
            'permisExpiration'     => $c->getPermisExpiration()?->format('Y-m-d'),
            'permisExpired'        => $this->isExpired($c->getPermisExpiration()),
            'nationalite'          => $c->getNationalite(),
            'telephone'            => $c->getTelephone(),
            'telephoneEtranger'    => $c->getTelephoneEtranger(),
            'dateNaissance'        => $c->getDateNaissance()?->format('Y-m-d'),
            'lieuNaissance'        => $c->getLieuNaissance(),
            'adresseMaroc'         => $c->getAdresseMaroc(),
            'adresseEtranger'      => $c->getAdresseEtranger(),
            'creeAu'               => $c->getCreeAu()?->format('Y-m-d H:i:s'),
            ...($includeFinancial ? ['outstandingDebt' => $outstandingDebt ?? 0.0] : []),
        ];
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): JsonResponse
    {
        if ($this->workspaceMode->isEnabled() || $this->getUser()->isScopedAccessEnabled()) return $this->scopedReadResponse($this->customerReads->listing($this->getUser(), $request, $this->serializeClient(...)));
        $access               = $this->readWorkspace($request);
        $bureauId             = $this->getEffectiveBureauId();
        $canReadFinancial     = $access === null || $access->allows('report.financial_view');
        $page                 = $this->getPageParam($request);
        $search               = trim((string) $request->query->get('search', ''));
        $nationalite          = trim((string) $request->query->get('nationalite', ''));
        $hasDebt              = $request->query->getBoolean('hasDebt', false);
        $hasActiveReservation = $request->query->getBoolean('hasActiveReservation', false);
        $expiringDocs         = $request->query->getBoolean('expiringDocs', false);

        $qb = $em->createQueryBuilder()->select('c')->from(Client::class, 'c')->orderBy('c.id', 'DESC');

        if ($access) {
            $qb->andWhere('c.bureau = :customerBureau')->setParameter('customerBureau', $bureauId);
        } elseif ($bureauId) {
            $this->applyBureauVisibility($qb, $em, $bureauId);
        }
        if ($search) {
            $qb->andWhere('c.nom LIKE :s OR c.prenom LIKE :s OR c.cin LIKE :s OR c.telephone LIKE :s')
               ->setParameter('s', "%$search%");
        }
        if ($nationalite) {
            $qb->andWhere('c.nationalite = :nat')->setParameter('nat', $nationalite);
        }
        if ($hasDebt) {
            if (!$canReadFinancial) throw $this->createAccessDeniedException('Financial viewing permission is required.');
            $this->applyHasDebtFilter($qb, $em, $access ? $bureauId : null);
        }
        if ($hasActiveReservation) {
            $activeQb = $em->createQueryBuilder()
                ->select('1')->from(Reservation::class, 'ra')
                ->where('ra.client = c')
                ->andWhere('ra.reservationStatus IN (:activeStatuses)');
            if ($access) {
                $activeQb->innerJoin('ra.voiture', 'activeVehicle')
                    ->andWhere('activeVehicle.bureau = :activeBureau')->andWhere('ra.deletedAt IS NULL');
                $qb->setParameter('activeBureau', $bureauId);
            }
            $sub = $activeQb->getDQL();
            $qb->andWhere($qb->expr()->exists($sub))
               ->setParameter('activeStatuses', ['confirmed', 'in_progress']);
        }
        if ($expiringDocs) {
            $soon = new \DateTimeImmutable('+30 days');
            $qb->andWhere(
                '(c.cinExpiration IS NOT NULL AND c.cinExpiration <= :soon) OR
                 (c.passeportExpiration IS NOT NULL AND c.passeportExpiration <= :soon) OR
                 (c.permisExpiration IS NOT NULL AND c.permisExpiration <= :soon)'
            )->setParameter('soon', $soon);
        }

        [$clients, $total] = $this->paginateQb($qb, $page);

        $debts = $canReadFinancial ? $this->reservationRepo->getOutstandingDebtForClients(
            array_map(fn($c) => $c->getId(), $clients), $access ? $bureauId : null
        ) : [];

        $feeDebts = $access && $canReadFinancial ? $this->reservationRepo->getCancellationFeeDebtsForClients(array_map(fn($c) => $c->getId(), $clients), $bureauId) : [];
        return $this->json([
            'data' => array_map(fn($c) => $this->serializeClient($c, $debts[$c->getId()] ?? null, $canReadFinancial)
                + ($access && $canReadFinancial ? ['cancellationFeeDebt' => $feeDebts[$c->getId()] ?? 0.0] : []), $clients),
            'meta' => $this->paginateMeta($total, $page),
        ]);
    }

    /** Visible to a bureau if it created the client OR the client has a reservation there --
     *  covers both "just added, no reservation yet" and "rented from us but was originally
     *  created by another bureau". Shared by list() and debtors(). */
    private function applyBureauVisibility(\Doctrine\ORM\QueryBuilder $qb, EntityManagerInterface $em, int $bureauId): void
    {
        $subQb = $em->createQueryBuilder()
            ->select('rsc.id')
            ->from(Reservation::class, 'rs')
            ->join('rs.voiture', 'vs')
            ->join('rs.client', 'rsc')
            ->where('vs.bureau = :bureauId');
        $qb->andWhere('c.bureau = :bureauId OR c.id IN (' . $subQb->getDQL() . ')')
           ->setParameter('bureauId', $bureauId);
    }

    /** rd.total never changes when a client is refunded, only montantPaye does, so comparing
     *  those two alone would flag a client as having debt again right after being refunded on
     *  an already-settled reservation -- add the refund back first (mirrors
     *  Reservation::getBalance()). Shared by list() and debtors(). */
    private function applyHasDebtFilter(\Doctrine\ORM\QueryBuilder $qb, EntityManagerInterface $em, ?int $bureauId = null): void
    {
        $refundSub = $em->createQueryBuilder()
            ->select('COALESCE(SUM(ABS(pd.montant)), 0)')
            ->from(Paiement::class, 'pd')
            ->where('pd.reservation = rd')
            ->andWhere('pd.deletedAt IS NULL')
            ->andWhere('pd.montant < 0')
            ->getDQL();

        $debtQb = $em->createQueryBuilder()
            ->select('1')->from(Reservation::class, 'rd')
            ->where('rd.client = c')
            ->andWhere('rd.deletedAt IS NULL')
            ->andWhere('rd.reservationStatus NOT IN (:cancelStatuses)')
            ->andWhere("(rd.total - COALESCE(rd.montantPaye, 0)) > ($refundSub)");
        if ($bureauId !== null) {
            $debtQb->innerJoin('rd.voiture', 'filterDebtVehicle')->andWhere('filterDebtVehicle.bureau = :filterDebtBureau');
            $qb->setParameter('filterDebtBureau', $bureauId);
        }
        $hasDebt = $qb->expr()->exists($debtQb->getDQL());
        if ($bureauId !== null) {
            $feeQuery = $this->reservationRepo->cancellationFeeDebtQuery($bureauId)->select('1')->andWhere('feeClient = c');
            $hasDebt = $qb->expr()->orX($hasDebt, $qb->expr()->exists($feeQuery->getDQL()));
            $qb->setParameter('feeBureau', $bureauId);
        }
        $qb->andWhere($hasDebt)->setParameter('cancelStatuses', ['cancelled', 'annulee', 'annule']);
    }

    /** Server-side-paginated, debt-ranked view for the admin "customer debtors" page.
     *  Unlike list()?hasDebt=true (which paginates clients first, in c.id order, and only
     *  then looks up each page's debt), this ranks ALL matching debtors by amount owed
     *  BEFORE paginating, so "highest debt first" and the grand-total/high-risk counters
     *  stay correct across pages -- without ever loading every client or every reservation
     *  into memory. Only (a) id/total/montantPaye rows for clients who already have a
     *  genuine balance, and (b) full Client rows for the one requested page, are fetched. */
    #[Route('/debtors', name: 'debtors', methods: ['GET'])]
    public function debtors(Request $request, EntityManagerInterface $em): JsonResponse
    {
        if ($this->workspaceMode->isEnabled() || $this->getUser()->isScopedAccessEnabled()) return $this->scopedReadResponse($this->customerReads->debtors($this->getUser(), $request, $this->serializeClient(...)));
        $access = $this->readWorkspace($request);
        if ($access && !$access->allows('report.financial_view')) throw $this->createAccessDeniedException('Financial viewing permission is required.');
        $bureauId = $this->getEffectiveBureauId();
        $page     = $this->getPageParam($request);
        $search   = trim((string) $request->query->get('search', ''));

        $idQb = $em->createQueryBuilder()->select('c.id')->from(Client::class, 'c');
        if ($access) {
            $idQb->andWhere('c.bureau = :customerBureau')->setParameter('customerBureau', $bureauId);
        } elseif ($bureauId) {
            $this->applyBureauVisibility($idQb, $em, $bureauId);
        }
        if ($search) {
            $idQb->andWhere('c.nom LIKE :s OR c.prenom LIKE :s OR c.cin LIKE :s OR c.telephone LIKE :s')
                 ->setParameter('s', "%$search%");
        }
        $this->applyHasDebtFilter($idQb, $em, $access ? $bureauId : null);

        $clientIds = array_column($idQb->getQuery()->getScalarResult(), 'id');
        $debts     = $this->reservationRepo->getOutstandingDebtForClients($clientIds, $access ? $bureauId : null);

        // Rank by debt descending (ties broken by client id descending, i.e. newest first --
        // matches list()'s default order) BEFORE paginating, so the ranking and the
        // grand-total/high-risk counters below are correct across the whole matching set,
        // not just whichever page happens to load.
        $ranked = [];
        foreach ($clientIds as $id) {
            if (($debts[$id] ?? 0) > 0) {
                $ranked[] = ['id' => $id, 'debt' => $debts[$id]];
            }
        }
        usort($ranked, fn($a, $b) => ($b['debt'] <=> $a['debt']) ?: ($b['id'] <=> $a['id']));

        $total         = count($ranked);
        $grandTotal    = array_sum(array_column($ranked, 'debt'));
        $highRiskCount = count(array_filter($ranked, fn($r) => $r['debt'] >= 5000)); // mirrors debt.utils.ts's 'high' tier

        $pageRows = array_slice($ranked, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
        $pageIds  = array_column($pageRows, 'id');

        $byId = [];
        if ($pageIds) {
            foreach ($em->getRepository(Client::class)->findBy(['id' => $pageIds]) as $c) {
                $byId[$c->getId()] = $c;
            }
        }

        $feeDebts = $access ? $this->reservationRepo->getCancellationFeeDebtsForClients($pageIds, $bureauId) : [];
        $data = [];
        foreach ($pageRows as $row) {
            if (isset($byId[$row['id']])) {
                $data[] = $this->serializeClient($byId[$row['id']], $row['debt']) + ($access ? ['cancellationFeeDebt' => $feeDebts[$row['id']] ?? 0.0] : []);
            }
        }

        return $this->json([
            'data' => $data,
            'meta' => array_merge($this->paginateMeta($total, $page), [
                'grandTotal'    => $grandTotal,
                'highRiskCount' => $highRiskCount,
            ]),
        ]);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'], requirements: ['id' => '[1-9][0-9]{0,9}'])]
    public function show(int $id, Request $request, ClientRepository $repo): JsonResponse
    {
        if ($this->workspaceMode->isEnabled() || $this->getUser()->isScopedAccessEnabled()) return $this->scopedReadResponse($this->customerReads->show($this->getUser(), $request, $id, $this->serializeClient(...)));
        $access = $this->readWorkspace($request);
        if ($access) {
            $client = $repo->findOneBy(['id' => $id, 'bureau' => $access->bureau]);
            if (!$client) throw $this->createNotFoundException('Client introuvable');
            $financial = $access->allows('report.financial_view');
            $debts = $financial ? $this->reservationRepo->getOutstandingDebtForClients([$id], $access->bureau->getId()) : [];
            return $this->json(array_merge($this->serializeClient($client, $debts[$id] ?? null, $financial), [
                'editAu' => $client->getEditAu()?->format('Y-m-d H:i:s'),
                ...($financial ? ['cancellationFeeDebt' => $this->reservationRepo->getCancellationFeeDebtsForClients([$id], $access->bureau->getId())[$id] ?? 0.0] : []),
            ]));
        }
        $client = $repo->find($id);
        if (!$client) throw $this->createNotFoundException('Client introuvable');
        $this->assertBureauAccess($client);
        $debt = $this->reservationRepo->getClientOutstandingDebt($client->getId());

        return $this->json(array_merge($this->serializeClient($client, $debt), [
            'editAu'  => $client->getEditAu()?->format('Y-m-d H:i:s'),
            'creePar' => $client->getCreePar()?->getId(),
        ]));
    }

    #[Route('/{id}/financial-summary', name: 'financial_summary', methods: ['GET'])]
    public function financialSummary(Client $client): JsonResponse
    {
        $this->assertBureauAccess($client);
        $summary = $this->reservationRepo->getClientFinancialSummary($client->getId());
        $lastPayment = $this->paiementRepo->getLastPaymentDate($client->getId());

        return $this->json(array_merge($summary, [
            'lastPaymentDate' => $lastPayment?->format('Y-m-d'),
        ]));
    }

    /** Field name ('cin'|'passeport'|'permisConduite') of the first duplicate found among other
     *  clients, or null. Checked explicitly (rather than relying on the DB unique constraint
     *  alone) so we can return a clear, field-specific error instead of a raw SQL failure. */
    private function findDuplicateField(EntityManagerInterface $em, array $data, ?int $excludeId): ?string
    {
        foreach (['cin', 'passeport', 'permisConduite'] as $field) {
            if (!array_key_exists($field, $data)) continue;
            $value = $data[$field];
            if ($value === null || $value === '') continue;

            $qb = $em->createQueryBuilder()
                ->select('c.id')
                ->from(Client::class, 'c')
                ->where("c.$field = :v")
                ->setParameter('v', $value);
            if ($excludeId) $qb->andWhere('c.id != :excludeId')->setParameter('excludeId', $excludeId);

            if ($qb->getQuery()->setMaxResults(1)->getOneOrNullResult()) {
                return $field;
            }
        }
        return null;
    }

    private function duplicateMessage(string $field): string
    {
        return match ($field) {
            'cin'            => 'Un client avec ce numéro de CIN existe déjà.',
            'passeport'      => 'Un client avec ce numéro de passeport existe déjà.',
            'permisConduite' => 'Un client avec ce numéro de permis de conduire existe déjà.',
            default          => 'Ce document est déjà associé à un autre client.',
        };
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): JsonResponse
    {
        if ($this->workspaceMode->isEnabled() || $this->getUser()->isScopedAccessEnabled()) {
            $client = $this->customerWriter->save($this->getUser(), $request);
            return $this->json(['message' => 'Client créé', 'id' => $client->getId()], 201);
        }
        $data = json_decode($request->getContent(), true) ?? [];

        if ($dupField = $this->findDuplicateField($em, $data, null)) {
            return $this->json(['error' => 'duplicate', 'field' => $dupField, 'message' => $this->duplicateMessage($dupField)], 409);
        }

        $client = new Client();
        $this->applyData($client, $data);
        $client->setCreeAu(new \DateTimeImmutable());
        /** @var \App\Entity\Utilisateur|null $user */
        $user = $this->getUser();
        $client->setCreePar($user);
        $client->setBureau($user?->getBureau());

        $em->persist($client);
        $em->flush();

        $this->activityLog->logCreate('Client', $client->getId(), $this->snapshotClient($client));

        return $this->json(['message' => 'Client créé', 'id' => $client->getId()], 201);
    }

    #[Route('/{id}', name: 'update', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['PUT'])]
    public function update(int $id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        if ($this->workspaceMode->isEnabled() || $this->getUser()->isScopedAccessEnabled()) {
            $this->customerWriter->save($this->getUser(), $request, $id);
            return $this->json(['message' => 'Client mis à jour']);
        }
        $client = $em->find(Client::class, $id);
        if (!$client) throw $this->createNotFoundException('Client introuvable');
        $this->assertBureauAccess($client);
        $data = json_decode($request->getContent(), true) ?? [];

        if ($dupField = $this->findDuplicateField($em, $data, $client->getId())) {
            return $this->json(['error' => 'duplicate', 'field' => $dupField, 'message' => $this->duplicateMessage($dupField)], 409);
        }

        $oldSnap = $this->snapshotClient($client);

        $this->applyData($client, $data, partial: true);
        $client->setEditAu(new \DateTimeImmutable());

        $em->flush();

        $this->activityLog->logUpdate('Client', $client->getId(), $oldSnap, $this->snapshotClient($client));

        return $this->json(['message' => 'Client mis à jour']);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Client $client, EntityManagerInterface $em): JsonResponse
    {
        $this->assertBureauAccess($client);
        $count = $this->reservationRepo->count(['client' => $client]);
        if ($count > 0) {
            return $this->json([
                'message' => 'Impossible de supprimer ce client : il a ' . $count . ' réservation(s) liée(s).'
            ], 409);
        }

        $snap = $this->snapshotClient($client);
        $id   = $client->getId();
        $client->setDeletedAt(new \DateTimeImmutable());
        $em->flush();

        $this->activityLog->logDelete('Client', $id, $snap);

        return $this->json(['message' => 'Client supprimé'], 200);
    }

    #[Route('/{id}/documents', name: 'documents_list', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function listDocuments(int $id, Request $request, ClientDocumentRepository $repo, ClientRepository $clients): JsonResponse
    {
        if ($this->workspaceMode->isEnabled() || $this->getUser()->isScopedAccessEnabled()) {
            return $this->json($this->customerDocuments->listing($this->getUser(), $request, $id));
        }
        $client = $clients->find($id);
        if (!$client) throw $this->createNotFoundException('Client introuvable');
        $this->assertBureauAccess($client);
        $docs = $repo->findBy(['client' => $client], ['uploadedAt' => 'DESC']);
        $data = array_map(fn(ClientDocument $d) => [
            'id'           => $d->getId(),
            'documentType' => $d->getDocumentType(),
            'originalName' => $d->getOriginalName(),
            'url'          => '/api/client/'.$client->getId().'/documents/'.$d->getId().'/download',
            'uploadedAt'   => $d->getUploadedAt()?->format('Y-m-d H:i:s'),
        ], $docs);

        return $this->json($data);
    }

    #[Route('/{id}/documents', name: 'documents_upload', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function uploadDocument(int $id, Request $request, EntityManagerInterface $em, ClientDocumentRepository $repo, ClientRepository $clients): JsonResponse
    {
        if ($this->workspaceMode->isEnabled() || $this->getUser()->isScopedAccessEnabled()) {
            return $this->json($this->customerDocuments->upload($this->getUser(), $request, $id), 201);
        }
        $client = $clients->find($id);
        if (!$client) throw $this->createNotFoundException('Client introuvable');
        $this->assertBureauAccess($client);
        $file = $request->files->get('file');
        if (!$file) {
            return $this->json(['error' => 'No file provided'], 400);
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
        if (!in_array($file->getMimeType(), $allowedMimes)) {
            return $this->json(['error' => 'Type de fichier non autorisé. Utilisez JPG, PNG, WEBP ou PDF.'], 415);
        }

        if ($file->getSize() > 10 * 1024 * 1024) {
            return $this->json(['error' => 'Fichier trop grand. Maximum 10 MB.'], 413);
        }

        $type = $request->request->get('documentType', 'autre');
        $allowed = ['cin', 'passeport', 'permis', 'autre'];
        if (!in_array($type, $allowed)) {
            $type = 'autre';
        }

        // CIN/passport/licence are single-current-photo "cards" — a fresh upload replaces the
        // old one(s) of that type. Soft-deleted (not erased), so the file stays on disk and the
        // record stays available for audit, but it drops out of all normal queries/listings.
        if (in_array($type, ['cin', 'passeport', 'permis'], true)) {
            foreach ($repo->findBy(['client' => $client, 'documentType' => $type]) as $old) {
                $old->setDeletedAt(new \DateTimeImmutable());
            }
        }

        $doc = new ClientDocument();
        $doc->setClient($client);
        $doc->setDocumentType($type);
        $doc->setOriginalName(PrivateCustomerDocumentStorage::safeOriginalName($file->getClientOriginalName()));
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$file->getMimeType()];
        $doc->setDocumentName($this->documentStorage->put($file, $extension));
        $doc->setUploadedAt(new \DateTimeImmutable());

        $em->persist($doc);
        $em->flush();

        return $this->json([
            'id'           => $doc->getId(),
            'documentType' => $doc->getDocumentType(),
            'originalName' => $doc->getOriginalName(),
            'url'          => '/api/client/'.$client->getId().'/documents/'.$doc->getId().'/download',
            'uploadedAt'   => $doc->getUploadedAt()?->format('Y-m-d H:i:s'),
        ], 201);
    }

    #[Route('/{id}/documents/{docId}', name: 'documents_delete', requirements: ['id' => '[1-9][0-9]{0,9}', 'docId' => '[1-9][0-9]{0,9}'], methods: ['DELETE'])]
    public function deleteDocument(int $id, int $docId, Request $request, ClientDocumentRepository $repo, EntityManagerInterface $em, ClientRepository $clients): JsonResponse
    {
        if ($this->workspaceMode->isEnabled() || $this->getUser()->isScopedAccessEnabled()) {
            $this->customerDocuments->archive($this->getUser(), $request, $id, $docId);
            return $this->json(null, 204);
        }
        $client = $clients->find($id);
        if (!$client) throw $this->createNotFoundException('Client introuvable');
        $this->assertBureauAccess($client);
        $doc = $repo->find($docId);
        if (!$doc || $doc->getClient()->getId() !== $client->getId()) {
            return $this->json(['error' => 'Document not found'], 404);
        }

        $doc->setDeletedAt(new \DateTimeImmutable());
        $em->flush();

        return $this->json(['message' => 'Document supprimé'], 204);
    }

    #[Route('/{id}/documents/{docId}/download', name: 'documents_download', requirements: ['id' => '[1-9][0-9]{0,9}', 'docId' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function downloadDocument(int $id, int $docId, Request $request, ClientRepository $clients, ClientDocumentRepository $documents): BinaryFileResponse
    {
        if ($this->workspaceMode->isEnabled() || $this->getUser()->isScopedAccessEnabled()) {
            return $this->customerDocuments->download($this->getUser(), $request, $id, $docId);
        }
        $client = $clients->find($id);
        if (!$client) throw $this->createNotFoundException('Client introuvable');
        $this->assertBureauAccess($client);
        $doc = $documents->findOneBy(['id' => $docId, 'client' => $client]);
        if (!$doc) throw $this->createNotFoundException('Document not found.');
        return $this->documentStorage->response($doc);
    }

    private function applyData(Client $client, array $data, bool $partial = false): void
    {
        $has = fn(string $k) => array_key_exists($k, $data);
        $val = fn(string $k, mixed $def = null) => $data[$k] ?? $def;
        // cin/passeport/permisConduite are unique columns — an empty string must become NULL,
        // otherwise two clients who both leave (say) passport blank would collide on ''.
        $uniqueVal = fn(string $k) => ($data[$k] ?? null) === '' ? null : ($data[$k] ?? null);

        if (!$partial || $has('nom'))               $client->setNom($val('nom', ''));
        if (!$partial || $has('prenom'))            $client->setPrenom($val('prenom'));
        if (!$partial || $has('email'))             $client->setEmail($val('email'));
        if (!$partial || $has('cin'))               $client->setCin($uniqueVal('cin'));
        if (!$partial || $has('passeport'))         $client->setPasseport($uniqueVal('passeport'));
        if (!$partial || $has('permisConduite'))    $client->setPermisConduite($uniqueVal('permisConduite'));
        if (!$partial || $has('nationalite'))       $client->setNationalite($val('nationalite'));
        if (!$partial || $has('telephone'))         $client->setTelephone($val('telephone'));
        if (!$partial || $has('telephoneEtranger')) $client->setTelephoneEtranger($val('telephoneEtranger'));
        if (!$partial || $has('adresseMaroc'))      $client->setAdresseMaroc($val('adresseMaroc', ''));
        if (!$partial || $has('adresseEtranger'))   $client->setAdresseEtranger($val('adresseEtranger'));
        if (!$partial || $has('lieuNaissance'))     $client->setLieuNaissance($val('lieuNaissance'));

        if (!$partial || $has('dateNaissance')) {
            $client->setDateNaissance($val('dateNaissance') ? new \DateTimeImmutable($val('dateNaissance')) : null);
        }
        if (!$partial || $has('permisDelivreLe')) {
            $client->setPermisDelivreLe($val('permisDelivreLe') ? new \DateTimeImmutable($val('permisDelivreLe')) : null);
        }
        if (!$partial || $has('permisDelivreA')) {
            $client->setPermisDelivreA($val('permisDelivreA'));
        }
        if (!$partial || $has('passeportDelivreLe')) {
            $client->setPasseportDelivreLe($val('passeportDelivreLe') ? new \DateTimeImmutable($val('passeportDelivreLe')) : null);
        }
        if (!$partial || $has('passeportDelivreA')) {
            $client->setPasseportDelivreA($val('passeportDelivreA'));
        }
        if (!$partial || $has('cinDelivreLe')) {
            $client->setCinDelivreLe($val('cinDelivreLe') ? new \DateTimeImmutable($val('cinDelivreLe')) : null);
        }
        if (!$partial || $has('cinDelivreA')) {
            $client->setCinDelivreA($val('cinDelivreA'));
        }
        if (!$partial || $has('cinExpiration')) {
            $client->setCinExpiration($val('cinExpiration') ? new \DateTimeImmutable($val('cinExpiration')) : null);
        }
        if (!$partial || $has('passeportExpiration')) {
            $client->setPasseportExpiration($val('passeportExpiration') ? new \DateTimeImmutable($val('passeportExpiration')) : null);
        }
        if (!$partial || $has('permisExpiration')) {
            $client->setPermisExpiration($val('permisExpiration') ? new \DateTimeImmutable($val('permisExpiration')) : null);
        }
    }
}
