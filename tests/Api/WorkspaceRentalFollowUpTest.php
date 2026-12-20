<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Entity\RentalPriceAcceptance;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceRentalFollowUpTest extends ApiTestCase
{
    use WorkspaceFixtures;

    private function scope(bool $accepted = true): array
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1'); $sibling = $this->agency($company, 'A2');
        $other = $this->company('B'); $foreign = $this->agency($other, 'B1');
        $user = $this->makeUser('calls@test.local', ['ROLE_USER'], $foreign); $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, ['employee']);
        $client = $this->makeClientEntity('Local'); $client->setBureau($agency);
        $foreignClient = $this->makeClientEntity('Foreign'); $foreignClient->setBureau($foreign);
        $car = $this->makeVoiture($agency, 'CALL-LOCAL'); $foreignCar = $this->makeVoiture($foreign, 'CALL-FOREIGN');
        $r = $this->makeReservation($car, $client, 'pending'); $fr = $this->makeReservation($foreignCar, $foreignClient, 'pending');
        $r->setBureau($agency)->setWorkspaceDraftVersion(1)->setTotal('0.00')->setMontantPaye('0.00')->setPrixParJour('300.00')
            ->setDateDebut(new \DateTimeImmutable('2030-01-01 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-03 10:00'));
        $this->em->flush(); $price = null;
        if ($accepted) {
            $request = Request::create('/review', 'POST', server: ['HTTP_X_COMPANY_ID' => $company->getId(), 'HTTP_X_AGENCY_ID' => $agency->getId()], content: '{"expectedVersion":1}');
            $review = self::getContainer()->get(\App\Service\WorkspaceRentalQuotePreview::class)->preview($user, $request, $r->getId());
            $price = new RentalPriceAcceptance($r, $user->getId(), $company->getId(), $agency->getId(), 'Staff reviewed price', $review);
            $this->em->persist($price); $r->recordPriceAcceptance($price); $r->setWorkspaceDraftVersion(2); $this->em->flush();
        }
        $this->authenticate($this->token($user)); $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId()); $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('company', 'agency', 'sibling', 'other', 'foreign', 'user', 'member', 'assignment', 'client', 'car', 'r', 'fr', 'price');
    }
    private function write(array $s, array $data = []): void
    {
        $data = array_replace(['expectedVersion' => $s['r']->getWorkspaceDraftVersion(), 'outcome' => 'no_answer'], $data);
        $this->httpClient->request('POST', '/api/reservation/'.$s['r']->getId().'/follow-ups', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode((object) $data));
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    public function testContactHistoryIsScopedVersionedAuditedAndDoesNotConfirmOrCharge(): void
    {
        $s = $this->scope(); $before = $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance');
        $this->write($s, ['outcome' => 'callback_requested', 'notes' => 'Call after work', 'occurredAt' => '2026-01-01T10:00:00+01:00', 'nextFollowUpAt' => '2026-01-02T10:00:00+01:00']);
        $this->assertResponseStatusCodeSame(201); $row = $this->body();
        $this->assertSame(3, $row['requestVersion']); $this->assertSame($s['user']->getId(), $row['actorUserId']);
        $this->assertSame('2026-01-01T09:00:00+00:00', $row['occurredAt']); $this->assertSame('2026-01-02T09:00:00+00:00', $row['nextFollowUpAt']);
        $this->assertStringContainsString('no-store', $this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->assertSame($before, $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance')); $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $this->assertSame(['reservation_status' => 'pending', 'total' => '0.00', 'montant_paye' => '0.00'], $this->db()->fetchAssociative('SELECT reservation_status, total, montant_paye FROM reservation WHERE id = ?', [$s['r']->getId()]));
        $log = $this->db()->fetchAssociative('SELECT bureau_id, new_data FROM activity_log'); $this->assertSame($s['agency']->getId(), (int) $log['bureau_id']); $this->assertArrayNotHasKey('notes', json_decode($log['new_data'], true));
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/follow-ups'); $this->assertResponseIsSuccessful(); $this->assertSame([$row], $this->data()); $this->assertSame(3, $this->body()['requestVersion']);
    }
    public function testExplicitApprovalAndLaterDeclineRemainSeparateDecisionsWithoutCancellation(): void
    {
        $s = $this->scope(); $this->write($s, ['outcome' => 'customer_approved', 'acceptedPriceId' => $s['price']->getId()]); $this->assertResponseStatusCodeSame(201);
        $this->assertSame($s['price']->getId(), $this->body()['acceptedPriceId']);
        $this->write($s, ['expectedVersion' => 3, 'outcome' => 'customer_declined']); $this->assertResponseStatusCodeSame(201);
        $this->write($s, ['expectedVersion' => 4, 'outcome' => 'information', 'notes' => 'Asked about delivery']); $this->assertResponseStatusCodeSame(201);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/follow-ups?limit=2'); $this->assertResponseIsSuccessful();
        $this->assertSame(['information', 'customer_declined'], array_column($this->data(), 'outcome')); $this->assertSame(3, $this->body()['meta']['total']);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/follow-ups?page=2&limit=2'); $this->assertSame('customer_approved', $this->data()[0]['outcome']);
        $this->assertSame('pending', $this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id = ?', [$s['r']->getId()]));
    }
    public function testCallsBeforeStaffPriceAcceptanceCannotClaimApprovedTerms(): void
    {
        $s = $this->scope(false); $this->write($s, ['outcome' => 'customer_approved', 'acceptedPriceId' => 999]); $this->assertResponseStatusCodeSame(409);
        $this->write($s); $this->assertResponseStatusCodeSame(201); $this->assertNull($this->body()['acceptedPriceId']);
    }
    public function testStaleReplayCannotAppendDuplicateCall(): void
    {
        $s = $this->scope(); $this->write($s); $this->assertResponseStatusCodeSame(201); $this->write($s, ['expectedVersion' => 2]); $this->assertResponseStatusCodeSame(409);
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_follow_up')); $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }
    #[DataProvider('denials')]
    public function testExplicitDenialsCannotRecordApproval(string $permission): void
    {
        $s = $this->scope(); $s['assignment']->setDeniedPermissions([$permission]); $this->em->flush();
        $this->write($s, ['outcome' => 'customer_approved', 'acceptedPriceId' => $s['price']->getId()]); $this->assertResponseStatusCodeSame(403);
    }
    public static function denials(): iterable { foreach (['rental.view', 'customer.view', 'vehicle.view', 'rental.follow_up_view', 'rental.follow_up_record', 'rental.customer_validate', 'pricing.view', 'policy.view'] as $p) yield [$p]; }
    public function testCustomerValidationDenialDoesNotForbidOrdinaryContactNotes(): void
    {
        $s = $this->scope(); $s['assignment']->setDeniedPermissions(['rental.customer_validate']); $this->em->flush(); $this->write($s); $this->assertResponseStatusCodeSame(201);
    }
    public function testSameJwtRevocationHidesHistoryAndPreventsNewCalls(): void
    {
        $s = $this->scope(); $this->write($s); $this->assertResponseStatusCodeSame(201);
        $this->db()->update('company_membership', ['active' => 0], ['id' => $s['member']->getId()]);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/follow-ups'); $this->assertResponseStatusCodeSame(404);
        $this->write($s, ['expectedVersion' => 3]); $this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('foreignSources')]
    public function testSourcesAndRelationsMustBelongToSelectedAgency(string $kind): void
    {
        $s = $this->scope();
        if ($kind === 'client') $s['client']->setBureau($s['foreign']);
        elseif ($kind === 'vehicle') $s['car']->setBureau($s['sibling']);
        elseif ($kind === 'bureau') $s['r']->setBureau($s['foreign']);
        $this->em->flush(); $id = $kind === 'foreign' ? $s['fr']->getId() : ($kind === 'missing' ? 2147483647 : $s['r']->getId());
        $this->httpClient->request('GET', '/api/reservation/'.$id.'/follow-ups'); $this->assertResponseStatusCodeSame(404);
        $s['r'] = $kind === 'foreign' ? $s['fr'] : $s['r'];
        if ($kind !== 'missing') { $this->write($s, ['expectedVersion' => 2]); $this->assertResponseStatusCodeSame(404); }
    }
    public static function foreignSources(): iterable { foreach (['client', 'vehicle', 'bureau', 'foreign', 'missing'] as $k) yield [$k]; }
    #[DataProvider('invalidData')]
    public function testInvalidAndAuthorityFieldsAreRejected(array $data, int $status): void
    {
        $s = $this->scope(); $this->write($s, $data); $this->assertResponseStatusCodeSame($status);
    }
    public static function invalidData(): iterable
    {
        yield [['expectedVersion' => '2'], 422]; yield [['outcome' => 'automatic_call'], 422]; yield [['notes' => []], 422];
        yield [['notes' => str_repeat('a', 2001)], 422]; yield [['occurredAt' => '2099-01-01T10:00:00Z'], 422];
        yield [['occurredAt' => "2026-01-01\0"], 422]; yield [['occurredAt' => '2026-02-30T10:00:00Z'], 422];
        yield [['outcome' => 'callback_requested'], 422]; yield [['outcome' => 'customer_approved'], 422];
        yield [['acceptedPriceId' => 2], 422]; yield [['actorUserId' => 999], 422]; yield [['companyId' => 999], 422];
        yield [['outcome' => 'customer_approved', 'acceptedPriceId' => 2147483647], 409];
        yield [['occurredAt' => '2026-01-01T10:00:00Z', 'nextFollowUpAt' => '2026-01-01T09:00:00Z'], 422];
    }
    public function testMissingVersionIsRequired(): void
    {
        $s = $this->scope(); $this->httpClient->request('POST', '/api/reservation/'.$s['r']->getId().'/follow-ups', server: ['CONTENT_TYPE' => 'application/json'], content: '{"outcome":"no_answer"}'); $this->assertResponseStatusCodeSame(428);
    }
    public function testAuditFailureRollsBackHistoryAndSourceVersion(): void
    {
        $s = $this->scope(); $this->em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void
            {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) if ($entity instanceof ActivityLog) throw new \RuntimeException('Audit unavailable');
            }
        });
        $request = Request::create('/follow-ups', 'POST', server: ['HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId()], content: '{"expectedVersion":2,"outcome":"no_answer"}');
        try { self::getContainer()->get(\App\Service\WorkspaceRentalFollowUps::class)->record($s['user'], $request, $s['r']->getId()); $this->fail('Missing audit was ignored.'); }
        catch (\RuntimeException $e) { $this->assertSame('Audit unavailable', $e->getMessage()); }
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_follow_up')); $this->assertSame(2, (int) $this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
    }
    public function testOlderSnapshotCannotReuseCommittedRequestVersion(): void
    {
        $s = $this->scope(); $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test'); $first->beginTransaction();
        try {
            $this->assertSame(2, (int) $first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
            $second->update('reservation', ['workspace_draft_version' => 3], ['id' => $s['r']->getId()]);
            $this->assertSame(2, (int) $first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
            $request = Request::create('/follow-ups', 'POST', server: ['HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId()], content: '{"expectedVersion":2,"outcome":"no_answer"}');
            try { self::getContainer()->get(\App\Service\WorkspaceRentalFollowUps::class)->record($s['user'], $request, $s['r']->getId()); $this->fail('Committed version was overwritten.'); }
            catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException) { $this->assertTrue(true); }
        } finally { while ($first->isTransactionActive()) $first->rollBack(); $second->close(); }
        $this->assertSame(0, (int) $first->fetchOne('SELECT COUNT(*) FROM rental_follow_up'));
    }
    #[DataProvider('operationalRecords')]
    public function testOperationalAndChargedRecordsCannotUsePendingCallWriter(string $kind): void
    {
        $s = $this->scope();
        if ($kind === 'legacy') $s['r']->setWorkspaceDraftVersion(null);
        elseif ($kind === 'charged') $s['r']->setTotal('100.00');
        else $s['r']->setMontantPaye('1.00');
        $this->em->flush(); $this->write($s, ['expectedVersion' => 2]); $this->assertResponseStatusCodeSame(409);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_follow_up'));
    }
    public static function operationalRecords(): iterable { yield ['legacy']; yield ['charged']; yield ['paid']; }
    public function testLegacyResetCannotEraseContactHistoryWithoutOtherMarkers(): void
    {
        $s = $this->scope(false); $this->write($s); $this->assertResponseStatusCodeSame(201);
        $this->db()->executeStatement('DELETE FROM agency_membership'); $this->db()->executeStatement('DELETE FROM company_membership');
        $this->db()->executeStatement('UPDATE workspace_mode_state SET enabled = 0, activated_at = NULL'); $this->db()->executeStatement('UPDATE utilisateur SET scoped_access_enabled = 0');
        $command = new \App\Command\SetupClientCommand($this->db(), self::getContainer()->get(\Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface::class), self::$kernel);
        $tester = new \Symfony\Component\Console\Tester\CommandTester($command);
        $this->assertSame(\Symfony\Component\Console\Command\Command::FAILURE, $tester->execute(['--admin-email' => 'reset@test.local', '--admin-password' => 'Password123', '--force' => true], ['interactive' => false]));
        $this->assertStringContainsString('legacy reset is disabled', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_follow_up'));
    }

    public function testDowngradeCannotDiscardCallEvidence(): void
    {
        $s = $this->scope(); $this->write($s); $this->assertResponseStatusCodeSame(201);
        require_once dirname(__DIR__, 2).'/src/Migrations/Version20261220211651.php';
        $migration = new \DoctrineMigrations\Version20261220211651($this->db(), new \Psr\Log\NullLogger());
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class); $migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
}
