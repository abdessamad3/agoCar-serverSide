<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Entity\Reservation;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceRentalConfirmationTest extends ApiTestCase
{
    use WorkspaceFixtures;

    private function scope(bool $approve = true, ?string $blocker = null): array
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1'); $sibling = $this->agency($company, 'A2');
        $other = $this->company('B'); $foreign = $this->agency($other, 'B1');
        $user = $this->makeUser('confirm@test.local', ['ROLE_USER'], $foreign); $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, ['employee']);
        $client = $this->makeClientEntity('Local'); $client->setBureau($agency); $foreignClient = $this->makeClientEntity('Foreign'); $foreignClient->setBureau($foreign);
        $car = $this->makeVoiture($agency, 'CONFIRM-LOCAL'); $otherCar = $this->makeVoiture($agency, 'CONFIRM-OTHER'); $foreignCar = $this->makeVoiture($foreign, 'CONFIRM-FOREIGN');
        $r = $this->pending($car, $client, $agency); $second = $this->pending($car, $client, $agency); $fr = $this->makeReservation($foreignCar, $foreignClient, 'pending');
        $blocking = null;
        if ($blocker) {
            $blocking = $this->makeReservation($car, $client, 'confirmed');
            $times = match ($blocker) {
                'before' => ['2030-01-09 10:00', '2030-01-10 10:00'],
                'after' => ['2030-01-12 10:00', '2030-01-13 10:00'],
                'boundary' => ['2030-01-09 10:00', '2030-01-10 09:00'],
                default => ['2030-01-11 10:00', '2030-01-13 10:00'],
            };
            $blocking->setDateDebut(new \DateTimeImmutable($times[0]))->setDateFin(new \DateTimeImmutable($times[1])); $this->em->flush();
        }
        $this->authenticate($this->token($user)); $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId()); $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        $evidence = $this->workflow($r->getId(), $approve);
        return compact('company', 'agency', 'sibling', 'other', 'foreign', 'user', 'member', 'assignment', 'client', 'car', 'otherCar', 'r', 'second', 'fr', 'blocking', 'evidence');
    }
    private function pending($car, $client, $agency): Reservation
    {
        $r = $this->makeReservation($car, $client, 'pending'); $r->setBureau($agency)->setWorkspaceDraftVersion(1)->setTotal('0.00')->setMontantPaye('0.00')->setPrixParJour('300.00')
            ->setDateDebut(new \DateTimeImmutable('2030-01-10 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-12 10:00')); $this->em->flush(); return $r;
    }
    private function post(string $url, array $data): void
    {
        $this->httpClient->request('POST', $url, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode((object) $data));
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function workflow(int $id, bool $approve = true): array
    {
        $base = '/api/reservation/'.$id;
        $this->post($base.'/pricing-preview', ['expectedVersion' => 1]); $this->assertResponseIsSuccessful(); $review = $this->body();
        $this->post($base.'/accept-price', ['expectedVersion' => 1, 'reviewedQuote' => $review, 'reason' => 'Staff accepted terms']); $this->assertResponseIsSuccessful(); $price = $this->body()['id'];
        $this->post($base.'/follow-ups', ['expectedVersion' => 2, 'outcome' => $approve ? 'customer_approved' : 'no_answer', ...($approve ? ['acceptedPriceId' => $price] : [])]); $this->assertResponseStatusCodeSame(201);
        return ['expectedVersion' => $this->body()['requestVersion'], 'acceptedPriceId' => $price, 'customerDecisionId' => $this->body()['id'], 'reason' => 'Confirm reviewed customer agreement'];
    }
    private function confirm(array $s, array $override = []): void { $this->post('/api/reservation/'.$s['r']->getId().'/confirm', array_replace($s['evidence'], $override)); }
    public function testFreshIntakeThroughActualCallAndConfirmationLeavesMoneyAndHandoverUntouched(): void
    {
        $company = $this->company('Fresh workflow'); $agency = $this->agency($company, 'Fresh agency');
        $user = $this->makeUser('fresh-confirm@test.local', ['ROLE_USER'], $agency);
        $member = $this->member($company, $user); $this->assign($member, $agency, ['manager']);
        $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        $this->post('/api/client', ['nom' => 'Fresh customer']); $this->assertResponseStatusCodeSame(201); $clientId = $this->body()['id'];
        $this->post('/api/workspaces/vehicles', ['marque' => 'Dacia', 'modele' => 'Sandero', 'annee' => 2024, 'kilometrageActuel' => 12000, 'typeCarburant' => 'essence', 'prixJour' => '250.00']);
        $this->assertResponseStatusCodeSame(201); $vehicleId = $this->body()['id'];
        $this->post('/api/reservation', ['clientId' => $clientId, 'voitureId' => $vehicleId, 'dateDebut' => '2030-01-10T10:00', 'dateFin' => '2030-01-12T10:00']);
        $this->assertResponseStatusCodeSame(201); $id = $this->body()['id']; $evidence = $this->workflow($id);
        $this->httpClient->request('GET', '/api/reservation/'.$id.'/follow-ups'); $this->assertResponseIsSuccessful();
        $this->assertSame($evidence['customerDecisionId'], $this->body()['latestDecision']['id']);
        $this->assertSame($evidence['acceptedPriceId'], $this->body()['latestDecision']['acceptedPriceId']);
        $this->assertSame(3, $this->body()['requestVersion']);
        $this->assertSame('pending', $this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id = ?', [$id]));
        $this->post('/api/reservation/'.$id.'/confirm', $evidence); $this->assertResponseIsSuccessful(); $proof = $this->body();
        $this->assertSame('500.00', $proof['agreedTotal']); $this->assertSame(4, $proof['requestVersion']);
        $this->post('/api/reservation/'.$id.'/confirm', $evidence); $this->assertResponseIsSuccessful(); $this->assertSame($proof, $this->body());
        $this->assertSame(['reservation_status' => 'confirmed', 'total' => '500.00', 'montant_paye' => '0.00'], $this->db()->fetchAssociative('SELECT reservation_status,total,montant_paye FROM reservation WHERE id = ?', [$id]));
        $this->assertSame('brouillon', $this->db()->fetchOne('SELECT voiture_status FROM voiture WHERE id = ?', [$vehicleId]));
        foreach (['paiement', 'financial_account_entry'] as $table) $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_follow_up'));
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_confirmation'));
    }
    public function testConfirmedAgreementUsesSavedPriceWithoutPaymentOrVehicleStatusMutation(): void
    {
        $s = $this->scope(); $beforePrice = $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?', [$s['evidence']['acceptedPriceId']]);
        $beforeCar = $this->db()->fetchAssociative('SELECT voiture_status, reservation_status FROM voiture WHERE id = ?', [$s['car']->getId()]);
        $this->confirm($s); $this->assertResponseIsSuccessful(); $proof = $this->body();
        $this->assertSame('confirmed', $proof['status']); $this->assertSame('600.00', $proof['agreedTotal']); $this->assertSame(4, $proof['requestVersion']);
        $this->assertSame(['reservation_status' => 'confirmed', 'total' => '600.00', 'montant_paye' => '0.00', 'workspace_draft_version' => 4], $this->db()->fetchAssociative('SELECT reservation_status, total, montant_paye, workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $this->assertSame($beforeCar, $this->db()->fetchAssociative('SELECT voiture_status, reservation_status FROM voiture WHERE id = ?', [$s['car']->getId()]));
        $this->assertSame($beforePrice, $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?', [$s['evidence']['acceptedPriceId']]));
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame('confirmed', $this->body()['pricingStatus']); $this->assertFalse($this->body()['amountsVisible']);
        $this->assertSame($proof, $this->body()['confirmation']);
        $this->db()->update('agency_membership', ['allowed_permissions' => json_encode(['report.financial_view'])], ['id' => $s['assignment']->getId()]);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame('600.00', $this->body()['total']);
        $this->assertSame(3, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }
    public function testIdenticalRetriesDoNotDuplicateOrInvalidateExistingAgreementAfterPolicyChanges(): void
    {
        $s = $this->scope(); $this->confirm($s); $this->assertResponseIsSuccessful(); $first = $this->body();
        $this->policy($s, ['minimumRentalDays' => 30, 'timezone' => 'Europe/Paris']);
        $this->confirm($s); $this->assertResponseIsSuccessful(); $this->assertSame($first, $this->body()); $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_confirmation'));
        $this->assertSame(3, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        $this->confirm($s, ['reason' => 'Another decision']); $this->assertResponseStatusCodeSame(409);
    }
    public function testLatestDeclineCannotBeOverriddenByAnOlderApprovalEvenWhenBackdated(): void
    {
        $s = $this->scope(); $this->post('/api/reservation/'.$s['r']->getId().'/follow-ups', ['expectedVersion' => 3, 'outcome' => 'customer_declined', 'occurredAt' => '2026-01-01T10:00:00Z']); $this->assertResponseStatusCodeSame(201);
        $this->confirm($s, ['expectedVersion' => 4]); $this->assertResponseStatusCodeSame(409); $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_confirmation'));
    }
    public function testInformationAfterApprovalDoesNotReplaceTheLatestExplicitDecision(): void
    {
        $s = $this->scope(); $this->post('/api/reservation/'.$s['r']->getId().'/follow-ups', ['expectedVersion' => 3, 'outcome' => 'information', 'notes' => 'Delivery question']); $this->assertResponseStatusCodeSame(201);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/follow-ups?limit=1'); $this->assertResponseIsSuccessful(); $this->assertSame($s['evidence']['customerDecisionId'], $this->body()['latestDecision']['id']);
        $this->confirm($s, ['expectedVersion' => 4]); $this->assertResponseIsSuccessful();
    }
    public function testNoAnswerDoesNotCountAsCustomerApproval(): void { $s = $this->scope(false); $this->confirm($s); $this->assertResponseStatusCodeSame(409); }
    public function testNewVehicleSeasonAndHourlyPricesDoNotRepriceAcceptedTerms(): void
    {
        $s = $this->scope(); $this->policy($s, ['bookingExtraHoursEnabled' => true, 'bookingHourlyPrice' => '100.00']);
        $this->db()->update('voiture', ['prix_jour' => '900.00'], ['id' => $s['car']->getId()]);
        $this->db()->insert('tarif_saisonnier', ['bureau_id' => $s['agency']->getId(), 'workspace_version' => 1, 'libelle' => 'Later season', 'date_debut' => '2030-01-01', 'date_fin' => '2030-01-31', 'type_ajustement' => 'fixed', 'valeur' => '1000.00', 'actif' => 1, 'cree_au' => '2026-01-01']);
        $this->confirm($s); $this->assertResponseIsSuccessful(); $this->assertSame('600.00', $this->body()['agreedTotal']);
    }
    private function policy(array $s, array $values): void
    {
        $this->db()->insert('rental_policy', ['company_id' => $s['company']->getId(), 'platform_values' => json_encode($values), 'company_values' => '[]', 'delegation' => null, 'version' => 1]);
    }
    #[DataProvider('policyBlocks')]
    public function testCurrentEligibilityAndTimezoneChangesRequireReview(array $values): void
    {
        $s = $this->scope(); $this->policy($s, $values); $this->confirm($s); $this->assertResponseStatusCodeSame(409);
    }
    public static function policyBlocks(): iterable { yield [['minimumRentalDays' => 3]]; yield [['minimumAdvanceHours' => 2147483647]]; yield [['timezone' => 'Europe/Paris']]; }
    #[DataProvider('blockingIntervals')]
    public function testConfirmedBookingsAndPreparationPreventConfirmation(string $blocker, bool $allowed): void
    {
        $s = $this->scope(true, $blocker); $this->confirm($s); $this->assertResponseStatusCodeSame($allowed ? 200 : 409);
    }
    public static function blockingIntervals(): iterable { yield ['overlap', false]; yield ['before', false]; yield ['after', false]; yield ['boundary', true]; }
    public function testOnlyOneCompetingPendingRequestCanConfirmWithoutCancellingTheOther(): void
    {
        $s = $this->scope(); $second = $s; $second['r'] = $s['second']; $second['evidence'] = $this->workflow($s['second']->getId());
        $this->confirm($s); $this->assertResponseIsSuccessful(); $this->confirm($second); $this->assertResponseStatusCodeSame(409);
        $this->assertSame(['reservation_status' => 'pending', 'total' => '0.00'], $this->db()->fetchAssociative('SELECT reservation_status, total FROM reservation WHERE id = ?', [$s['second']->getId()]));
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_confirmation'));
    }
    #[DataProvider('denials')]
    public function testCurrentPermissionDenialsPreventConfirmation(string $permission): void
    {
        $s = $this->scope(); $this->db()->update('agency_membership', ['denied_permissions' => json_encode([$permission])], ['id' => $s['assignment']->getId()]); $this->confirm($s); $this->assertResponseStatusCodeSame(403);
    }
    public static function denials(): iterable { foreach (['rental.confirm', 'rental.view', 'customer.view', 'vehicle.view', 'policy.view', 'pricing.view', 'rental.follow_up_view'] as $p) yield [$p]; }
    public function testSameJwtCannotReplayConfirmationAfterAuthorityRevocation(): void
    {
        $s = $this->scope(); $this->confirm($s); $this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership', ['denied_permissions' => json_encode(['rental.confirm'])], ['id' => $s['assignment']->getId()]); $this->confirm($s); $this->assertResponseStatusCodeSame(403);
    }
    #[DataProvider('invalidPayloads')]
    public function testStaleEvidenceAndAuthorityPayloadsAreRejected(array $override, int $status): void
    {
        $s = $this->scope(); $this->confirm($s, $override); $this->assertResponseStatusCodeSame($status);
    }
    public static function invalidPayloads(): iterable
    {
        yield [['expectedVersion' => 2], 409]; yield [['acceptedPriceId' => 2147483647], 409]; yield [['customerDecisionId' => 2147483647], 409];
        yield [['expectedVersion' => '3'], 422]; yield [['total' => '1.00'], 422]; yield [['reservationStatus' => 'confirmed'], 422];
        yield [['companyId' => 999], 422]; yield [['reason' => ''], 422]; yield [['reason' => str_repeat('x', 1001)], 422];
    }
    #[DataProvider('tamperedSources')]
    public function testSourceOwnershipAndAcceptedGeometryCannotBeSubstituted(string $kind, int $status): void
    {
        $s = $this->scope();
        if ($kind === 'foreign') $s['r'] = $s['fr'];
        elseif ($kind === 'client') $this->db()->update('client', ['bureau_id' => $s['foreign']->getId()], ['id' => $s['client']->getId()]);
        elseif ($kind === 'vehicle') $this->db()->update('reservation', ['voiture_id' => $s['otherCar']->getId()], ['id' => $s['r']->getId()]);
        elseif ($kind === 'location') $this->db()->update('reservation', ['lieu_retour' => 'Changed place'], ['id' => $s['r']->getId()]);
        elseif ($kind === 'dates') $this->db()->update('reservation', ['date_fin' => '2030-01-13 10:00:00'], ['id' => $s['r']->getId()]);
        elseif ($kind === 'retired') $this->db()->update('voiture', ['voiture_status' => 'vendu'], ['id' => $s['car']->getId()]);
        $this->confirm($s); $this->assertResponseStatusCodeSame($status);
    }
    public static function tamperedSources(): iterable { yield ['foreign', 404]; yield ['client', 404]; yield ['vehicle', 409]; yield ['location', 409]; yield ['dates', 409]; yield ['retired', 409]; }
    public function testMissingVersionIsRequired(): void
    {
        $s = $this->scope(); $data = $s['evidence']; unset($data['expectedVersion']); $this->post('/api/reservation/'.$s['r']->getId().'/confirm', $data); $this->assertResponseStatusCodeSame(428);
    }
    public function testAuditFailureRollsBackEvidenceStatusAndAgreedTotal(): void
    {
        $s = $this->scope(); $em = self::getContainer()->get('doctrine')->getManager(); $user = $em->find(\App\Entity\Utilisateur::class, $s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void
            {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) if ($entity instanceof ActivityLog) throw new \RuntimeException('Audit unavailable');
            }
        });
        $request = Request::create('/confirm', 'POST', server: ['HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId()], content: json_encode($s['evidence']));
        try { self::getContainer()->get(\App\Service\WorkspaceRentalConfirmation::class)->confirm($user, $request, $s['r']->getId()); $this->fail('Missing audit was ignored.'); }
        catch (\RuntimeException $e) { $this->assertSame('Audit unavailable', $e->getMessage()); }
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_confirmation'));
        $this->assertSame(['reservation_status' => 'pending', 'total' => '0.00', 'workspace_draft_version' => 3], $this->db()->fetchAssociative('SELECT reservation_status, total, workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
    }
    public function testConfirmationDoesNotOpenUnconvertedLegacyHandover(): void
    {
        $s = $this->scope(); $this->confirm($s); $this->assertResponseIsSuccessful(); $r = self::getContainer()->get('doctrine')->getManager()->find(Reservation::class, $s['r']->getId());
        $this->expectException(\App\Fleet\Exception\InvalidReservationTransitionException::class); self::getContainer()->get(\App\Fleet\ReservationLifecycleManager::class)->transition($r, 'en_cours');
    }
    public function testCurrentPreparationPolicyIsRecheckedAfterPriceAndCustomerApproval(): void
    {
        $s = $this->scope(true, 'boundary'); $this->policy($s, ['preparationMinutes' => 120]); $this->confirm($s); $this->assertResponseStatusCodeSame(409);
    }
    public function testMaintenanceDoesNotAutomaticallyBlockConfirmationByDefault(): void
    {
        $s = $this->scope(); $this->db()->update('voiture', ['voiture_status' => 'maintenance'], ['id' => $s['car']->getId()]); $this->confirm($s); $this->assertResponseIsSuccessful();
    }
    #[DataProvider('committedChanges')]
    public function testCurrentReadsProtectConfirmationAgainstAnOlderDatabaseSnapshot(string $change): void
    {
        $s = $this->scope(); $em = self::getContainer()->get('doctrine')->getManager(); $user = $em->find(\App\Entity\Utilisateur::class, $s['user']->getId());
        $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test'); $first->beginTransaction();
        try {
            $this->assertSame(3, (int) $first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
            $second->beginTransaction();
            if ($change === 'booking') $second->update('reservation', ['reservation_status' => 'confirmed'], ['id' => $s['second']->getId()]);
            elseif ($change === 'decision') {
                $second->insert('rental_follow_up', ['reservation_id' => $s['r']->getId(), 'accepted_price_id' => $s['evidence']['acceptedPriceId'], 'actor_user_id' => $s['user']->getId(), 'company_id' => $s['company']->getId(),
                    'bureau_id' => $s['agency']->getId(), 'request_version' => 4, 'outcome' => 'customer_declined', 'occurred_at' => '2026-01-01 10:00:00', 'created_at' => '2026-12-20 10:00:00']);
                $second->update('reservation', ['workspace_draft_version' => 4], ['id' => $s['r']->getId()]); $s['evidence']['expectedVersion'] = 4;
            } elseif ($change === 'confirmation') {
                $second->insert('rental_confirmation', ['reservation_id' => $s['r']->getId(), 'accepted_price_id' => $s['evidence']['acceptedPriceId'], 'customer_decision_id' => $s['evidence']['customerDecisionId'],
                    'actor_user_id' => $s['user']->getId(), 'company_id' => $s['company']->getId(), 'bureau_id' => $s['agency']->getId(), 'source_version' => 3, 'reason' => $s['evidence']['reason'],
                    'agreed_total' => '600.00', 'policy_snapshot' => '[]', 'confirmed_at' => '2026-12-20 10:00:00']);
                $second->update('reservation', ['workspace_draft_version' => 4, 'reservation_status' => 'confirmed', 'total' => '600.00'], ['id' => $s['r']->getId()]);
            } else $second->update('reservation', ['workspace_draft_version' => 4], ['id' => $s['r']->getId()]);
            $second->commit();
            $this->assertSame(3, (int) $first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
            $request = Request::create('/confirm', 'POST', server: ['HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId()], content: json_encode($s['evidence']));
            try {
                $result = self::getContainer()->get(\App\Service\WorkspaceRentalConfirmation::class)->confirm($user, $request, $s['r']->getId());
                if ($change !== 'confirmation') $this->fail('Committed blocking change was missed.');
                $this->assertSame('confirmed', $result['status']);
            } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
                if ($change === 'confirmation') throw $e;
                $this->assertStringContainsString(match ($change) { 'booking' => 'booked', 'decision' => 'latest explicit', default => 'request changed' }, $e->getMessage());
            }
        } finally { while ($first->isTransactionActive()) $first->rollBack(); $second->close(); }
        $this->assertSame($change === 'confirmation' ? 1 : 0, (int) $first->fetchOne('SELECT COUNT(*) FROM rental_confirmation'));
    }
    public static function committedChanges(): iterable { yield ['booking']; yield ['decision']; yield ['version']; yield ['confirmation']; }

    public function testDowngradeCannotDiscardConfirmationEvidence(): void
    {
        $s = $this->scope(); $this->confirm($s); $this->assertResponseIsSuccessful(); require_once dirname(__DIR__, 2).'/src/Migrations/Version20261220215827.php';
        $migration = new \DoctrineMigrations\Version20261220215827($this->db(), new \Psr\Log\NullLogger()); $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class); $migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
}
