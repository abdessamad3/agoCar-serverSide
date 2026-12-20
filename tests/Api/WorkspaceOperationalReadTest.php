<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkspaceOperationalReadTest extends ApiTestCase
{
    use WorkspaceFixtures;

    private function scope(array $roles = ['employee']): array
    {
        $company = $this->company('A'); $other = $this->company('B');
        $agency = $this->agency($company, 'A1'); $sibling = $this->agency($company, 'A2'); $foreign = $this->agency($other, 'B1');
        $user = $this->makeUser('operations@test.local', ['ROLE_USER'], $foreign);
        $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, $roles);
        $car = $this->makeVoiture($agency, 'LOCAL-CAR'); $siblingCar = $this->makeVoiture($sibling, 'SIBLING-CAR'); $foreignCar = $this->makeVoiture($foreign, 'FOREIGN-CAR');
        $client = $this->makeClientEntity('Local client'); $client->setBureau($agency);
        $foreignClient = $this->makeClientEntity('Private foreign client'); $foreignClient->setBureau($foreign); $this->em->flush();
        $rental = $this->makeReservation($car, $client); $foreignRental = $this->makeReservation($foreignCar, $foreignClient);
        $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('company', 'other', 'agency', 'sibling', 'foreign', 'user', 'member', 'assignment', 'car', 'siblingCar', 'foreignCar', 'client', 'foreignClient', 'rental', 'foreignRental');
    }

    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }

    public function testFleetListSearchCountsAndPaginationCannotWidenAgency(): void
    {
        $s = $this->scope();
        $this->httpClient->request('GET', '/api/voiture?bureauId='.$s['foreign']->getId().'&companyId='.$s['other']->getId()); $this->assertResponseIsSuccessful();
        $this->assertSame([$s['car']->getId()], array_column($this->data(), 'id')); $this->assertSame(1, $this->body()['meta']['total']);
        $this->httpClient->request('GET', '/api/voiture?search=FOREIGN'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/voiture?page=2&limit=1'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
    }

    public function testFleetDetailRejectsSiblingForeignMissingAndDeletedVehicles(): void
    {
        $s = $this->scope(); $this->httpClient->request('GET', '/api/voiture/'.$s['car']->getId()); $this->assertResponseIsSuccessful();
        $this->assertArrayNotHasKey('prixAchat', $this->body()); $this->assertArrayNotHasKey('tarifActif', $this->body());
        foreach ([$s['foreignCar']->getId(), $s['siblingCar']->getId(), 9999999] as $id) {
            $this->httpClient->request('GET', '/api/voiture/'.$id); $this->assertResponseStatusCodeSame(404);
        }
        $this->db()->update('voiture', ['deleted_at' => '2026-01-01 00:00:00'], ['id' => $s['car']->getId()]);
        $this->httpClient->request('GET', '/api/voiture/'.$s['car']->getId()); $this->assertResponseStatusCodeSame(404);
    }

    public function testAvailabilityFiltersEntireIntervalBeforePagination(): void
    {
        $s = $this->scope(); $free = $this->makeVoiture($s['agency'], 'FREE-CAR');
        $this->db()->update('reservation', ['date_debut' => '2027-01-03 10:00:00', 'date_fin' => '2027-01-04 10:00:00'], ['id' => $s['rental']->getId()]);
        // The first day is free, but the car overlaps a later part of the requested period.
        $q = '?dateDebut=2027-01-02&dateFin=2027-01-05';
        $this->httpClient->request('GET', '/api/voiture'.$q.'&availability=disponible&limit=1'); $this->assertResponseIsSuccessful();
        $this->assertSame([$free->getId()], array_column($this->data(), 'id')); $this->assertSame(1, $this->body()['meta']['total']);
        $this->httpClient->request('GET', '/api/voiture'.$q.'&availability=reservee'); $this->assertResponseIsSuccessful();
        $this->assertSame([$s['car']->getId()], array_column($this->data(), 'id'));
        $this->httpClient->request('GET', '/api/voiture'.$q); $this->assertResponseIsSuccessful(); $this->assertCount(2, $this->data());
    }

    public function testAvailabilityHandlesBackToBackPendingCancelledDeletedAndInProgress(): void
    {
        $s = $this->scope();
        $this->db()->update('reservation', ['date_debut' => '2027-01-03 10:00:00', 'date_fin' => '2027-01-04 10:00:00'], ['id' => $s['rental']->getId()]);
        $q = '/api/voiture?availability=disponible&dateDebut=2027-01-04T11:00&dateFin=2027-01-05T11:00';
        $this->httpClient->request('GET', $q); $this->assertResponseIsSuccessful(); $this->assertCount(1, $this->data());
        $overlap = '/api/voiture?availability=disponible&dateDebut=2027-01-03&dateFin=2027-01-05';
        foreach (['pending', 'cancelled', 'in_progress'] as $status) {
            $this->db()->update('reservation', ['reservation_status' => $status], ['id' => $s['rental']->getId()]);
            $this->httpClient->request('GET', $overlap); $this->assertResponseIsSuccessful();
            $this->assertCount($status === 'in_progress' ? 0 : 1, $this->data());
        }
        $this->db()->update('reservation', ['deleted_at' => '2026-01-01 00:00:00'], ['id' => $s['rental']->getId()]);
        $this->httpClient->request('GET', $overlap); $this->assertResponseIsSuccessful(); $this->assertCount(1, $this->data());
    }

    #[DataProvider('preparationWindows')]
    public function testPreparationUsesTheEntireIntervalBeforeFilteringAndPagination(string $start, string $end, bool $busy): void
    {
        $s = $this->scope(); $free = $this->makeVoiture($s['agency'], 'PREP-FREE');
        $this->db()->update('reservation', ['date_debut' => '2030-01-03 10:00:00', 'date_fin' => '2030-01-04 10:00:00'], ['id' => $s['rental']->getId()]);
        $url = '/api/voiture?dateDebut='.$start.'&dateFin='.$end;
        $this->httpClient->request('GET', $url.'&availability=reservee'); $this->assertResponseIsSuccessful();
        $this->assertSame($busy ? [$s['car']->getId()] : [], array_column($this->data(), 'id'));
        $this->httpClient->request('GET', $url.'&availability=disponible&limit=1'); $this->assertResponseIsSuccessful();
        $this->assertSame($busy ? 1 : 2, $this->body()['meta']['total']);
        if ($busy) $this->assertSame($free->getId(), $this->data()[0]['id']);
    }
    public static function preparationWindows(): iterable
    {
        yield ['2030-01-04T10:59:59', '2030-01-05T10:00', true];
        yield ['2030-01-04T11:00', '2030-01-05T10:00', false];
        yield ['2030-01-02T10:00', '2030-01-03T09:00:01', true];
        yield ['2030-01-02T10:00', '2030-01-03T09:00', false];
    }
    #[DataProvider('preparationPolicies')]
    public function testPreparationResolvesDelegatedCompanyAndAgencyOverridesWithoutExposingSettings(?int $companyValue, ?int $agencyValue, bool $revoked, bool $busy): void
    {
        $s = $this->scope(['mechanic']); $p = new \App\Entity\RentalPolicy($s['company']); $p->setPlatformValues(['preparationMinutes' => 120]);
        if ($companyValue !== null) $p->setCompanyValues(['preparationMinutes' => $companyValue]);
        if ($revoked) $p->setDelegation([]);
        $this->em->persist($p);
        if ($agencyValue !== null) { $a = new \App\Entity\AgencyRentalPolicy($s['agency']); $a->setValues(['preparationMinutes' => $agencyValue]); $this->em->persist($a); }
        $this->em->flush();
        $this->db()->update('reservation', ['date_debut' => '2030-01-03 10:00:00', 'date_fin' => '2030-01-04 10:00:00'], ['id' => $s['rental']->getId()]);
        $this->httpClient->request('GET', '/api/voiture?availability=reservee&dateDebut=2030-01-04T11:00&dateFin=2030-01-05T10:00'); $this->assertResponseIsSuccessful();
        $this->assertSame($busy ? [$s['car']->getId()] : [], array_column($this->data(), 'id')); $this->assertArrayNotHasKey('policySnapshot', $this->body());
    }
    public static function preparationPolicies(): iterable
    {
        yield [null, null, false, true]; yield [0, null, false, false]; yield [90, 30, false, false]; yield [0, 0, true, true];
    }

    #[DataProvider('invalidPeriods')]
    public function testInvalidPeriodIsRejectedForBothLists(string $query): void
    {
        $this->scope();
        foreach (['voiture', 'reservation'] as $path) {
            $this->httpClient->request('GET', '/api/'.$path.$query); $this->assertResponseStatusCodeSame(400);
        }
    }

    public static function invalidPeriods(): iterable
    {
        yield ['?dateDebut=2027-01-01']; yield ['?dateDebut=2027-02-30&dateFin=2027-03-03'];
        yield ['?dateDebut=2027-01-02&dateFin=2027-01-01']; yield ['?dateDebut=2027-01-01&dateFin=2027-01-01'];
        yield ['?dateDebut=today&dateFin=tomorrow'];
    }

    public function testRentalListAndDetailAreScopedAndOmitMoneyForEmployee(): void
    {
        $s = $this->scope();
        $this->httpClient->request('GET', '/api/reservation?bureauId='.$s['foreign']->getId()); $this->assertResponseIsSuccessful();
        $this->assertSame([$s['rental']->getId()], array_column($this->data(), 'id')); $this->assertSame(1, $this->body()['meta']['total']);
        $this->assertArrayNotHasKey('total', $this->data()[0]); $this->assertFalse($this->data()[0]['amountsVisible']);
        $this->httpClient->request('GET', '/api/reservation/'.$s['rental']->getId()); $this->assertResponseIsSuccessful();
        $this->assertSame('Local client', $this->body()['client']['nom']);
        $this->assertArrayNotHasKey('cin', $this->body()['client']); $this->assertArrayNotHasKey('possibleDuplicate', $this->body()['client']);
        $this->httpClient->request('GET', '/api/reservation/'.$s['foreignRental']->getId()); $this->assertResponseStatusCodeSame(404);
    }

    public function testCorruptCustomerAndExplicitBureauLinksCannotLeakThroughRentalSearch(): void
    {
        $s = $this->scope(); $badClient = $this->makeReservation($s['car'], $s['foreignClient']);
        $badBureau = $this->makeReservation($s['car'], $s['client']); $badBureau->setBureau($s['foreign']); $this->em->flush();
        $s['client']->setPossibleDuplicateOf($s['foreignClient']); $this->em->flush();
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseIsSuccessful();
        $this->assertSame([$s['rental']->getId()], array_column($this->data(), 'id'));
        $this->assertStringNotContainsString('Private foreign', $this->httpClient->getResponse()->getContent());
        foreach ([$badClient->getId(), $badBureau->getId(), 9999999] as $id) {
            $this->httpClient->request('GET', '/api/reservation/'.$id); $this->assertResponseStatusCodeSame(404);
        }
        $this->httpClient->request('GET', '/api/reservation?search=Private'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/reservation?clientId='.$s['foreignClient']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
    }

    public function testCustomerDenialRemovesIdentityAndSearchInferenceButKeepsVehicleSchedule(): void
    {
        $s = $this->scope(['manager']); $s['member']->setDeniedPermissions(['customer.view']); $this->em->flush();
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseIsSuccessful();
        $this->assertNull($this->data()[0]['client']); $this->assertArrayNotHasKey('lieuLivraison', $this->data()[0]);
        $this->httpClient->request('GET', '/api/reservation?search=Local%20client'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/reservation?clientId='.$s['client']->getId()); $this->assertResponseStatusCodeSame(403);
    }

    public function testVehicleDenialAlsoHidesIndirectRentalDetailsAndSearch(): void
    {
        $s = $this->scope(['manager']); $s['member']->setDeniedPermissions(['vehicle.view']); $this->em->flush();
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseIsSuccessful(); $this->assertNull($this->data()[0]['voiture']);
        $this->httpClient->request('GET', '/api/reservation?search=LOCAL-CAR'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/reservation?voitureId='.$s['car']->getId()); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('company_membership', ['denied_permissions' => json_encode(['vehicle.view', 'customer.view'])], ['id' => $s['member']->getId()]);
        $this->httpClient->request('GET', '/api/reservation?search=Local'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
    }

    public function testFinancialPermissionAndPerAgencyRolesCannotFollowUserIntoOtherAgency(): void
    {
        $s = $this->scope(['manager']); $this->assign($s['member'], $s['sibling'], ['employee']);
        $client = $this->makeClientEntity('Sibling client'); $client->setBureau($s['sibling']); $this->em->flush();
        $this->makeReservation($s['siblingCar'], $client);
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseIsSuccessful(); $this->assertArrayHasKey('total', $this->data()[0]);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $s['sibling']->getId());
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseIsSuccessful(); $this->assertArrayNotHasKey('total', $this->data()[0]);
    }

    public function testSavedRentalPriceDoesNotFollowCurrentVehiclePrice(): void
    {
        $s = $this->scope(['manager']); $s['rental']->setPrixParJour('180.00'); $s['car']->setPrixJour('350.00'); $this->em->flush();
        $this->httpClient->request('GET', '/api/reservation/'.$s['rental']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame('180.00', $this->body()['prixParJour']);
    }

    public function testMechanicCanViewFleetButNeedsSeparateRentalPermission(): void
    {
        $s = $this->scope(['mechanic']);
        $this->httpClient->request('GET', '/api/voiture'); $this->assertResponseIsSuccessful();
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['allowed_permissions' => json_encode(['rental.view'])], ['id' => $s['assignment']->getId()]);
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseIsSuccessful(); $this->assertNull($this->data()[0]['client']);
    }

    public function testDenialRevocationAndMissingHeadersApplyToNewReadRoutes(): void
    {
        $s = $this->scope(['manager']); $s['member']->setOwner(true); $s['member']->setDeniedPermissions(['vehicle.view', 'rental.view']); $this->em->flush();
        foreach (['voiture', 'reservation'] as $path) {
            $this->httpClient->request('GET', '/api/'.$path); $this->assertResponseStatusCodeSame(403);
        }
        $this->db()->update('company_membership', ['active' => 0], ['id' => $s['member']->getId()]);
        $this->httpClient->request('GET', '/api/voiture'); $this->assertResponseStatusCodeSame(404);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', '');
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseStatusCodeSame(400);
    }

    public function testPlatformAdministratorGetsNoImplicitFleetOrRentalAccess(): void
    {
        $s = $this->scope(); $root = $this->makeUser('root-operations@test.local', ['ROLE_PLATFORM_ADMIN', 'ROLE_ADMIN'], null);
        $this->authenticate($this->token($root));
        foreach (['voiture', 'reservation'] as $path) {
            $this->httpClient->request('GET', '/api/'.$path); $this->assertResponseStatusCodeSame(404);
        }
    }

    public function testReadsDoNotWriteAndUnconvertedWritesAndFinanceStayClosed(): void
    {
        $s = $this->scope(['manager']);
        $before = $this->db()->fetchAssociative('SELECT voiture_status, reservation_status FROM voiture WHERE id = ?', [$s['car']->getId()]);
        $this->httpClient->request('GET', '/api/voiture'); $this->assertResponseIsSuccessful();
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseIsSuccessful();
        $this->assertSame($before, $this->db()->fetchAssociative('SELECT voiture_status, reservation_status FROM voiture WHERE id = ?', [$s['car']->getId()]));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
        foreach ([['POST', '/api/voiture'], ['PUT', '/api/voiture/'.$s['car']->getId()], ['DELETE', '/api/voiture/'.$s['car']->getId()],
            ['GET', '/api/voiture/'.$s['car']->getId().'/financial-summary']] as [$method, $url]) {
            $this->httpClient->request($method, $url); $this->assertResponseStatusCodeSame(403);
        }
    }
}
