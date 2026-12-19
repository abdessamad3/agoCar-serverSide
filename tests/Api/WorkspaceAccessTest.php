<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\AgencyMembership;
use App\Entity\Bureau;
use App\Entity\Company;
use App\Entity\CompanyMembership;
use App\Entity\Utilisateur;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;

final class WorkspaceAccessTest extends ApiTestCase
{
    private function company(string $name): Company
    {
        $company = (new Company())->setNom($name)->setCreeAu(new \DateTimeImmutable());
        $this->em->persist($company);
        $this->em->flush();
        return $company;
    }

    private function agency(Company $company, string $name): Bureau
    {
        $agency = $this->makeBureau($name);
        $agency->setCompany($company);
        $this->em->flush();
        return $agency;
    }

    private function member(Company $company, Utilisateur $user, bool $owner = false): CompanyMembership
    {
        $member = new CompanyMembership($company, $user, $owner);
        $this->em->persist($member);
        $this->em->flush();
        return $member;
    }

    private function assign(CompanyMembership $member, Bureau $agency, array $roles): AgencyMembership
    {
        $assignment = new AgencyMembership($member, $agency, $roles);
        $this->em->persist($assignment);
        $this->em->flush();
        return $assignment;
    }

    private function signIn(Utilisateur $user): void
    {
        $token = self::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
        $this->httpClient->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.$token);
    }

    private function access(Company $company, Bureau $agency): array
    {
        $this->httpClient->request('GET', '/api/workspaces/'.$company->getId().'/agencies/'.$agency->getId().'/access');
        return json_decode($this->httpClient->getResponse()->getContent(), true);
    }

    public function testAnonymousCannotDiscoverWorkspaces(): void
    {
        $this->httpClient->request('GET', '/api/workspaces');
        $this->assertContains($this->httpClient->getResponse()->getStatusCode(), [401, 403]);
    }

    public function testGlobalAdminWithoutMembershipSeesNoWorkspaces(): void
    {
        $this->company('Secret company');
        $this->signIn($this->makeUser('global@test.local', ['ROLE_ADMIN'], null));
        $this->httpClient->request('GET', '/api/workspaces');
        $this->assertResponseIsSuccessful();
        $this->assertSame([], json_decode($this->httpClient->getResponse()->getContent(), true)['data']);
    }

    public function testListOnlyContainsExplicitMemberships(): void
    {
        $a = $this->company('A');
        $this->company('Hidden B');
        $user = $this->makeUser('user@test.local', ['ROLE_USER'], null);
        $this->member($a, $user);
        $this->signIn($user);
        $this->httpClient->request('GET', '/api/workspaces');
        $this->assertResponseIsSuccessful();
        $this->assertSame([$a->getId()], array_column(json_decode($this->httpClient->getResponse()->getContent(), true)['data'], 'id'));
    }

    public function testRoleInCompanyADoesNotTransferToCompanyB(): void
    {
        $a = $this->company('A'); $b = $this->company('B');
        $aa = $this->agency($a, 'A agency'); $bb = $this->agency($b, 'B agency');
        $user = $this->makeUser('two@test.local', ['ROLE_ADMIN', 'ROLE_MANAGER'], null);
        $this->assign($this->member($a, $user), $aa, ['manager']);
        $this->assign($this->member($b, $user), $bb, ['employee']);
        $this->signIn($user);
        $this->assertContains('rental.price_override', $this->access($a, $aa)['data']['permissions']);
        $this->assertNotContains('rental.price_override', $this->access($b, $bb)['data']['permissions']);
        $this->assertResponseIsSuccessful();
    }

    public function testManagerInAgencyADoesNotBecomeManagerInAgencyB(): void
    {
        $c = $this->company('Company'); $a = $this->agency($c, 'A'); $b = $this->agency($c, 'B');
        $user = $this->makeUser('agency@test.local', ['ROLE_MANAGER'], null);
        $member = $this->member($c, $user);
        $this->assign($member, $a, ['manager']); $this->assign($member, $b, ['employee']);
        $this->signIn($user);
        $this->assertContains('rental.price_override', $this->access($c, $a)['data']['permissions']);
        $this->assertNotContains('rental.price_override', $this->access($c, $b)['data']['permissions']);
    }

    public function testOwnerCanAccessOwnAgenciesButCannotCrossCompany(): void
    {
        $a = $this->company('A'); $b = $this->company('B');
        $aa = $this->agency($a, 'A'); $bb = $this->agency($b, 'B');
        $user = $this->makeUser('owner@test.local', ['ROLE_ADMIN'], null);
        $this->member($a, $user, true); $this->signIn($user);
        $this->assertContains('payment.refund', $this->access($a, $aa)['data']['permissions']);
        $this->access($a, $bb); $this->assertResponseStatusCodeSame(404);
        $this->access($b, $bb); $this->assertResponseStatusCodeSame(404);
    }

    public function testAssignmentDenialWinsOverRoleAndExplicitGrant(): void
    {
        $c = $this->company('C'); $a = $this->agency($c, 'A');
        $user = $this->makeUser('denied@test.local', ['ROLE_USER'], null);
        $assignment = $this->assign($this->member($c, $user, true), $a, ['manager']);
        $assignment->setAllowedPermissions(['rental.price_override']);
        $assignment->setDeniedPermissions(['rental.price_override']); $this->em->flush();
        $this->signIn($user);
        $this->assertNotContains('rental.price_override', $this->access($c, $a)['data']['permissions']);
    }

    public function testCompanyDenialWinsOverAgencyGrant(): void
    {
        $c = $this->company('C'); $a = $this->agency($c, 'A');
        $user = $this->makeUser('companydenied@test.local', ['ROLE_USER'], null);
        $member = $this->member($c, $user); $member->setDeniedPermissions(['payment.refund']);
        $assignment = $this->assign($member, $a, ['employee']);
        $assignment->setAllowedPermissions(['payment.refund']); $this->em->flush();
        $this->signIn($user);
        $this->assertNotContains('payment.refund', $this->access($c, $a)['data']['permissions']);
    }

    public function testAgencyListDoesNotRevealUnassignedAgency(): void
    {
        $c = $this->company('C'); $a = $this->agency($c, 'Visible'); $this->agency($c, 'Private');
        $user = $this->makeUser('list@test.local', ['ROLE_USER'], null);
        $this->assign($this->member($c, $user), $a, ['employee']); $this->signIn($user);
        $this->httpClient->request('GET', '/api/workspaces/'.$c->getId().'/agencies');
        $this->assertSame([$a->getId()], array_column(json_decode($this->httpClient->getResponse()->getContent(), true)['data'], 'id'));
    }

    public function testRevocationAppliesToAlreadyLoggedInUser(): void
    {
        $c = $this->company('C'); $a = $this->agency($c, 'A');
        $user = $this->makeUser('revoke@test.local', ['ROLE_USER'], null);
        $member = $this->member($c, $user, true); $this->signIn($user);
        $this->access($c, $a); $this->assertResponseIsSuccessful();
        self::getContainer()->get('doctrine')->getConnection()->update('company_membership', ['active' => 0], ['id' => $member->getId()]);
        $this->access($c, $a); $this->assertResponseStatusCodeSame(404);
    }

    public function testAgencyAssignmentCanBeRevokedIndependently(): void
    {
        $c = $this->company('C'); $a = $this->agency($c, 'A');
        $user = $this->makeUser('agencyrevoke@test.local', ['ROLE_USER'], null);
        $assignment = $this->assign($this->member($c, $user), $a, ['employee']);
        $this->signIn($user); $this->access($c, $a); $this->assertResponseIsSuccessful();
        self::getContainer()->get('doctrine')->getConnection()->update('agency_membership', ['active' => 0], ['id' => $assignment->getId()]);
        $this->access($c, $a); $this->assertResponseStatusCodeSame(404);
    }

    public function testDisabledAccountCannotUseMembership(): void
    {
        $c = $this->company('C'); $a = $this->agency($c, 'A');
        $user = $this->makeUser('disabled@test.local', ['ROLE_USER'], null);
        $this->member($c, $user, true); $user->setActif(false); $this->em->flush();
        $this->signIn($user); $this->access($c, $a); $this->assertResponseStatusCodeSame(403);
    }

    public function testDeletedAgencyCannotBeSelected(): void
    {
        $c = $this->company('C'); $a = $this->agency($c, 'A');
        $user = $this->makeUser('deleted@test.local', ['ROLE_USER'], null);
        $this->member($c, $user, true); $a->setDeletedAt(new \DateTimeImmutable()); $this->em->flush();
        $this->signIn($user); $this->access($c, $a); $this->assertResponseStatusCodeSame(404);
    }

    public function testConstructorRejectsCrossCompanyAssignment(): void
    {
        $a = $this->company('A'); $b = $this->company('B'); $bb = $this->agency($b, 'B');
        $user = $this->makeUser('invalid@test.local', ['ROLE_USER'], null);
        $member = $this->member($a, $user);
        $this->expectException(\InvalidArgumentException::class);
        new AgencyMembership($member, $bb, ['manager']);
    }

    public function testLegacyGlobalRoleCannotBeAssignedAsScopedRole(): void
    {
        $c = $this->company('C'); $a = $this->agency($c, 'A');
        $user = $this->makeUser('badrole@test.local', ['ROLE_USER'], null);
        $member = $this->member($c, $user);
        $this->expectException(\InvalidArgumentException::class);
        new AgencyMembership($member, $a, ['ROLE_ADMIN']);
    }

    public function testCorruptCrossCompanyAssignmentDoesNotExposeAgency(): void
    {
        $a = $this->company('A'); $b = $this->company('B'); $bb = $this->agency($b, 'B secret');
        $user = $this->makeUser('corrupt@test.local', ['ROLE_USER'], null);
        $member = $this->member($a, $user);
        $this->em->getConnection()->insert('agency_membership', [
            'membership_id' => $member->getId(), 'bureau_id' => $bb->getId(),
            'roles' => '["manager"]', 'allowed_permissions' => '[]', 'denied_permissions' => '[]', 'active' => 1,
        ]);
        $this->signIn($user);
        $this->httpClient->request('GET', '/api/workspaces/'.$a->getId().'/agencies');
        $this->assertSame([], json_decode($this->httpClient->getResponse()->getContent(), true)['data']);
        $this->access($a, $bb); $this->assertResponseStatusCodeSame(404);
    }
}
