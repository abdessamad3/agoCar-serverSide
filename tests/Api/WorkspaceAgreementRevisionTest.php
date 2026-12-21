<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceAgreementRevisionTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(array $roles = ['manager']): array
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1'); $other = $this->company('B'); $foreign = $this->agency($other, 'B1');
        $user = $this->makeUser('revision@test.local', ['ROLE_USER'], $foreign); $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, $roles);
        $client = $this->makeClientEntity('Local'); $client->setBureau($agency); $foreignClient = $this->makeClientEntity('Foreign'); $foreignClient->setBureau($foreign);
        $car = $this->makeVoiture($agency, 'REV-OLD'); $car->setPrixJour('300.00'); $new = $this->makeVoiture($agency, 'REV-NEW'); $new->setPrixJour('400.00');
        $busy = $this->makeVoiture($agency, 'REV-BUSY'); $foreignCar = $this->makeVoiture($foreign, 'REV-FOREIGN');
        $r = $this->makeReservation($car, $client, 'pending'); $fr = $this->makeReservation($foreignCar, $foreignClient);
        $r->setBureau($agency)->setUtilisateur($user)->setPrixParJour('300.00')->setWorkspaceDraftVersion(1)->setTotal('0.00')->setMontantPaye('0.00')
            ->setDateDebut(new \DateTimeImmutable('2030-01-10 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-12 10:00'));
        $blocking = $this->makeReservation($busy, $client, 'confirmed'); $blocking->setDateDebut(new \DateTimeImmutable('2030-01-11 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-13 10:00')); $this->em->flush();
        $this->authenticate($this->token($user)); $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId()); $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        $price = $this->accept($r->getId(), 1); $this->post('/api/reservation/'.$r->getId().'/follow-ups', ['expectedVersion' => 2, 'outcome' => 'customer_approved', 'acceptedPriceId' => $price]); $this->assertResponseStatusCodeSame(201); $decision = $this->body()['id'];
        return compact('company', 'agency', 'other', 'foreign', 'user', 'member', 'assignment', 'client', 'car', 'new', 'busy', 'foreignCar', 'r', 'fr', 'price', 'decision');
    }
    private function post(string $url, array $data): void { $this->httpClient->request('POST', $url, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode((object) $data)); }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function accept(int $id, int $version): int
    {
        $this->post('/api/reservation/'.$id.'/pricing-preview', ['expectedVersion' => $version]); $this->assertResponseIsSuccessful(); $review = $this->body();
        $this->post('/api/reservation/'.$id.'/accept-price', ['expectedVersion' => $version, 'reviewedQuote' => $review, 'reason' => 'Review booking price']); $this->assertResponseIsSuccessful(); return $this->body()['id'];
    }
    private function payload(array $s): array { return ['expectedVersion' => 3, 'acceptedPriceId' => $s['price'], 'reason' => 'Customer requested another car', 'changes' => ['voitureId' => $s['new']->getId()]]; }
    private function revise(array $s, array $override = []): void { $this->post('/api/reservation/'.$s['r']->getId().'/revise-agreement', array_replace($this->payload($s), $override)); }
    public function testRevisionRetainsOriginalPriceCallsAndRequestIdentityWhileReopeningReview(): void
    {
        $s = $this->scope(); $old = $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?', [$s['price']]);
        $this->revise($s); $this->assertResponseIsSuccessful(); $entry = $this->body(); $this->assertSame(4, $entry['requestVersion']); $this->assertSame($s['price'], $entry['previousAcceptedPriceId']);
        $this->assertSame($s['car']->getId(), $entry['before']['vehicleId']); $this->assertSame($s['new']->getId(), $entry['after']['vehicleId']);
        $this->assertSame(['voiture_id' => $s['new']->getId(), 'active_price_acceptance_id' => null, 'workspace_draft_version' => 4, 'total' => '0.00', 'montant_paye' => '0.00', 'reservation_status' => 'pending', 'utilisateur_id' => $s['user']->getId()], $this->db()->fetchAssociative('SELECT voiture_id, active_price_acceptance_id, workspace_draft_version, total, montant_paye, reservation_status, utilisateur_id FROM reservation WHERE id = ?', [$s['r']->getId()]));
        $this->assertSame($old, $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?', [$s['price']])); $this->assertSame($s['price'], (int) $this->db()->fetchOne('SELECT accepted_price_id FROM rental_follow_up'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM paiement')); $this->assertSame(3, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId()); $this->assertSame('review_required', $this->body()['pricingStatus']); $this->assertArrayNotHasKey('acceptedPrice', $this->body());
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/agreement-revisions'); $this->assertResponseIsSuccessful(); $this->assertSame([$entry], $this->body()['data']);
    }
    public function testNewTermsRequireNewCustomerApprovalAndCanConfirmWithoutLosingOldEvidence(): void
    {
        $s = $this->scope(); $old = $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance WHERE id = ?', [$s['price']]); $this->revise($s); $this->assertResponseIsSuccessful();
        $newPrice = $this->accept($s['r']->getId(), 4); $this->assertNotSame($s['price'], $newPrice);
        $this->post('/api/reservation/'.$s['r']->getId().'/confirm', ['expectedVersion' => 5, 'acceptedPriceId' => $newPrice, 'customerDecisionId' => $s['decision'], 'reason' => 'Old approval attempt']); $this->assertResponseStatusCodeSame(409);
        $this->post('/api/reservation/'.$s['r']->getId().'/follow-ups', ['expectedVersion' => 5, 'outcome' => 'customer_approved', 'acceptedPriceId' => $s['price']]); $this->assertResponseStatusCodeSame(409);
        $this->post('/api/reservation/'.$s['r']->getId().'/follow-ups', ['expectedVersion' => 5, 'outcome' => 'customer_approved', 'acceptedPriceId' => $newPrice]); $this->assertResponseStatusCodeSame(201); $newDecision = $this->body()['id'];
        $this->post('/api/reservation/'.$s['r']->getId().'/confirm', ['expectedVersion' => 6, 'acceptedPriceId' => $newPrice, 'customerDecisionId' => $newDecision, 'reason' => 'New customer agreement']); $this->assertResponseIsSuccessful(); $this->assertSame('800.00', $this->body()['agreedTotal']);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/price-history'); $this->assertResponseIsSuccessful(); $b = $this->body();
        $this->assertSame(2, $b['meta']['total']); $this->assertSame([true, false], array_column($b['data'], 'active')); $this->assertSame(['800.00', '600.00'], array_column($b['data'], 'estimatedTotal')); $this->assertArrayNotHasKey('snapshot', $b['data'][0]);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/price-history/'.$s['price']); $this->assertResponseIsSuccessful(); $this->assertFalse($this->body()['active']); $this->assertSame(json_decode($old, true), $this->body()['snapshot']);
        $this->assertSame($newPrice, (int) $this->db()->fetchOne('SELECT active_price_acceptance_id FROM reservation WHERE id = ?', [$s['r']->getId()]));
    }
    public function testInactiveHistoryDoesNotFreezeTheOrdinaryUnpricedEditor(): void
    {
        $s = $this->scope(); $this->revise($s); $this->assertResponseIsSuccessful();
        $this->httpClient->request('PUT', '/api/reservation/'.$s['r']->getId(), server: ['CONTENT_TYPE' => 'application/json'], content: '{"expectedVersion":4,"dateFin":"2030-01-13T10:00"}'); $this->assertResponseIsSuccessful(); $this->assertSame(5, $this->body()['draftVersion']);
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_price_acceptance'));
    }
    public function testIdenticalRevisionRetryIsIdempotentButChangedOrSupersededReplayIsRefused(): void
    {
        $s = $this->scope(); $this->revise($s); $this->assertResponseIsSuccessful(); $first = $this->body(); $this->revise($s); $this->assertResponseIsSuccessful(); $this->assertSame($first, $this->body());
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_agreement_revision')); $this->assertSame(3, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        $this->revise($s, ['reason' => 'Different request']); $this->assertResponseStatusCodeSame(409);
        $this->post('/api/reservation/'.$s['r']->getId().'/follow-ups', ['expectedVersion' => 4, 'outcome' => 'information']); $this->assertResponseStatusCodeSame(201);
        $this->revise($s); $this->assertResponseStatusCodeSame(409);
    }
    public function testDateRevisionPreservesSavedBaseRateEvenWhenCarPriceChanges(): void
    {
        $s = $this->scope(); $this->db()->update('voiture', ['prix_jour' => '900.00'], ['id' => $s['car']->getId()]);
        $this->revise($s, ['changes' => ['dateFin' => '2030-01-13T10:00']]); $this->assertResponseIsSuccessful(); $this->assertSame('300.00', $this->body()['after']['baseDailyPrice']);
        $price = $this->accept($s['r']->getId(), 4); $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/price-history/'.$price); $this->assertSame('900.00', $this->body()['snapshot']['quote']['estimatedTotal']);
    }
    public function testExplicitReviewWithoutGeometryChangesRetainsOldHistory(): void
    {
        $s = $this->scope(); $this->revise($s, ['changes' => []]); $this->assertResponseIsSuccessful(); $this->assertSame($this->body()['before'], $this->body()['after']); $this->assertSame(4, $this->body()['requestVersion']);
    }
    public function testEmployeeNeedsExplicitRevisionGrant(): void
    {
        $s = $this->scope(['employee']); $this->revise($s); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['allowed_permissions' => json_encode(['rental.agreement_revise'])], ['id' => $s['assignment']->getId()]); $this->revise($s); $this->assertResponseIsSuccessful();
    }
    #[DataProvider('denials')]
    public function testPermissionDenialsPreventRevision(string $permission): void
    {
        $s = $this->scope(); $this->db()->update('agency_membership', ['denied_permissions' => json_encode([$permission])], ['id' => $s['assignment']->getId()]); $this->revise($s); $this->assertResponseStatusCodeSame(403);
    }
    public static function denials(): iterable { foreach (['rental.agreement_revise', 'rental.agreement_history_view', 'rental.update', 'rental.view', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view'] as $p) yield [$p]; }
    public function testFinancialHistoryReadDoesNotGrantRevisionOrExposeOtherRequests(): void
    {
        $s = $this->scope(); $this->db()->update('agency_membership', ['roles' => json_encode(['accountant'])], ['id' => $s['assignment']->getId()]);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/price-history'); $this->assertResponseIsSuccessful(); $this->assertSame(1, $this->body()['meta']['total']); $this->revise($s); $this->assertResponseStatusCodeSame(403);
        $this->httpClient->request('GET', '/api/reservation/'.$s['fr']->getId().'/price-history'); $this->assertResponseStatusCodeSame(404);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/price-history/2147483647'); $this->assertResponseStatusCodeSame(404);
        $this->db()->update('agency_membership', ['denied_permissions' => json_encode(['report.financial_view'])], ['id' => $s['assignment']->getId()]);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/price-history'); $this->assertResponseStatusCodeSame(403);
    }
    public function testBlockedAndForeignProposalsCannotUnlinkExistingAgreement(): void
    {
        $s = $this->scope(); $this->revise($s, ['changes' => ['voitureId' => $s['busy']->getId()]]); $this->assertResponseStatusCodeSame(409);
        $this->revise($s, ['changes' => ['voitureId' => $s['foreignCar']->getId()]]); $this->assertResponseStatusCodeSame(404);
        $this->assertSame($s['price'], (int) $this->db()->fetchOne('SELECT active_price_acceptance_id FROM reservation WHERE id = ?', [$s['r']->getId()])); $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_agreement_revision'));
    }
    public function testConfirmedAgreementRequiresItsOperationalAmendmentWorkflow(): void
    {
        $s = $this->scope(); $this->post('/api/reservation/'.$s['r']->getId().'/confirm', ['expectedVersion' => 3, 'acceptedPriceId' => $s['price'], 'customerDecisionId' => $s['decision'], 'reason' => 'Confirm agreed booking']); $this->assertResponseIsSuccessful();
        $this->revise($s, ['expectedVersion' => 4]); $this->assertResponseStatusCodeSame(409); $this->assertSame('600.00', $this->db()->fetchOne('SELECT total FROM reservation WHERE id = ?', [$s['r']->getId()]));
    }
    #[DataProvider('invalidData')]
    public function testVersionAuthorityAndProposalValidation(array $override, int $status): void
    {
        $s = $this->scope(); $this->revise($s, $override); $this->assertResponseStatusCodeSame($status);
    }
    public static function invalidData(): iterable
    {
        yield [['expectedVersion' => 2], 409]; yield [['acceptedPriceId' => 2147483647], 409]; yield [['expectedVersion' => '3'], 422];
        yield [['reason' => ''], 422]; yield [['total' => '1.00'], 422]; yield [['companyId' => 5], 422];
        yield [['changes' => ['clientId' => 5]], 422]; yield [['changes' => ['voitureId' => '2']], 422];
        yield [['changes' => ['dateFin' => '2030-02-30']], 422]; yield [['changes' => ['dateFin' => "2030-01-13\0"]], 422];
        yield [['changes' => ['dateFin' => '2030-01-09T10:00']], 422]; yield [['changes' => ['lieuRetour' => []]], 422];
    }
    public function testAuditFailureRestoresActivePointerSourceAndHistory(): void
    {
        $s = $this->scope(); $em = self::getContainer()->get('doctrine')->getManager(); $user = $em->find(\App\Entity\Utilisateur::class, $s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'], new class { public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $e): void { foreach ($e->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) if ($entity instanceof ActivityLog) throw new \RuntimeException('Audit unavailable'); } });
        $request = Request::create('/revise', 'POST', server: ['HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId()], content: json_encode($this->payload($s)));
        try { self::getContainer()->get(\App\Service\WorkspaceAgreementRevisions::class)->revise($user, $request, $s['r']->getId()); $this->fail('Audit error was swallowed.'); }
        catch (\RuntimeException $e) { $this->assertSame('Audit unavailable', $e->getMessage()); }
        $this->assertSame(['voiture_id' => $s['car']->getId(), 'active_price_acceptance_id' => $s['price'], 'workspace_draft_version' => 3], $this->db()->fetchAssociative('SELECT voiture_id, active_price_acceptance_id, workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_agreement_revision'));
    }
    public function testAuthorityRevocationPreventsHistoryAndIdempotentRevisionReplay(): void
    {
        $s = $this->scope(); $this->revise($s); $this->assertResponseIsSuccessful(); $this->db()->update('agency_membership', ['active' => 0], ['id' => $s['assignment']->getId()]);
        $this->revise($s); $this->assertResponseStatusCodeSame(404); $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/price-history'); $this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('concurrentChanges')]
    public function testOlderSnapshotCannotReuseVersionOrMissACommittedRevision(string $change): void
    {
        $s = $this->scope(); $em = self::getContainer()->get('doctrine')->getManager(); $user = $em->find(\App\Entity\Utilisateur::class, $s['user']->getId());
        $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams()); \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test'); $first->beginTransaction();
        try {
            $this->assertSame(3, (int) $first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
            $second->beginTransaction();
            if ($change === 'revision') {
                $before = ['clientId' => $s['client']->getId(), 'vehicleId' => $s['car']->getId(), 'dateDebut' => '2030-01-10T10:00:00', 'dateFin' => '2030-01-12T10:00:00', 'lieuLivraison' => null, 'lieuRetour' => null, 'baseDailyPrice' => '300.00'];
                $after = array_replace($before, ['vehicleId' => $s['new']->getId(), 'baseDailyPrice' => '400.00']);
                $second->insert('rental_agreement_revision', ['reservation_id' => $s['r']->getId(), 'previous_price_id' => $s['price'], 'actor_user_id' => $s['user']->getId(), 'company_id' => $s['company']->getId(), 'bureau_id' => $s['agency']->getId(),
                    'source_version' => 3, 'request_payload' => json_encode($this->payload($s)), 'before_state' => json_encode($before), 'after_state' => json_encode($after), 'created_at' => '2026-12-21 10:00:00']);
                $second->update('reservation', ['active_price_acceptance_id' => null, 'workspace_draft_version' => 4, 'voiture_id' => $s['new']->getId(), 'prix_par_jour' => '400.00'], ['id' => $s['r']->getId()]);
            } else $second->update('reservation', ['workspace_draft_version' => 4], ['id' => $s['r']->getId()]);
            $second->commit(); $this->assertSame(3, (int) $first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
            $request = Request::create('/revise', 'POST', server: ['HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId()], content: json_encode($this->payload($s)));
            try {
                $result = self::getContainer()->get(\App\Service\WorkspaceAgreementRevisions::class)->revise($user, $request, $s['r']->getId());
                if ($change !== 'revision') $this->fail('A stale version was accepted.');
                $this->assertSame($s['new']->getId(), $result['after']['vehicleId']);
            } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) { if ($change !== 'version') throw $e; $this->assertTrue(true); }
        } finally { while ($first->isTransactionActive()) $first->rollBack(); $second->close(); }
        $this->assertSame($change === 'revision' ? 1 : 0, (int) $first->fetchOne('SELECT COUNT(*) FROM rental_agreement_revision'));
    }
    public static function concurrentChanges(): iterable { yield ['version']; yield ['revision']; }

    public function testMigrationBackfillsExistingAgreementWithoutChangingItsPriceOrSource(): void
    {
        $s = $this->scope(); $db = $this->db(); \App\Tests\Support\TestDatabaseGuard::assertSafe($db, 'test');
        $before = $db->fetchAssociative('SELECT * FROM reservation WHERE id = ?', [$s['r']->getId()]); $price = $db->fetchAssociative('SELECT * FROM rental_price_acceptance WHERE id = ?', [$s['price']]);
        require_once dirname(__DIR__, 2).'/src/Migrations/Version20261221100658.php';
        $down = new \DoctrineMigrations\Version20261221100658($db, new \Psr\Log\NullLogger()); $down->down(new \Doctrine\DBAL\Schema\Schema());
        $up = new \DoctrineMigrations\Version20261221100658($db, new \Psr\Log\NullLogger()); $up->up(new \Doctrine\DBAL\Schema\Schema());
        try { foreach ($down->getSql() as $sql) $db->executeStatement($sql->getStatement()); }
        finally { foreach ($up->getSql() as $sql) $db->executeStatement($sql->getStatement()); }
        $this->assertSame($before, $db->fetchAssociative('SELECT * FROM reservation WHERE id = ?', [$s['r']->getId()])); $this->assertSame($price, $db->fetchAssociative('SELECT * FROM rental_price_acceptance WHERE id = ?', [$s['price']]));
    }
    public function testDowngradeCannotEraseRevisionOrReinterpretInactivePrice(): void
    {
        $s = $this->scope(); $this->revise($s); $this->assertResponseIsSuccessful(); require_once dirname(__DIR__, 2).'/src/Migrations/Version20261221100658.php';
        $m = new \DoctrineMigrations\Version20261221100658($this->db(), new \Psr\Log\NullLogger()); $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class); $m->down(new \Doctrine\DBAL\Schema\Schema());
    }
}
