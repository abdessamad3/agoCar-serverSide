<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Entity\RentalPolicy;
use App\Entity\TarifSaisonnier;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkspaceRentalPriceAcceptanceTest extends ApiTestCase
{
    use WorkspaceFixtures;

    private function scope(): array
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1');
        $other = $this->company('B'); $foreign = $this->agency($other, 'B1');
        $user = $this->makeUser('accept@test.local', ['ROLE_USER'], $foreign);
        $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, ['employee']);
        $client = $this->makeClientEntity('Local'); $client->setBureau($agency);
        $car = $this->makeVoiture($agency, 'ACCEPT-PRICE');
        $r = $this->makeReservation($car, $client, 'pending');
        $r->setBureau($agency)->setPrixParJour('300.00')->setWorkspaceDraftVersion(1)->setTotal('0.00')->setMontantPaye('0.00')
            ->setDateDebut(new \DateTimeImmutable('2030-01-01 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-03 11:30'));
        $this->em->flush(); $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('company', 'agency', 'other', 'foreign', 'user', 'member', 'assignment', 'client', 'car', 'r');
    }
    private function post(string $url, array $data): void
    {
        $this->httpClient->request('POST', $url, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode((object) $data));
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function review(int $id): array
    {
        $this->post('/api/reservation/'.$id.'/pricing-preview', ['expectedVersion' => 1]); $this->assertResponseIsSuccessful(); return $this->body();
    }
    private function accept(int $id, array $review, array $extra = []): void
    {
        $this->post('/api/reservation/'.$id.'/accept-price', array_replace(['expectedVersion' => 1, 'reviewedQuote' => $review, 'reason' => 'Reviewed agreed booking price'], $extra));
    }
    public function testScopedCarIntakeCanAcceptReviewedPriceWithoutConfirmingOrPostingMoney(): void
    {
        $s=$this->scope();$s['assignment']->setRoles(['manager']);$this->em->flush();
        $this->post('/api/client',['nom'=>'Intake price customer']);$this->assertResponseStatusCodeSame(201);$clientId=$this->body()['id'];
        $this->post('/api/workspaces/vehicles',['marque'=>'Dacia','modele'=>'Sandero','annee'=>2024,'kilometrageActuel'=>15000,'typeCarburant'=>'essence','prixJour'=>'250.00']);$this->assertResponseStatusCodeSame(201);$vehicleId=$this->body()['id'];
        $this->post('/api/reservation',['clientId'=>$clientId,'voitureId'=>$vehicleId,'dateDebut'=>'2030-01-02T10:00','dateFin'=>'2030-01-04T10:00']);$this->assertResponseStatusCodeSame(201);$id=$this->body()['id'];$review=$this->review($id);$this->assertTrue($review['quote']['policyChecksPassed']);$this->assertSame('500.00',$review['quote']['estimatedTotal']);$this->accept($id,$review);$this->assertResponseIsSuccessful();$this->assertSame($s['company']->getId(),$this->body()['companyId']);$this->assertSame($review,$this->body()['snapshot']);
        $row=$this->db()->fetchAssociative('SELECT reservation_status,total,montant_paye,workspace_draft_version FROM reservation WHERE id=?',[$id]);$this->assertSame('pending',$row['reservation_status']);$this->assertSame('0.00',$row['total']);$this->assertSame('0.00',$row['montant_paye']);$this->assertSame(2,(int)$row['workspace_draft_version']);
        foreach(['paiement','financial_account_entry','rental_confirmation','rental_follow_up'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
    }
    public function testAcceptanceSavesSnapshotAndAuditWithoutConfirmingChargingOrCollecting(): void
    {
        $s = $this->scope(); $review = $this->review($s['r']->getId());
        $this->accept($s['r']->getId(), $review); $this->assertResponseIsSuccessful(); $accepted = $this->body();
        $this->assertSame('accepted_pending_confirmation', $accepted['status']); $this->assertSame($review, $accepted['snapshot']);
        $this->assertSame($s['user']->getId(), $accepted['acceptedBy']); $this->assertStringContainsString('no-store', $this->httpClient->getResponse()->headers->get('Cache-Control'));
        $row = $this->db()->fetchAssociative('SELECT reservation_status, total, montant_paye, workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]);
        $this->assertSame(['reservation_status' => 'pending', 'total' => '0.00', 'montant_paye' => '0.00', 'workspace_draft_version' => 2], $row);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $this->assertSame(1, (int) $this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type = 'RentalPriceAcceptance' AND bureau_id = ?", [$s['agency']->getId()]));
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId()); $this->assertResponseIsSuccessful();
        $this->assertSame($accepted, $this->body()['acceptedPrice']); $this->assertFalse($this->body()['amountsVisible']);
        $this->assertSame('accepted_pending_confirmation', $this->body()['pricingStatus']); $this->assertArrayNotHasKey('provisionalPricing', $this->body());
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseIsSuccessful();
        $this->assertSame('600.00', $this->data()[0]['acceptedPrice']['estimatedTotal']); $this->assertArrayNotHasKey('snapshot', $this->data()[0]['acceptedPrice']);
    }
    public function testIdenticalRetriesWithReorderedJsonDoNotDuplicateOrReprice(): void
    {
        $s = $this->scope(); $review = $this->review($s['r']->getId()); $this->accept($s['r']->getId(), $review); $this->assertResponseIsSuccessful(); $first = $this->body();
        $this->db()->update('voiture', ['prix_jour' => '900.00'], ['id' => $s['car']->getId()]);
        $this->accept($s['r']->getId(), array_reverse($review, true)); $this->assertResponseIsSuccessful(); $this->assertSame($first, $this->body());
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_price_acceptance')); $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        $this->accept($s['r']->getId(), $review, ['reason' => 'Different decision']); $this->assertResponseStatusCodeSame(409);
    }
    public function testAcceptedRequestCannotBeEditedOrRepreviewedAndFuturePolicyDoesNotRewriteIt(): void
    {
        $s = $this->scope(); $p = new RentalPolicy($s['company']); $this->em->persist($p); $this->em->flush();
        $review = $this->review($s['r']->getId()); $this->accept($s['r']->getId(), $review); $this->assertResponseIsSuccessful(); $accepted = $this->body();
        $this->db()->update('rental_policy', ['platform_values' => json_encode(['bookingExtraHoursEnabled' => true, 'bookingHourlyPrice' => '100.00']), 'version' => 2], ['company_id' => $s['company']->getId()]);
        $this->post('/api/reservation/'.$s['r']->getId().'/pricing-preview', ['expectedVersion' => 2]); $this->assertResponseStatusCodeSame(409);
        $this->httpClient->request('PUT', '/api/reservation/'.$s['r']->getId(), server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['expectedVersion' => 2, 'lieuRetour' => 'New place'])); $this->assertResponseStatusCodeSame(409);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame($accepted, $this->body()['acceptedPrice']);
    }
    #[DataProvider('staleChanges')]
    public function testChangedInputsOrReviewCannotBeSilentlyAccepted(string $change): void
    {
        $s = $this->scope(); $p = new RentalPolicy($s['company']); $this->em->persist($p); $this->em->flush();
        $review = $this->review($s['r']->getId());
        if ($change === 'policy') $this->db()->update('rental_policy', ['version' => 2], ['company_id' => $s['company']->getId()]);
        elseif ($change === 'season') $this->db()->insert('tarif_saisonnier', ['bureau_id' => $s['agency']->getId(), 'workspace_version' => 1, 'libelle' => 'New season', 'date_debut' => '2030-01-01', 'date_fin' => '2030-01-03', 'type_ajustement' => 'fixed', 'valeur' => '100.00', 'actif' => 1, 'cree_au' => '2026-01-01']);
        elseif ($change === 'draft') $this->db()->update('reservation', ['workspace_draft_version' => 2], ['id' => $s['r']->getId()]);
        elseif ($change === 'location') $this->db()->update('reservation', ['lieu_retour' => 'Changed office'], ['id' => $s['r']->getId()]);
        elseif ($change === 'total') $review['quote']['estimatedTotal'] = '1.00';
        elseif ($change === 'type') $review['quote']['baseDailyPrice'] = 300;
        else $review['request']['clientId'] = 999;
        $this->accept($s['r']->getId(), $review); $this->assertResponseStatusCodeSame(409);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_price_acceptance'));
    }
    public static function staleChanges(): iterable { foreach (['policy', 'season', 'draft', 'location', 'total', 'type', 'client'] as $x) yield [$x]; }
    public function testFailedPolicyChecksCannotBeAcceptedEvenIfReviewMatches(): void
    {
        $s = $this->scope(); $p = new RentalPolicy($s['company']); $p->setPlatformValues(['minimumRentalDays' => 3]); $this->em->persist($p); $this->em->flush();
        $review = $this->review($s['r']->getId()); $this->accept($s['r']->getId(), $review); $this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('denials')]
    public function testExplicitDenialsPreventAcceptanceAndDoNotExposeStoredSnapshot(string $permission): void
    {
        $s = $this->scope(); $review = $this->review($s['r']->getId());
        $this->db()->update('agency_membership', ['denied_permissions' => json_encode([$permission])], ['id' => $s['assignment']->getId()]);
        $this->accept($s['r']->getId(), $review); $this->assertResponseStatusCodeSame(403);
    }
    public static function denials(): iterable { foreach (['rental.price_accept', 'rental.update', 'policy.view', 'pricing.view', 'customer.view', 'vehicle.view'] as $x) yield [$x]; }
    #[DataProvider('invalidPayloads')]
    public function testRequiredReasonReviewAndVersionAndAuthorityWhitelist(array $extra, int $status): void
    {
        $s = $this->scope(); $review = $this->review($s['r']->getId());
        $this->accept($s['r']->getId(), $review, $extra); $this->assertResponseStatusCodeSame($status);
    }
    public static function invalidPayloads(): iterable
    {
        yield [['reason' => ''], 422]; yield [['reviewedQuote' => null], 422]; yield [['expectedVersion' => '1'], 422];
        yield [['companyId' => 7], 422]; yield [['total' => '1.00'], 422]; yield [['reason' => str_repeat('a', 1001)], 422];
    }
    public function testAuditFailureRollsBackSnapshotAndVersion(): void
    {
        $s = $this->scope(); $request = \Symfony\Component\HttpFoundation\Request::create('/api/reservation/'.$s['r']->getId().'/pricing-preview', 'POST', server: ['HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId()], content: '{"expectedVersion":1}');
        $service = self::getContainer()->get(\App\Service\WorkspaceRentalQuotePreview::class); $review = $service->preview($s['user'], $request, $s['r']->getId());
        $request->initialize([], [], [], [], [], $request->server->all(), json_encode(['expectedVersion' => 1, 'reason' => 'Rollback', 'reviewedQuote' => $review]));
        $this->em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void
            {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) if ($entity instanceof ActivityLog) throw new \RuntimeException('Audit unavailable');
            }
        });
        try { $service->preview($s['user'], $request, $s['r']->getId(), true); $this->fail('Audit failure was swallowed.'); }
        catch (\RuntimeException $e) { $this->assertSame('Audit unavailable', $e->getMessage()); }
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_price_acceptance'));
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$s['r']->getId()]));
    }
    public function testPermissionRevocationAlsoPreventsAnIdempotentReplay(): void
    {
        $s = $this->scope(); $review = $this->review($s['r']->getId()); $this->accept($s['r']->getId(), $review); $this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership', ['denied_permissions' => json_encode(['rental.price_accept'])], ['id' => $s['assignment']->getId()]);
        $this->accept($s['r']->getId(), $review); $this->assertResponseStatusCodeSame(403);
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_price_acceptance'));
    }
    public function testNestedSnapshotDoesNotBypassRelationOrPolicyDenials(): void
    {
        $s = $this->scope(); $review = $this->review($s['r']->getId()); $this->accept($s['r']->getId(), $review); $this->assertResponseIsSuccessful();
        foreach (['customer.view', 'vehicle.view', 'policy.view', 'pricing.view'] as $permission) {
            $this->db()->update('agency_membership', ['denied_permissions' => json_encode([$permission])], ['id' => $s['assignment']->getId()]);
            $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId()); $this->assertResponseIsSuccessful();
            $this->assertArrayNotHasKey('acceptedPrice', $this->body()); $this->assertArrayNotHasKey('provisionalPricing', $this->body());
        }
    }
    public function testAcceptedPriceDoesNotReleaseTheCentralLifecycleBoundary(): void
    {
        $s = $this->scope(); $review = $this->review($s['r']->getId()); $this->accept($s['r']->getId(), $review); $this->assertResponseIsSuccessful();
        $r = self::getContainer()->get('doctrine')->getManager()->find(\App\Entity\Reservation::class, $s['r']->getId());
        $this->expectException(\App\Fleet\Exception\InvalidReservationTransitionException::class);
        self::getContainer()->get(\App\Fleet\ReservationLifecycleManager::class)->transition($r, 'confirmed');
    }
    #[DataProvider('concurrentChanges')]
    public function testAcceptanceUsesCommittedEvidenceDespiteAnOlderSnapshot(string $change): void
    {
        $s = $this->scope(); $p = new RentalPolicy($s['company']); $this->em->persist($p); $this->em->flush();
        $headers = ['HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId()];
        $service = self::getContainer()->get(\App\Service\WorkspaceRentalQuotePreview::class);
        $request = \Symfony\Component\HttpFoundation\Request::create('/review', 'POST', server: $headers, content: '{"expectedVersion":1}');
        $review = $service->preview($s['user'], $request, $s['r']->getId());
        $request = \Symfony\Component\HttpFoundation\Request::create('/accept', 'POST', server: $headers, content: json_encode(['expectedVersion' => 1, 'reviewedQuote' => $review, 'reason' => 'Reviewed agreed booking price']));
        $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test'); $first->beginTransaction();
        try {
            $this->assertSame(0, (int) $first->fetchOne('SELECT COUNT(*) FROM rental_price_acceptance'));
            if ($change === 'policy') $second->update('rental_policy', ['version' => 2], ['company_id' => $s['company']->getId()]);
            else {
                $second->beginTransaction();
                $second->insert('rental_price_acceptance', ['reservation_id' => $s['r']->getId(), 'actor_user_id' => $s['user']->getId(), 'company_id' => $s['company']->getId(),
                    'bureau_id' => $s['agency']->getId(), 'reason' => 'Reviewed agreed booking price', 'snapshot' => json_encode($review), 'accepted_at' => '2026-12-20 10:00:00']);
                $second->update('reservation', ['workspace_draft_version' => 2, 'active_price_acceptance_id' => (int) $second->lastInsertId()], ['id' => $s['r']->getId()]); $second->commit();
            }
            $this->assertSame(0, (int) $first->fetchOne('SELECT COUNT(*) FROM rental_price_acceptance'));
            try {
                $result = $service->preview($s['user'], $request, $s['r']->getId(), true);
                if ($change === 'policy') $this->fail('An obsolete policy version was accepted.');
                $this->assertSame($review, $result['snapshot']);
            } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
                if ($change !== 'policy') throw $e;
                $this->assertTrue(true);
            }
        } finally { while ($first->isTransactionActive()) $first->rollBack(); $second->close(); }
        $this->assertSame($change === 'policy' ? 0 : 1, (int) $first->fetchOne('SELECT COUNT(*) FROM rental_price_acceptance'));
    }
    public static function concurrentChanges(): iterable { yield ['policy']; yield ['acceptance']; }

    public function testLegacyResetCannotErasePriceEvidenceAfterOtherMarkersAreRemoved(): void
    {
        $s = $this->scope(); $review = $this->review($s['r']->getId()); $this->accept($s['r']->getId(), $review); $this->assertResponseIsSuccessful();
        $this->db()->executeStatement('DELETE FROM agency_membership'); $this->db()->executeStatement('DELETE FROM company_membership');
        $this->db()->executeStatement('UPDATE workspace_mode_state SET enabled = 0, activated_at = NULL');
        $this->db()->executeStatement('UPDATE utilisateur SET scoped_access_enabled = 0');
        $command = new \App\Command\SetupClientCommand($this->db(), self::getContainer()->get(\Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface::class), self::$kernel);
        $tester = new \Symfony\Component\Console\Tester\CommandTester($command);
        $this->assertSame(\Symfony\Component\Console\Command\Command::FAILURE, $tester->execute(['--admin-email' => 'reset@test.local', '--admin-password' => 'Password123', '--force' => true], ['interactive' => false]));
        $this->assertStringContainsString('legacy reset is disabled', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_price_acceptance'));
    }

    public function testInconsistentEvidenceScopeCannotExposeOrReplayItsSnapshot(): void
    {
        $s = $this->scope(); $review = $this->review($s['r']->getId()); $this->accept($s['r']->getId(), $review); $this->assertResponseIsSuccessful();
        $this->db()->update('rental_price_acceptance', ['company_id' => $s['other']->getId()], ['reservation_id' => $s['r']->getId()]);
        $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId()); $this->assertResponseIsSuccessful(); $this->assertArrayNotHasKey('acceptedPrice', $this->body());
        $this->accept($s['r']->getId(), $review); $this->assertResponseStatusCodeSame(409);
    }

    public function testDowngradeCannotDiscardAcceptedPrice(): void
    {
        $s = $this->scope(); $review = $this->review($s['r']->getId()); $this->accept($s['r']->getId(), $review); $this->assertResponseIsSuccessful();
        require_once dirname(__DIR__, 2).'/src/Migrations/Version20261220165249.php';
        $migration = new \DoctrineMigrations\Version20261220165249($this->db(), new \Psr\Log\NullLogger());
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class); $migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
}
