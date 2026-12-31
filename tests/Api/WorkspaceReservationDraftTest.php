<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Entity\TarifSaisonnier;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkspaceReservationDraftTest extends ApiTestCase
{
    use WorkspaceFixtures;

    private function scope(array $roles = ['employee']): array
    {
        $company = $this->company('A'); $other = $this->company('B');
        $agency = $this->agency($company, 'A1'); $sibling = $this->agency($company, 'A2'); $foreign = $this->agency($other, 'B1');
        $user = $this->makeUser('drafts@test.local', ['ROLE_USER'], $foreign);
        $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, $roles);
        $client = $this->makeClientEntity('Local'); $client->setBureau($agency);
        $foreignClient = $this->makeClientEntity('Foreign'); $foreignClient->setBureau($foreign);
        $siblingClient = $this->makeClientEntity('Sibling'); $siblingClient->setBureau($sibling); $this->em->flush();
        $car = $this->makeVoiture($agency, 'LOCAL-DRAFT'); $foreignCar = $this->makeVoiture($foreign, 'FOREIGN-DRAFT');
        $siblingCar = $this->makeVoiture($sibling, 'SIBLING-DRAFT');
        $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('company', 'agency', 'sibling', 'foreign', 'user', 'member', 'assignment', 'client', 'foreignClient', 'siblingClient', 'car', 'foreignCar', 'siblingCar');
    }

    private function dataFor(array $s): array
    {
        return ['clientId' => $s['client']->getId(), 'voitureId' => $s['car']->getId(),
            'dateDebut' => '2027-01-10T10:00', 'dateFin' => '2027-01-12T10:00'];
    }

    private function write(string $method, string $url, array $data): void
    {
        $this->httpClient->request($method, $url, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode((object) $data));
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }

    public function testCreationIsPendingProvisionalAuditedAndDoesNotCollectOrReserveVehicle(): void
    {
        $s = $this->scope(); $before = $this->db()->fetchAssociative('SELECT voiture_status, reservation_status FROM voiture WHERE id = ?', [$s['car']->getId()]);
        $this->write('POST', '/api/reservation?bureauId='.$s['foreign']->getId(), $this->dataFor($s)); $this->assertResponseStatusCodeSame(201);
        $body = $this->body(); $this->assertSame('pending', $body['reservationStatus']); $this->assertSame(1, $body['draftVersion']);
        $this->assertSame('review_required', $body['pricingStatus']); $this->assertSame('500.00', $body['provisionalPricing']['estimatedTotal']);
        $row = $this->db()->fetchAssociative('SELECT * FROM reservation WHERE id = ?', [$body['id']]);
        $this->assertSame('0.00', $row['total']); $this->assertSame('0.00', $row['montant_paye']);
        $this->assertSame($s['agency']->getId(), (int) $row['bureau_id']); $this->assertSame($s['user']->getId(), (int) $row['utilisateur_id']);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $this->assertSame($before, $this->db()->fetchAssociative('SELECT voiture_status, reservation_status FROM voiture WHERE id = ?', [$s['car']->getId()]));
        $this->assertSame($s['agency']->getId(), (int) $this->db()->fetchOne("SELECT bureau_id FROM activity_log WHERE entity_type = 'Reservation'"));
    }
    public function testNewCompanyCanCreateCustomerVehicleThenOnlyAPendingRequest(): void
    {
        $company=$this->company('Fresh intake');$agency=$this->agency($company,'First agency');$user=$this->makeUser('fresh-intake@test.local',['ROLE_USER'],null);$member=$this->member($company,$user);$this->assign($member,$agency,['manager']);$this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());
        $this->write('POST','/api/client',['nom'=>'Fresh customer']);$this->assertResponseStatusCodeSame(201);$clientId=$this->body()['id'];
        $this->write('POST','/api/workspaces/vehicles',['marque'=>'Dacia','modele'=>'Sandero','annee'=>2024,'kilometrageActuel'=>15000,'typeCarburant'=>'essence','prixJour'=>'250.00']);$this->assertResponseStatusCodeSame(201);$vehicleId=$this->body()['id'];$this->assertSame($agency->getId(),$this->body()['agencyId']);
        $this->write('POST','/api/reservation',['clientId'=>$clientId,'voitureId'=>$vehicleId,'dateDebut'=>'2030-01-02T10:00','dateFin'=>'2030-01-04T10:00']);$this->assertResponseStatusCodeSame(201);$created=$this->body();$this->assertSame('pending',$created['reservationStatus']);$this->assertSame('review_required',$created['pricingStatus']);$this->assertSame(1,$created['draftVersion']);
        $row=$this->db()->fetchAssociative('SELECT bureau_id,prix_par_jour,total,montant_paye,reservation_status FROM reservation WHERE id=?',[$created['id']]);$this->assertSame($agency->getId(),(int)$row['bureau_id']);$this->assertSame('250.00',$row['prix_par_jour']);$this->assertSame('0.00',$row['total']);$this->assertSame('0.00',$row['montant_paye']);$this->assertSame('pending',$row['reservation_status']);$this->assertSame('brouillon',$this->db()->fetchOne('SELECT voiture_status FROM voiture WHERE id=?',[$vehicleId]));
        foreach(['paiement','financial_account_entry','rental_price_acceptance','rental_confirmation'] as $table)$this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
        $this->httpClient->request('GET','/api/reservation/'.$created['id']);$this->assertResponseIsSuccessful();$this->assertSame($agency->getId(),$this->body()['bureau']);$this->assertFalse($this->body()['amountsVisible']);$this->assertArrayNotHasKey('total',$this->body());
    }

    public function testPendingRequestsCanOverlapWithoutCancellingEachOtherOrCreatingDebt(): void
    {
        $s = $this->scope(['manager']);
        for ($i = 0; $i < 2; $i++) { $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(201); }
        $this->assertSame(['pending', 'pending'], $this->db()->fetchFirstColumn('SELECT reservation_status FROM reservation ORDER BY id'));
        $this->httpClient->request('GET', '/api/client/debtors'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseIsSuccessful();
        $this->assertFalse($this->data()[0]['amountsVisible']); $this->assertArrayNotHasKey('total', $this->data()[0]);
        $this->assertSame('review_required', $this->data()[0]['pricingStatus']);
    }

    public function testPartialUpdateUsesVersionAndPreservesRateAfterVehiclePriceChange(): void
    {
        $s = $this->scope(); $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(201); $id = $this->body()['id'];
        $this->db()->update('voiture', ['prix_jour' => '900.00'], ['id' => $s['car']->getId()]);
        $this->write('PUT', '/api/reservation/'.$id, ['expectedVersion' => 1, 'dateFin' => '2027-01-13T10:00', 'lieuRetour' => 'Office']);
        $this->assertResponseIsSuccessful(); $this->assertSame(2, $this->body()['draftVersion']);
        $this->assertSame('250.00', $this->body()['provisionalPricing']['prixParJour']); $this->assertSame('750.00', $this->body()['provisionalPricing']['estimatedTotal']);
        $this->write('PUT', '/api/reservation/'.$id, ['expectedVersion' => 1, 'lieuRetour' => 'Stale overwrite']); $this->assertResponseStatusCodeSame(409);
        $this->assertSame('Office', $this->db()->fetchOne('SELECT lieu_retour FROM reservation WHERE id = ?', [$id]));
        $this->assertSame(2, (int) $this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type = 'Reservation'"));
    }

    public function testMissingVersionAndIdenticalRetryCannotSilentlyOverwriteOrDuplicateHistory(): void
    {
        $s = $this->scope(); $this->write('POST', '/api/reservation', $this->dataFor($s)); $id = $this->body()['id'];
        $this->write('PUT', '/api/reservation/'.$id, ['lieuRetour' => 'No version']); $this->assertResponseStatusCodeSame(428);
        $this->write('PUT', '/api/reservation/'.$id, ['expectedVersion' => 1]); $this->assertResponseIsSuccessful(); $this->assertSame(1, $this->body()['draftVersion']);
        $this->write('PUT', '/api/reservation/'.$id, ['expectedVersion' => 1, 'lieuRetour' => '   ']); $this->assertResponseIsSuccessful(); $this->assertSame(1, $this->body()['draftVersion']);
        $this->assertSame(1, (int) $this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type = 'Reservation'"));
    }

    public function testForeignAndSiblingBindingsCannotBeCreatedOrAssigned(): void
    {
        $s = $this->scope(); $data = $this->dataFor($s);
        foreach ([['clientId', $s['foreignClient']->getId()], ['clientId', $s['siblingClient']->getId()],
            ['voitureId', $s['foreignCar']->getId()], ['voitureId', $s['siblingCar']->getId()], ['clientId', 9999999]] as [$field, $id]) {
            $this->write('POST', '/api/reservation', array_replace($data, [$field => $id])); $this->assertResponseStatusCodeSame(404);
        }
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM reservation'));
        $this->write('POST', '/api/reservation', $data); $id = $this->body()['id'];
        $this->write('PUT', '/api/reservation/'.$id, ['expectedVersion' => 1, 'clientId' => $s['foreignClient']->getId()]); $this->assertResponseStatusCodeSame(404);
        $this->assertSame($s['client']->getId(), (int) $this->db()->fetchOne('SELECT client_id FROM reservation WHERE id = ?', [$id]));
    }

    public function testForeignSourceAndExistingOperationalRecordCannotBeEditedAsDraft(): void
    {
        $s = $this->scope(); $foreign = $this->makeReservation($s['foreignCar'], $s['foreignClient']); $existing = $this->makeReservation($s['car'], $s['client']);
        $this->write('PUT', '/api/reservation/'.$foreign->getId(), ['expectedVersion' => 1, 'lieuRetour' => 'Bad']); $this->assertResponseStatusCodeSame(404);
        $this->write('PUT', '/api/reservation/'.$existing->getId(), ['expectedVersion' => 1, 'lieuRetour' => 'Bad']); $this->assertResponseStatusCodeSame(409);
    }

    #[DataProvider('forbiddenFields')]
    public function testBodyCannotSetAuthorityStatusMoneyOrUnconvertedRelations(string $field): void
    {
        $s = $this->scope(); $this->write('POST', '/api/reservation', array_merge($this->dataFor($s), [$field => 1]));
        $this->assertResponseStatusCodeSame(422); $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM reservation'));
    }

    public static function forbiddenFields(): iterable
    {
        foreach (['bureauId', 'companyId', 'utilisateurId', 'reservationStatus', 'total', 'prixParJour', 'montantPaye', 'modePaiement', 'accessoireIds', 'deuxiemeChauffeur'] as $field) yield [$field];
    }

    #[DataProvider('invalidInputs')]
    public function testInvalidInputCannotCreateRecordOrHistory(array $overrides): void
    {
        $s = $this->scope(); $this->write('POST', '/api/reservation', array_replace($this->dataFor($s), $overrides));
        $this->assertResponseStatusCodeSame(422); $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM reservation'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }
    public static function invalidInputs(): iterable
    {
        yield [['clientId' => '1']]; yield [['voitureId' => 0]]; yield [['dateDebut' => '2027-02-30']];
        yield [['dateFin' => '2027-01-09']]; yield [['dateFin' => '2027-01-10T10:00']];
        yield [['dateDebut' => 'tomorrow']]; yield [['lieuRetour' => ['array']]]; yield [['expectedVersion' => 1]];
    }

    public function testConfirmedOverlapIsRejectedButPreparationBoundaryIsAccepted(): void
    {
        $s = $this->scope(); $confirmed = $this->makeReservation($s['car'], $s['client'], 'confirmee');
        $this->db()->update('reservation', ['date_debut' => '2027-01-10 10:00:00', 'date_fin' => '2027-01-12 10:00:00'], ['id' => $confirmed->getId()]);
        $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(409);
        $data = $this->dataFor($s); $data['dateDebut'] = '2027-01-12T10:59:59'; $data['dateFin'] = '2027-01-13T10:00';
        $this->write('POST', '/api/reservation', $data); $this->assertResponseStatusCodeSame(409);
        $data['dateDebut'] = '2027-01-12T11:00'; $data['dateFin'] = '2027-01-13T10:00';
        $this->write('POST', '/api/reservation', $data); $this->assertResponseStatusCodeSame(201);
    }

    public function testCommittedBookingChangeCannotBeMissedByAnOlderSnapshot(): void
    {
        $s = $this->scope(); $confirmed = $this->makeReservation($s['car'], $s['client'], 'confirmed');
        $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test'); $first->beginTransaction();
        try {
            $old = $first->fetchOne('SELECT date_fin FROM reservation WHERE id = ?', [$confirmed->getId()]);
            $second->update('reservation', ['date_debut' => '2027-01-09 10:00:00', 'date_fin' => '2027-01-10 10:00:00'], ['id' => $confirmed->getId()]);
            $this->assertSame($old, $first->fetchOne('SELECT date_fin FROM reservation WHERE id = ?', [$confirmed->getId()]));
            $data = $this->dataFor($s); $data['dateDebut'] = '2027-01-10T10:59:59';
            $request = \Symfony\Component\HttpFoundation\Request::create('/api/reservation', 'POST', server: [
                'HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId(),
            ], content: json_encode($data));
            try { self::getContainer()->get(\App\Service\WorkspaceReservationDrafts::class)->save($s['user'], $request); $this->fail('Committed preparation conflict was missed.'); }
            catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException) { $this->assertTrue(true); }
        } finally { while ($first->isTransactionActive()) $first->rollBack(); $second->close(); }
        $this->assertSame(1, (int) $first->fetchOne('SELECT COUNT(*) FROM reservation'));
    }

    public function testPermissionDenialAndRevocationApplyWithSameJwt(): void
    {
        $s = $this->scope(['accountant']); $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['allowed_permissions' => json_encode(['rental.create'])], ['id' => $s['assignment']->getId()]);
        $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(201);
        $this->db()->update('company_membership', ['denied_permissions' => json_encode(['customer.view'])], ['id' => $s['member']->getId()]);
        $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['active' => 0], ['id' => $s['assignment']->getId()]);
        $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(404);
    }

    public function testMissingAgencyHeaderCannotCreate(): void
    {
        $s = $this->scope(); $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', '');
        $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(400);
    }

    public function testBaseQuoteUsesIntegerMoneyAndDoesNotApplyUnscopedSeasonalRules(): void
    {
        $s = $this->scope(); $this->db()->update('voiture', ['prix_jour' => '19.99'], ['id' => $s['car']->getId()]);
        $rule = (new TarifSaisonnier())->setLibelle('Unscoped global rule')->setDateDebut(new \DateTimeImmutable('2027-01-01'))
            ->setDateFin(new \DateTimeImmutable('2027-01-31'))->setTypeAjustement(TarifSaisonnier::TYPE_PERCENTAGE)->setValeur('500.00')->setCreeAu(new \DateTimeImmutable());
        $this->em->persist($rule); $this->em->flush();
        $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(201);
        $this->assertSame('39.98', $this->body()['provisionalPricing']['estimatedTotal']);
        $this->assertSame('base_rate_only', $this->body()['provisionalPricing']['basis']);
    }

    public function testDraftDetailsExposeVersionAndProvisionalQuoteWithoutPostingAmounts(): void
    {
        $s = $this->scope(); $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(201); $id = $this->body()['id'];
        $this->httpClient->request('GET', '/api/reservation/'.$id); $this->assertResponseIsSuccessful();
        $this->assertSame(1, $this->body()['draftVersion']); $this->assertSame('500.00', $this->body()['provisionalPricing']['estimatedTotal']);
        $this->assertArrayNotHasKey('total', $this->body()); $this->assertFalse($this->body()['amountsVisible']);
        $this->db()->update('company_membership', ['denied_permissions' => json_encode(['vehicle.view'])], ['id' => $s['member']->getId()]);
        $this->httpClient->request('GET', '/api/reservation/'.$id); $this->assertResponseIsSuccessful(); $this->assertArrayNotHasKey('provisionalPricing', $this->body());
        $this->db()->update('company_membership', ['denied_permissions' => json_encode(['rental.create', 'rental.update'])], ['id' => $s['member']->getId()]);
        $this->httpClient->request('GET', '/api/reservation/'.$id); $this->assertResponseIsSuccessful(); $this->assertArrayNotHasKey('provisionalPricing', $this->body());
    }

    public function testPostedAmountsAndArchivedSourceRelationsCannotEnterDraftEditor(): void
    {
        $s = $this->scope(); $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(201); $id = $this->body()['id'];
        foreach ([['total' => '1.00'], ['total' => '0.00', 'montant_paye' => '1.00']] as $values) {
            $this->db()->update('reservation', $values, ['id' => $id]);
            $this->write('PUT', '/api/reservation/'.$id, ['expectedVersion' => 1, 'lieuRetour' => 'Forbidden']); $this->assertResponseStatusCodeSame(409);
        }
        $this->db()->update('reservation', ['montant_paye' => '0.00'], ['id' => $id]);
        $this->db()->update('client', ['deleted_at' => '2026-01-01 00:00:00'], ['id' => $s['client']->getId()]);
        $this->write('PUT', '/api/reservation/'.$id, ['expectedVersion' => 1, 'lieuRetour' => 'Forbidden']); $this->assertResponseStatusCodeSame(404);
        $this->assertNull($this->db()->fetchOne('SELECT lieu_retour FROM reservation WHERE id = ?', [$id]));
    }

    public function testDowngradeCannotRemoveUnpricedRequestBoundary(): void
    {
        $s = $this->scope(); $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(201);
        require_once dirname(__DIR__, 2).'/src/Migrations/Version20261220110153.php';
        $migration = new \DoctrineMigrations\Version20261220110153($this->db(), new \Psr\Log\NullLogger());
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down(new \Doctrine\DBAL\Schema\Schema());
    }

    public function testChangingVehicleSnapshotsNewRateAndOldPriceIsNotReused(): void
    {
        $s = $this->scope(); $newCar = $this->makeVoiture($s['agency'], 'SECOND-LOCAL-DRAFT'); $newCar->setPrixJour('120.00'); $this->em->flush();
        $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(201); $id = $this->body()['id'];
        $this->write('PUT', '/api/reservation/'.$id, ['expectedVersion' => 1, 'voitureId' => $newCar->getId()]); $this->assertResponseIsSuccessful();
        $this->assertSame('120.00', $this->body()['provisionalPricing']['prixParJour']); $this->assertSame('240.00', $this->body()['provisionalPricing']['estimatedTotal']);
    }

    public function testOversizedQuoteCannotCreateDraftOrHistory(): void
    {
        $s = $this->scope(); $this->db()->update('voiture', ['prix_jour' => '99999999.99'], ['id' => $s['car']->getId()]);
        $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(422);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM reservation'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }

    public function testUnpricedWorkspaceRequestCannotEnterLegacyConfirmationOrCancellation(): void
    {
        $s = $this->scope(); $draft = $this->makeReservation($s['car'], $s['client'], 'pending');
        $draft->setWorkspaceDraftVersion(1)->setTotal('0.00'); $this->em->flush();
        $manager = self::getContainer()->get(\App\Fleet\ReservationLifecycleManager::class);
        foreach (['confirmed', 'en_cours', 'annulee'] as $status) {
            try { $manager->transition($draft, $status); $this->fail('Unpriced workspace request left review.'); }
            catch (\App\Fleet\Exception\InvalidReservationTransitionException) { $this->assertSame('pending', $draft->getReservationStatus()); }
        }
        $this->assertSame('pending', $this->db()->fetchOne('SELECT reservation_status FROM reservation WHERE id = ?', [$draft->getId()]));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }

    public function testCommittedVersionCannotBeOverwrittenThroughAnOlderRepeatableReadSnapshot(): void
    {
        $s = $this->scope(); $draft = $this->makeReservation($s['car'], $s['client'], 'pending');
        $draft->setWorkspaceDraftVersion(1)->setTotal('0.00')->setPrixParJour('250.00')->setBureau($s['agency'])->setUtilisateur($s['user']); $this->em->flush();
        $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test');
        $first->beginTransaction();
        try {
            $this->assertSame(1, (int) $first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$draft->getId()]));
            $second->update('reservation', ['workspace_draft_version' => 2, 'lieu_retour' => 'Committed winner'], ['id' => $draft->getId()]);
            $this->assertSame(1, (int) $first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$draft->getId()]));
            $request = \Symfony\Component\HttpFoundation\Request::create('/api/reservation/'.$draft->getId(), 'PUT', server: [
                'HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId(),
            ], content: json_encode(['expectedVersion' => 1, 'lieuRetour' => 'Stale overwrite']));
            try {
                self::getContainer()->get(\App\Service\WorkspaceReservationDrafts::class)->save($s['user'], $request, $draft->getId());
                $this->fail('A stale transaction overwrote the committed version.');
            } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException) { $this->assertTrue(true); }
        } finally {
            while ($first->isTransactionActive()) $first->rollBack();
            $second->close();
        }
        $this->assertSame('Committed winner', $first->fetchOne('SELECT lieu_retour FROM reservation WHERE id = ?', [$draft->getId()]));
        $this->assertSame(2, (int) $first->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$draft->getId()]));
    }

    public function testRevokedPlatformRoleCannotBeReadFromAnOlderTransactionSnapshot(): void
    {
        $company = $this->company('Provisioning');
        $actor = $this->makeUser('snapshot-root@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('snapshot-target@test.local', ['ROLE_USER'], null);
        $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test');
        $first->beginTransaction();
        try {
            $old = $first->fetchOne('SELECT roles FROM utilisateur WHERE id = ?', [$actor->getId()]);
            $second->update('utilisateur', ['roles' => json_encode(['ROLE_USER'])], ['id' => $actor->getId()]);
            $this->assertSame($old, $first->fetchOne('SELECT roles FROM utilisateur WHERE id = ?', [$actor->getId()]));
            try {
                self::getContainer()->get(\App\Security\Workspace\MembershipProvisioner::class)->provision($actor, $company, $target, ['reason' => 'Must reject stale authority', 'owner' => true]);
                $this->fail('A stale transaction granted revoked platform authority.');
            } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) { $this->assertTrue(true); }
        } finally {
            while ($first->isTransactionActive()) $first->rollBack();
            $second->close();
        }
        $this->assertSame(0, (int) $first->fetchOne('SELECT COUNT(*) FROM company_membership'));
    }

    public function testMaintenanceDoesNotSilentlyBlockRequestButRetiredVehicleDoes(): void
    {
        $s = $this->scope(); $this->db()->update('voiture', ['voiture_status' => 'maintenance'], ['id' => $s['car']->getId()]);
        $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(201);
        $this->db()->update('voiture', ['voiture_status' => 'vendu'], ['id' => $s['car']->getId()]);
        $this->write('POST', '/api/reservation', $this->dataFor($s)); $this->assertResponseStatusCodeSame(409);
    }

    #[DataProvider('mutationKinds')]
    public function testAuditFailureRollsBackDraftCreationOrEdit(bool $editing): void
    {
        $s = $this->scope(); $id = null;
        if ($editing) {
            $draft = $this->makeReservation($s['car'], $s['client'], 'pending');
            $draft->setWorkspaceDraftVersion(1)->setTotal('0.00')->setPrixParJour('250.00')->setBureau($s['agency'])->setUtilisateur($s['user']);
            $this->em->flush(); $id = $draft->getId();
        }
        $manager = self::getContainer()->get('doctrine')->getManager();
        $manager->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void
            {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
                    if ($entity instanceof ActivityLog && $entity->getEntityType() === 'Reservation') throw new \RuntimeException('History unavailable');
                }
            }
        });
        $this->write($editing ? 'PUT' : 'POST', $editing ? '/api/reservation/'.$id : '/api/reservation', $editing ? ['expectedVersion' => 1, 'lieuRetour' => 'Must roll back'] : $this->dataFor($s));
        $this->assertResponseStatusCodeSame(500);
        $this->assertSame($editing ? 1 : 0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM reservation'));
        if ($editing) { $this->assertNull($this->db()->fetchOne('SELECT lieu_retour FROM reservation WHERE id = ?', [$id])); $this->assertSame(1, (int) $this->db()->fetchOne('SELECT workspace_draft_version FROM reservation WHERE id = ?', [$id])); }
    }
    public static function mutationKinds(): iterable { yield [false]; yield [true]; }
}
