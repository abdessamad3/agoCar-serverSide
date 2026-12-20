<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Entity\TarifSaisonnier;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkspaceSeasonalPricingTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(array $roles = ['manager']): array
    {
        $company = $this->company('A'); $other = $this->company('B');
        $agency = $this->agency($company, 'A1'); $foreign = $this->agency($other, 'B1'); $sibling = $this->agency($company, 'A2');
        $user = $this->makeUser('seasonal@test.local', ['ROLE_USER'], $foreign);
        $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, $roles);
        $car = $this->makeVoiture($agency, 'LOCAL-PRICE'); $foreignCar = $this->makeVoiture($foreign, 'FOREIGN-PRICE');
        $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('agency', 'foreign', 'sibling', 'member', 'assignment', 'car', 'foreignCar');
    }
    private function profile(array $extra = []): array { return array_replace(['libelle' => 'Summer', 'dateDebut' => '2027-06-01', 'dateFin' => '2027-06-30', 'typeAjustement' => 'percentage', 'valeur' => '20.00'], $extra); }
    private function write(string $method, string $url, array $data): void { $this->httpClient->request($method, $url, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode((object) $data)); }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function preview(int $id): void { $this->httpClient->request('GET', '/api/tarif-saisonnier/preview/'.$id.'?date=2027-06-10'); }
    private function rule($agency, $car = null): TarifSaisonnier
    {
        $rule = (new TarifSaisonnier())->setBureau($agency)->setVoiture($car)->setLibelle('Seed')->setDateDebut(new \DateTimeImmutable('2027-06-01'))->setDateFin(new \DateTimeImmutable('2027-06-30'))->setTypeAjustement('percentage')->setValeur('100.00')->setCreeAu(new \DateTimeImmutable());
        $this->em->persist($rule); $this->em->flush(); return $rule;
    }
    public function testOwnedPreviewPrecedenceAndNoRepricing(): void
    {
        $s = $this->scope(); $client = $this->makeClientEntity('Client'); $client->setBureau($s['agency']); $this->em->flush();
        $rental = $this->makeReservation($s['car'], $client); $rental->setPrixParJour('180.00'); $this->em->flush();
        $this->rule(null); $this->rule($s['foreign']);
        $this->write('POST', '/api/tarif-saisonnier', $this->profile()); $this->assertResponseStatusCodeSame(201);
        $this->preview($s['car']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame('300.00', $this->body()['effectiveDailyPrice']);
        $this->write('POST', '/api/tarif-saisonnier', $this->profile(['voitureId' => $s['car']->getId(), 'typeAjustement' => 'fixed', 'valeur' => '-30.00'])); $this->assertResponseStatusCodeSame(201);
        $this->preview($s['car']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame('220.00', $this->body()['effectiveDailyPrice']);
        $this->assertSame('preview_only', $this->body()['status']);
        $this->assertSame('180.00', $this->db()->fetchOne('SELECT prix_par_jour FROM reservation WHERE id = ?', [$rental->getId()]));
        $this->assertSame('500.00', $this->db()->fetchOne('SELECT total FROM reservation WHERE id = ?', [$rental->getId()]));
    }
    public function testForeignSiblingUnassignedAndCorruptRecordsAreHidden(): void
    {
        $s = $this->scope(); $own = $this->rule($s['agency']); $ids = [$this->rule(null)->getId(), $this->rule($s['foreign'])->getId(), $this->rule($s['sibling'])->getId(), $this->rule($s['agency'], $s['foreignCar'])->getId()];
        $this->httpClient->request('GET', '/api/tarif-saisonnier?bureauId='.$s['foreign']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame([$own->getId()], array_column($this->data(), 'id')); $this->assertSame(1, $this->body()['meta']['total']);
        foreach ($ids as $id) { $this->httpClient->request('GET', '/api/tarif-saisonnier/'.$id); $this->assertResponseStatusCodeSame(404); }
        $this->preview($s['foreignCar']->getId()); $this->assertResponseStatusCodeSame(404);
        $this->write('POST', '/api/tarif-saisonnier', $this->profile(['voitureId' => $s['foreignCar']->getId()])); $this->assertResponseStatusCodeSame(404);
    }
    public function testOverlapVersionNoOpAndArchive(): void
    {
        $s = $this->scope(); $this->write('POST', '/api/tarif-saisonnier', $this->profile()); $this->assertResponseStatusCodeSame(201); $id = $this->body()['id'];
        $this->write('POST', '/api/tarif-saisonnier', $this->profile()); $this->assertResponseStatusCodeSame(409);
        $this->write('PUT', '/api/tarif-saisonnier/'.$id, ['valeur' => '25.00']); $this->assertResponseStatusCodeSame(428);
        $this->write('PUT', '/api/tarif-saisonnier/'.$id, ['expectedVersion' => 1, 'valeur' => '25.00']); $this->assertResponseIsSuccessful(); $this->assertSame(2, $this->body()['version']);
        $this->write('PUT', '/api/tarif-saisonnier/'.$id, ['expectedVersion' => 1, 'libelle' => 'Stale']); $this->assertResponseStatusCodeSame(409);
        $this->write('PUT', '/api/tarif-saisonnier/'.$id, ['expectedVersion' => 2, 'valeur' => '25.00']); $this->assertResponseIsSuccessful(); $this->assertSame(2, $this->body()['version']);
        $this->assertSame(2, (int) $this->db()->fetchOne("SELECT COUNT(*) FROM activity_log WHERE entity_type = 'TarifSaisonnier'"));
        $this->write('DELETE', '/api/tarif-saisonnier/'.$id, ['expectedVersion' => 2]); $this->assertResponseStatusCodeSame(204);
        $this->assertNotNull($this->db()->fetchOne('SELECT deleted_at FROM tarif_saisonnier WHERE id = ?', [$id]));
        $this->preview($s['car']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame('250.00', $this->body()['effectiveDailyPrice']);
    }
    public function testPermissionsDenialAndLiveRevocation(): void
    {
        $s = $this->scope(['employee']); $this->preview($s['car']->getId()); $this->assertResponseIsSuccessful();
        $this->write('POST', '/api/tarif-saisonnier', $this->profile()); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['allowed_permissions' => json_encode(['pricing.manage'])], ['id' => $s['assignment']->getId()]);
        $this->write('POST', '/api/tarif-saisonnier', $this->profile()); $this->assertResponseStatusCodeSame(201);
        $this->db()->update('company_membership', ['denied_permissions' => json_encode(['vehicle.view'])], ['id' => $s['member']->getId()]);
        $this->preview($s['car']->getId()); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['active' => 0], ['id' => $s['assignment']->getId()]);
        $this->write('POST', '/api/tarif-saisonnier', $this->profile()); $this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('invalidFields')]
    public function testInvalidInputCreatesNothing(array $data): void
    {
        $this->scope(); $this->write('POST', '/api/tarif-saisonnier', $this->profile($data)); $this->assertResponseStatusCodeSame(422);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM tarif_saisonnier'));
    }
    public static function invalidFields(): iterable
    {
        foreach ([['libelle' => ' '], ['dateDebut' => '2027-02-30'], ['dateDebut' => "2027-01-01\0"], ['dateDebut' => '0000-01-01'], ['dateFin' => '2027-05-01'], ['actif' => 1], ['typeAjustement' => 'unknown'], ['valeur' => '1.001'], ['valeur' => 1.5], ['valeur' => '1e4'], ['bureauId' => 1], ['companyId' => 1], ['voitureId' => '1']] as $data) yield [$data];
    }
    public function testAmbiguityAndAuditFailure(): void
    {
        $s = $this->scope(); $this->rule($s['agency']); $this->rule($s['agency']); $this->preview($s['car']->getId()); $this->assertResponseStatusCodeSame(409);
    }
    public function testDeletingVehicleCannotTurnItsSpecificRuleIntoAnAgencyWideRule(): void
    {
        $s = $this->scope(); $this->rule($s['agency'], $s['car']);
        $this->expectException(\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException::class);
        $this->db()->delete('voiture', ['id' => $s['car']->getId()]);
    }
    public function testDowngradeRefusesToErasePricingOwnership(): void
    {
        $s = $this->scope(); $this->rule($s['agency']);
        require_once dirname(__DIR__, 2).'/src/Migrations/Version20261220141741.php';
        $migration = new \DoctrineMigrations\Version20261220141741($this->db(), new \Psr\Log\NullLogger());
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    public function testStaleTransactionCannotOverwriteCommittedRuleVersion(): void
    {
        $s = $this->scope(); $rule = $this->rule($s['agency']);
        $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test'); $first->beginTransaction();
        try {
            $this->assertSame(1, (int) $first->fetchOne('SELECT workspace_version FROM tarif_saisonnier WHERE id = ?', [$rule->getId()]));
            $second->update('tarif_saisonnier', ['workspace_version' => 2, 'valeur' => '30.00'], ['id' => $rule->getId()]);
            $this->assertSame(1, (int) $first->fetchOne('SELECT workspace_version FROM tarif_saisonnier WHERE id = ?', [$rule->getId()]));
            $request = \Symfony\Component\HttpFoundation\Request::create('/api/tarif-saisonnier/'.$rule->getId(), 'PUT', server: [
                'HTTP_X_COMPANY_ID' => $s['agency']->getCompany()->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId(),
            ], content: json_encode(['expectedVersion' => 1, 'valeur' => '50.00']));
            try { self::getContainer()->get(\App\Service\WorkspaceSeasonalPricing::class)->save($s['member']->getUtilisateur(), $request, $rule->getId()); $this->fail('Stale rule overwrite accepted.'); }
            catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException) { $this->assertTrue(true); }
        } finally { while ($first->isTransactionActive()) $first->rollBack(); $second->close(); }
        $this->assertSame('30.00', $first->fetchOne('SELECT valeur FROM tarif_saisonnier WHERE id = ?', [$rule->getId()]));
    }
    #[DataProvider('mutationKinds')]
    public function testUpdateAndArchiveAuditFailuresPreserveOriginalRule(bool $archive): void
    {
        $s = $this->scope(); $rule = $this->rule($s['agency']);
        $this->em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) if ($entity instanceof ActivityLog) throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->write($archive ? 'DELETE' : 'PUT', '/api/tarif-saisonnier/'.$rule->getId(), $archive ? ['expectedVersion' => 1] : ['expectedVersion' => 1, 'valeur' => '20.00']);
        $this->assertResponseStatusCodeSame(500);
        $row = $this->db()->fetchAssociative('SELECT valeur, workspace_version, deleted_at FROM tarif_saisonnier WHERE id = ?', [$rule->getId()]);
        $this->assertSame('100.00', $row['valeur']); $this->assertSame(1, (int) $row['workspace_version']); $this->assertNull($row['deleted_at']);
    }
    public static function mutationKinds(): iterable { yield [false]; yield [true]; }
    public function testPlatformAdministratorHasNoImplicitPricingAccess(): void
    {
        $s = $this->scope(); $root = $this->makeUser('pricing-root@test.local', ['ROLE_PLATFORM_ADMIN', 'ROLE_ADMIN'], null);
        $this->authenticate($this->token($root)); $this->preview($s['car']->getId()); $this->assertResponseStatusCodeSame(404);
    }

    public function testAuditFailureRollsBackRule(): void
    {
        $this->scope(); $this->em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) if ($entity instanceof ActivityLog) throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->write('POST', '/api/tarif-saisonnier', $this->profile()); $this->assertResponseStatusCodeSame(500);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM tarif_saisonnier'));
    }
}
