<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Client;
use App\Entity\Bureau;
use App\Entity\Paiement;
use App\Enum\StatusEnum;
use App\Tests\Support\WorkspaceFixtures;

final class WorkspaceCustomerReadTest extends ApiTestCase
{
    use WorkspaceFixtures;

    private function scope(array $roles = ['manager']): array
    {
        $company = $this->company('A'); $otherCompany = $this->company('B');
        $agency = $this->agency($company, 'A1'); $sibling = $this->agency($company, 'A2');
        $foreign = $this->agency($otherCompany, 'B1');
        $user = $this->makeUser('customer-reader@test.local', ['ROLE_USER'], null);
        $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, $roles);
        $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('company', 'otherCompany', 'agency', 'sibling', 'foreign', 'user', 'member', 'assignment');
    }

    private function customer(string $name, ?Bureau $agency): Client
    {
        $client = $this->makeClientEntity($name); $client->setBureau($agency); $this->em->flush(); return $client;
    }

    public function testListCountsSearchAndQueryOverridesStayInsideSelectedAgency(): void
    {
        $s = $this->scope();
        $own = $this->customer('Visible', $s['agency']);
        $this->customer('Sibling', $s['sibling']); $foreign = $this->customer('Foreign', $s['foreign']);
        $this->customer('Unassigned', null);
        // A corrupt cross-company reservation must not make foreign identity visible.
        $this->makeReservation($this->makeVoiture($s['agency'], 'CROSS-LINK'), $foreign);
        $this->httpClient->request('GET', '/api/client?bureauId='.$s['foreign']->getId().'&companyId='.$s['otherCompany']->getId());
        $this->assertResponseIsSuccessful(); $this->assertSame([$own->getId()], array_column($this->data(), 'id'));
        $body = json_decode($this->httpClient->getResponse()->getContent(), true);
        $this->assertSame(1, $body['meta']['total']);
        $this->httpClient->request('GET', '/api/client?search=Foreign'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/client?page=2'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
    }

    public function testDetailUsesSameScopeAndDoesNotRevealForeignExistenceOrCreator(): void
    {
        $s = $this->scope(); $own = $this->customer('Own', $s['agency']); $foreign = $this->customer('Secret', $s['foreign']);
        $this->httpClient->request('GET', '/api/client/'.$own->getId()); $this->assertResponseIsSuccessful();
        $body = json_decode($this->httpClient->getResponse()->getContent(), true);
        $this->assertSame('Own', $body['nom']); $this->assertArrayNotHasKey('creePar', $body);
        foreach ([$foreign->getId(), 9999999] as $id) {
            $this->httpClient->request('GET', '/api/client/'.$id); $this->assertResponseStatusCodeSame(404);
            $this->assertStringNotContainsString('Secret', $this->httpClient->getResponse()->getContent());
        }
    }

    public function testCompanyAndAgencyHeadersAreRequiredAndValidated(): void
    {
        $s = $this->scope();
        foreach ([['', (string) $s['agency']->getId()], [(string) $s['company']->getId(), ''],
            [(string) $s['company']->getId(), '0'], [(string) $s['company']->getId(), '1,2']] as [$company, $agency]) {
            $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', $company);
            $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', $agency);
            $this->httpClient->request('GET', '/api/client'); $this->assertResponseStatusCodeSame(400);
        }
    }

    public function testSiblingAndCrossCompanyAgencySelectionIsDenied(): void
    {
        $s = $this->scope();
        foreach ([$s['sibling'], $s['foreign']] as $agency) {
            $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
            $this->httpClient->request('GET', '/api/client'); $this->assertResponseStatusCodeSame(404);
        }
    }

    public function testBalancesDebtFilterAndDebtorTotalsExcludeOtherAgencies(): void
    {
        $s = $this->scope(); $own = $this->customer('Local debt', $s['agency']); $remoteOnly = $this->customer('Remote debt only', $s['agency']);
        $car = $this->makeVoiture($s['agency'], 'DEBT-A'); $foreignCar = $this->makeVoiture($s['foreign'], 'DEBT-B');
        $local = $this->makeReservation($car, $own); $this->db()->update('reservation', ['total' => '120.00'], ['id' => $local->getId()]);
        $this->makeReservation($foreignCar, $own); $this->makeReservation($foreignCar, $remoteOnly);
        $this->httpClient->request('GET', '/api/client?hasDebt=true'); $this->assertResponseIsSuccessful();
        $this->assertSame([$own->getId()], array_column($this->data(), 'id')); $this->assertEquals(120, $this->data()[0]['outstandingDebt']);
        $this->httpClient->request('GET', '/api/client/debtors'); $this->assertResponseIsSuccessful();
        $body = json_decode($this->httpClient->getResponse()->getContent(), true);
        $this->assertSame([$own->getId()], array_column($body['data'], 'id')); $this->assertEquals(120, $body['meta']['grandTotal']);
        $this->assertSame(0, $body['meta']['highRiskCount']);
        $this->httpClient->request('GET', '/api/client/'.$own->getId()); $this->assertResponseIsSuccessful();
        $this->assertEquals(120, json_decode($this->httpClient->getResponse()->getContent(), true)['outstandingDebt']);
    }

    public function testActiveReservationFilterCannotInferOtherAgencyActivity(): void
    {
        $s = $this->scope(); $local = $this->customer('Local', $s['agency']); $remote = $this->customer('Remote', $s['agency']);
        $this->makeReservation($this->makeVoiture($s['agency'], 'ACTIVE-A'), $local);
        $this->makeReservation($this->makeVoiture($s['foreign'], 'ACTIVE-B'), $remote);
        $this->httpClient->request('GET', '/api/client?hasActiveReservation=true'); $this->assertResponseIsSuccessful();
        $this->assertSame([$local->getId()], array_column($this->data(), 'id'));
    }

    public function testEmployeeGetsCustomerIdentityButNoFinancialFieldsOrFilters(): void
    {
        $s = $this->scope(['employee']); $customer = $this->customer('Employee client', $s['agency']);
        $this->httpClient->request('GET', '/api/client'); $this->assertResponseIsSuccessful();
        $this->assertArrayNotHasKey('outstandingDebt', $this->data()[0]);
        $this->httpClient->request('GET', '/api/client/'.$customer->getId()); $this->assertResponseIsSuccessful();
        $this->assertArrayNotHasKey('outstandingDebt', json_decode($this->httpClient->getResponse()->getContent(), true));
        foreach (['/api/client?hasDebt=true', '/api/client/debtors'] as $path) {
            $this->httpClient->request('GET', $path); $this->assertResponseStatusCodeSame(403);
        }
    }

    public function testManagerAuthorityCannotFollowUserIntoEmployeeAgency(): void
    {
        $s = $this->scope(); $this->assign($s['member'], $s['sibling'], ['employee']);
        $this->customer('Manager agency', $s['agency']); $this->customer('Employee agency', $s['sibling']);
        $this->httpClient->request('GET', '/api/client/debtors'); $this->assertResponseIsSuccessful();
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $s['sibling']->getId());
        $this->httpClient->request('GET', '/api/client/debtors'); $this->assertResponseStatusCodeSame(403);
        $this->httpClient->request('GET', '/api/client'); $this->assertResponseIsSuccessful();
        $this->assertSame('Employee agency', $this->data()[0]['nom']); $this->assertArrayNotHasKey('outstandingDebt', $this->data()[0]);
    }

    public function testExplicitViewingDenialOverridesOwnerAndGlobalAdmin(): void
    {
        $s = $this->scope(); $s['user']->setRoles(['ROLE_ADMIN']); $s['member']->setOwner(true); $s['member']->setDeniedPermissions(['customer.view']); $this->em->flush();
        $this->httpClient->request('GET', '/api/client'); $this->assertResponseStatusCodeSame(403);
    }

    public function testFinancialDenialAlsoRemovesFieldsAndDebtInference(): void
    {
        $s = $this->scope(); $s['member']->setOwner(true); $s['assignment']->setDeniedPermissions(['report.financial_view']); $this->em->flush();
        $this->customer('Hidden balances', $s['agency']);
        $this->httpClient->request('GET', '/api/client'); $this->assertResponseIsSuccessful();
        $this->assertArrayNotHasKey('outstandingDebt', $this->data()[0]);
        $this->httpClient->request('GET', '/api/client?hasDebt=true'); $this->assertResponseStatusCodeSame(403);
    }

    public function testMechanicNeedsExplicitCustomerPermission(): void
    {
        $s = $this->scope(['mechanic']); $this->customer('Granted client', $s['agency']);
        $this->httpClient->request('GET', '/api/client'); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['allowed_permissions' => json_encode(['customer.view'])], ['id' => $s['assignment']->getId()]);
        $this->httpClient->request('GET', '/api/client'); $this->assertResponseIsSuccessful();
        $this->assertArrayNotHasKey('outstandingDebt', $this->data()[0]);
    }

    public function testRevocationTakesEffectWithSameJwt(): void
    {
        $s = $this->scope(); $this->httpClient->request('GET', '/api/client'); $this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership', ['active' => 0], ['id' => $s['assignment']->getId()]);
        $this->httpClient->request('GET', '/api/client'); $this->assertResponseStatusCodeSame(404);
    }

    public function testRefundedCancelledAndDeletedReservationsCannotInflateAgencyDebt(): void
    {
        $s = $this->scope(); $customer = $this->customer('Debt rules', $s['agency']);
        $car = $this->makeVoiture($s['agency'], 'DEBT-RULES');
        $settled = $this->makeReservation($car, $customer);
        $this->db()->update('reservation', ['montant_paye' => '400.00'], ['id' => $settled->getId()]);
        $refund = (new Paiement())->setReservation($settled)->setMontant('-100.00')
            ->setDatePaiement(new \DateTimeImmutable())->setStatut(StatusEnum::PAYEE)->setCreeAu(new \DateTimeImmutable());
        $this->em->persist($refund); $this->em->flush();
        $this->makeReservation($car, $customer, 'cancelled');
        $deleted = $this->makeReservation($car, $customer);
        $this->db()->update('reservation', ['deleted_at' => '2026-01-01 00:00:00'], ['id' => $deleted->getId()]);
        $this->httpClient->request('GET', '/api/client/debtors'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/client?hasDebt=true'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
    }

    public function testUnconvertedCustomerWritesDocumentsAndSummaryStayClosed(): void
    {
        $s = $this->scope(); $customer = $this->customer('Protected', $s['agency']);
        foreach ([['POST', '/api/client'], ['PUT', '/api/client/'.$customer->getId()], ['DELETE', '/api/client/'.$customer->getId()],
            ['GET', '/api/client/'.$customer->getId().'/documents'], ['GET', '/api/client/'.$customer->getId().'/financial-summary']] as [$method, $path]) {
            $this->httpClient->request($method, $path); $this->assertResponseStatusCodeSame(403);
        }
        $this->assertSame('Protected', $this->db()->fetchOne('SELECT nom FROM client WHERE id = ?', [$customer->getId()]));
    }
}
