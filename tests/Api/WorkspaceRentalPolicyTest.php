<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\RentalPolicyChange;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkspaceRentalPolicyTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(array $roles = ['manager'], bool $owner = false): array
    {
        $company = $this->company('A'); $other = $this->company('B');
        $agency = $this->agency($company, 'A1'); $sibling = $this->agency($company, 'A2'); $foreign = $this->agency($other, 'B1');
        $user = $this->makeUser('policy@test.local', ['ROLE_USER'], $foreign);
        $member = $this->member($company, $user, $owner); $assignment = $this->assign($member, $agency, $roles);
        $root = $this->makeUser('policy-root@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('company', 'other', 'agency', 'sibling', 'foreign', 'user', 'member', 'assignment', 'root');
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function write(array $data, ?int $company = null): void
    {
        $this->httpClient->request('PUT', $company === null ? '/api/workspaces/rental-policy' : '/api/platform/companies/'.$company.'/rental-policy', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode((object) $data));
    }
    private function read(): void { $this->httpClient->request('GET', '/api/workspaces/rental-policy'); }

    public function testDefaultSettingsAreIndependentAndReadDoesNotCreateRows(): void
    {
        $this->scope(); $this->read(); $this->assertResponseIsSuccessful(); $p = $this->body()['effective'];
        $this->assertSame(1, $p['minimumRentalDays']); $this->assertSame(0, $p['minimumAdvanceHours']);
        $this->assertSame(60, $p['preparationMinutes']); $this->assertSame(60, $p['lateGraceMinutes']);
        $this->assertFalse($p['bookingExtraHoursEnabled']); $this->assertFalse($p['lateHoursEnabled']);
        $this->assertSame('0.00', $p['bookingHourlyPrice']); $this->assertSame('0.00', $p['lateHourlyPrice']);
        $this->assertSame('0.00', $p['excessKmPrice']); $this->assertSame(0, $this->body()['companyVersion']);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_policy'));
    }
    public function testManagerCanOnlySetDelegatedValuesInsideAssignedAgency(): void
    {
        $s = $this->scope();
        $this->write(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumAdvanceHours' => 48, 'lateGraceMinutes' => 0, 'excessKmPrice' => '1.20']]);
        $this->assertResponseIsSuccessful(); $this->assertSame(48, $this->body()['effective']['minimumAdvanceHours']);
        $this->assertSame(60, $this->body()['effective']['preparationMinutes']); $this->assertSame(0, $this->body()['effective']['lateGraceMinutes']);
        $this->assertSame(1, $this->body()['agencyVersion']);
        $this->write(['scope' => 'company', 'expectedVersion' => 0, 'values' => ['minimumRentalDays' => 2]]); $this->assertResponseStatusCodeSame(403);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $s['sibling']->getId()); $this->read(); $this->assertResponseStatusCodeSame(404);
    }
    public function testCompanyOwnerOverridesAndAgencyOverridesHaveExplicitPrecedence(): void
    {
        $s = $this->scope(['manager'], true);
        $this->write(['scope' => 'company', 'expectedVersion' => 0, 'values' => ['minimumRentalDays' => 2]]); $this->assertResponseIsSuccessful();
        $this->write(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumRentalDays' => 3]]); $this->assertResponseIsSuccessful();
        $this->assertSame(3, $this->body()['effective']['minimumRentalDays']); $this->assertSame('agency', $this->body()['sources']['minimumRentalDays']);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $s['sibling']->getId()); $this->read(); $this->assertResponseIsSuccessful();
        $this->assertSame(2, $this->body()['effective']['minimumRentalDays']); $this->assertSame('company', $this->body()['sources']['minimumRentalDays']);
    }
    public function testPlatformControlsHourSwitchesPricesAndBoundsWithoutTenantMembership(): void
    {
        $s = $this->scope(); $tenantToken = $this->token($s['user']); $this->authenticate($this->token($s['root']));
        $this->write(['expectedVersion' => 0, 'reason' => 'Company request', 'values' => ['bookingExtraHoursEnabled' => true, 'bookingHourlyPrice' => '50.00'],
            'delegation' => ['minimumAdvanceHours' => ['min' => 24, 'max' => 72]]], $s['company']->getId()); $this->assertResponseIsSuccessful();
        $this->authenticate($tenantToken);
        $this->write(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumAdvanceHours' => 12]]); $this->assertResponseStatusCodeSame(403);
        $this->write(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumAdvanceHours' => 48]]); $this->assertResponseIsSuccessful();
        $this->assertTrue($this->body()['effective']['bookingExtraHoursEnabled']); $this->assertFalse($this->body()['effective']['lateHoursEnabled']);
        $this->assertSame('50.00', $this->body()['effective']['bookingHourlyPrice']);
        $this->write(['scope' => 'agency', 'expectedVersion' => 1, 'values' => ['lateHoursEnabled' => true]]); $this->assertResponseStatusCodeSame(403);
    }
    public function testPlatformRevocationOfDelegationDisablesButRetainsOldOverrides(): void
    {
        $s = $this->scope(); $tenantToken = $this->token($s['user']);
        $this->write(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumAdvanceHours' => 12]]); $this->assertResponseIsSuccessful();
        $this->authenticate($this->token($s['root']));
        $this->write(['expectedVersion' => 0, 'reason' => 'Enforce minimum', 'values' => ['minimumAdvanceHours' => 48], 'delegation' => []], $s['company']->getId()); $this->assertResponseIsSuccessful();
        $this->authenticate($tenantToken); $this->read(); $this->assertResponseIsSuccessful();
        $this->assertSame(48, $this->body()['effective']['minimumAdvanceHours']); $this->assertSame(12, $this->body()['inactiveOverrides']['agency']['minimumAdvanceHours']);
        $this->assertSame(12, $this->body()['agencyOverrides']['minimumAdvanceHours']);
    }
    public function testStaleVersionsNoOpsAndResetKeys(): void
    {
        $this->scope(); $this->write(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumRentalDays' => 2]]); $this->assertResponseIsSuccessful();
        $this->write(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumRentalDays' => 3]]); $this->assertResponseStatusCodeSame(409);
        $this->write(['scope' => 'agency', 'expectedVersion' => 1, 'values' => ['minimumRentalDays' => 2]]); $this->assertResponseIsSuccessful(); $this->assertSame(1, $this->body()['agencyVersion']);
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_policy_change'));
        $this->write(['scope' => 'agency', 'expectedVersion' => 1, 'resetKeys' => ['minimumRentalDays']]); $this->assertResponseIsSuccessful();
        $this->assertSame(1, $this->body()['effective']['minimumRentalDays']); $this->assertSame(2, $this->body()['agencyVersion']);
    }
    public function testOrdinaryCompanyOwnerCannotUsePlatformConfigurationEndpoint(): void
    {
        $s = $this->scope(['manager'], true);
        $this->write(['expectedVersion' => 0, 'reason' => 'Forbidden', 'values' => ['roundHours' => true]], $s['company']->getId()); $this->assertResponseStatusCodeSame(403);
        $this->write(['scope' => 'company', 'expectedVersion' => 0, 'values' => ['roundHours' => true]]); $this->assertResponseStatusCodeSame(403);
    }
    public function testPlatformRoleRevocationWithSameJwtAppliesImmediately(): void
    {
        $s = $this->scope(); $this->authenticate($this->token($s['root']));
        $this->write(['expectedVersion' => 0, 'reason' => 'First', 'values' => ['minimumAdvanceHours' => 24]], $s['company']->getId()); $this->assertResponseIsSuccessful();
        $this->db()->update('utilisateur', ['roles' => json_encode(['ROLE_USER'])], ['id' => $s['root']->getId()]);
        $this->write(['expectedVersion' => 1, 'reason' => 'Revoked', 'values' => ['minimumAdvanceHours' => 48]], $s['company']->getId()); $this->assertResponseStatusCodeSame(403);
    }
    public function testMembershipRevocationAndExplicitDenialApply(): void
    {
        $s = $this->scope(); $this->read(); $this->assertResponseIsSuccessful();
        $this->db()->update('company_membership', ['denied_permissions' => json_encode(['policy.manage'])], ['id' => $s['member']->getId()]);
        $this->write(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumRentalDays' => 2]]); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['active' => 0], ['id' => $s['assignment']->getId()]); $this->read(); $this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('invalidPolicies')]
    public function testInvalidPlatformInputCannotPersist(array $change): void
    {
        $s = $this->scope(); $this->authenticate($this->token($s['root']));
        $this->write(array_replace(['expectedVersion' => 0, 'reason' => 'Validation'], $change), $s['company']->getId()); $this->assertResponseStatusCodeSame(422);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_policy'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_policy_change'));
    }
    public static function invalidPolicies(): iterable
    {
        foreach ([['values' => ['minimumRentalDays' => 0]], ['values' => ['minimumAdvanceHours' => -1]], ['values' => ['preparationMinutes' => '60']],
            ['values' => ['bookingExtraHoursEnabled' => 1]], ['values' => ['bookingHourlyPrice' => 1.2]], ['values' => ['timezone' => 'bad-zone']],
            ['values' => ['unknown' => 1]], ['reason' => ''], ['companyId' => 8], ['scope' => 'all'],
            ['delegation' => ['roundHours' => ['min' => 0, 'max' => 1]]], ['delegation' => ['minimumAdvanceHours' => ['min' => 48, 'max' => 12]]]] as $value) yield [$value];
    }
    public function testCommittedDelegationRevocationWinsOverAnOlderSnapshot(): void
    {
        $s = $this->scope(); $row = new \App\Entity\RentalPolicy($s['company']); $this->em->persist($row); $this->em->flush();
        $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test'); $first->beginTransaction();
        try {
            $this->assertNull($first->fetchOne('SELECT delegation FROM rental_policy WHERE company_id = ?', [$s['company']->getId()]));
            $second->update('rental_policy', ['delegation' => '[]', 'version' => 2], ['company_id' => $s['company']->getId()]);
            $this->assertNull($first->fetchOne('SELECT delegation FROM rental_policy WHERE company_id = ?', [$s['company']->getId()]));
            $request = \Symfony\Component\HttpFoundation\Request::create('/api/workspaces/rental-policy', 'PUT', server: [
                'HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId(),
            ], content: json_encode(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumRentalDays' => 2]]));
            try { self::getContainer()->get(\App\Service\WorkspaceRentalPolicies::class)->update($s['user'], $request); $this->fail('Revoked delegation was reused.'); }
            catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) { $this->assertTrue(true); }
        } finally { while ($first->isTransactionActive()) $first->rollBack(); $second->close(); }
        $this->assertSame(0, (int) $first->fetchOne('SELECT COUNT(*) FROM agency_rental_policy'));
    }
    public function testCommittedAgencyVersionCannotBeOverwrittenFromOldSnapshot(): void
    {
        $s = $this->scope(); $row = new \App\Entity\AgencyRentalPolicy($s['agency']); $row->setValues(['minimumRentalDays' => 2]); $this->em->persist($row); $this->em->flush();
        $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test'); $first->beginTransaction();
        try {
            $this->assertSame(1, (int) $first->fetchOne('SELECT version FROM agency_rental_policy WHERE bureau_id = ?', [$s['agency']->getId()]));
            $second->update('agency_rental_policy', ['version' => 2, 'policy_values' => json_encode(['minimumRentalDays' => 3])], ['bureau_id' => $s['agency']->getId()]);
            $this->assertSame(1, (int) $first->fetchOne('SELECT version FROM agency_rental_policy WHERE bureau_id = ?', [$s['agency']->getId()]));
            $request = \Symfony\Component\HttpFoundation\Request::create('/api/workspaces/rental-policy', 'PUT', server: [
                'HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId(),
            ], content: json_encode(['scope' => 'agency', 'expectedVersion' => 1, 'values' => ['minimumRentalDays' => 4]]));
            try { self::getContainer()->get(\App\Service\WorkspaceRentalPolicies::class)->update($s['user'], $request); $this->fail('Stale policy overwrite accepted.'); }
            catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException) { $this->assertTrue(true); }
        } finally { while ($first->isTransactionActive()) $first->rollBack(); $second->close(); }
        $this->assertSame(2, (int) $first->fetchOne('SELECT version FROM agency_rental_policy WHERE bureau_id = ?', [$s['agency']->getId()]));
    }
    public function testPolicyChangeDoesNotRewriteExistingRental(): void
    {
        $s = $this->scope(); $client = $this->makeClientEntity('Client'); $client->setBureau($s['agency']); $this->em->flush();
        $car = $this->makeVoiture($s['agency'], 'POLICY-SNAPSHOT'); $rental = $this->makeReservation($car, $client); $rental->setPrixParJour('180.00'); $this->em->flush();
        $this->authenticate($this->token($s['root']));
        $this->write(['expectedVersion' => 0, 'reason' => 'New agreements only', 'values' => ['bookingExtraHoursEnabled' => true, 'bookingHourlyPrice' => '50.00', 'minimumRentalDays' => 3]], $s['company']->getId()); $this->assertResponseIsSuccessful();
        $this->assertSame('180.00', $this->db()->fetchOne('SELECT prix_par_jour FROM reservation WHERE id = ?', [$rental->getId()]));
        $this->assertSame('500.00', $this->db()->fetchOne('SELECT total FROM reservation WHERE id = ?', [$rental->getId()]));
    }
    public function testPlatformCanBoundDelegatedExcessMileagePrice(): void
    {
        $s = $this->scope(); $token = $this->token($s['user']); $this->authenticate($this->token($s['root']));
        $this->write(['expectedVersion' => 0, 'reason' => 'Mileage limit', 'delegation' => ['excessKmPrice' => ['min' => '1.00', 'max' => '2.00']]], $s['company']->getId()); $this->assertResponseIsSuccessful();
        $this->authenticate($token); $this->write(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['excessKmPrice' => '1.20']]); $this->assertResponseIsSuccessful();
        $this->write(['scope' => 'agency', 'expectedVersion' => 1, 'values' => ['excessKmPrice' => '2.50']]); $this->assertResponseStatusCodeSame(403);
        $this->read(); $this->assertResponseIsSuccessful(); $this->assertSame('1.20', $this->body()['effective']['excessKmPrice']);
    }
    public function testDowngradeCannotDiscardPolicyHistory(): void
    {
        $s = $this->scope(); $this->write(['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumRentalDays' => 2]]); $this->assertResponseIsSuccessful();
        require_once dirname(__DIR__, 2).'/src/Migrations/Version20261220155149.php';
        $migration = new \DoctrineMigrations\Version20261220155149($this->db(), new \Psr\Log\NullLogger());
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down(new \Doctrine\DBAL\Schema\Schema());
    }

    #[DataProvider('policyKinds')]
    public function testAuditFailureRollsBackPolicyWrite(bool $platform): void
    {
        $s = $this->scope(); if ($platform) $this->authenticate($this->token($s['root']));
        $this->em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) if ($entity instanceof RentalPolicyChange) throw new \RuntimeException('Audit unavailable');
            }
        });
        $this->write($platform ? ['expectedVersion' => 0, 'reason' => 'Rollback', 'values' => ['roundHours' => true]] : ['scope' => 'agency', 'expectedVersion' => 0, 'values' => ['minimumRentalDays' => 2]], $platform ? $s['company']->getId() : null);
        $this->assertResponseStatusCodeSame(500);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_policy'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM agency_rental_policy'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_policy_change'));
    }
    public static function policyKinds(): iterable { yield [false]; yield [true]; }
}
