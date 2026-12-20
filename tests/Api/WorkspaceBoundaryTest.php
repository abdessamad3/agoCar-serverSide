<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\WorkspaceFixtures;

final class WorkspaceBoundaryTest extends ApiTestCase
{
    use WorkspaceFixtures;

    public function testScopedGlobalAdminOnlyListsMemberCompanies(): void
    {
        $a = $this->company('Own'); $this->company('Foreign');
        $user = $this->makeUser('directory@test.local', ['ROLE_ADMIN'], null);
        $this->member($a, $user, true); $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/company');
        $this->assertResponseIsSuccessful();
        $this->assertSame([$a->getId()], array_column($this->data(), 'id'));
        $this->assertArrayNotHasKey('staff', $this->data()[0]);
        $this->assertArrayNotHasKey('manager', $this->data()[0]);
    }

    public function testOwnerWithOnlyBaseGlobalRoleCanReadOwnCompany(): void
    {
        $a = $this->company('Own'); $b = $this->company('Other');
        $user = $this->makeUser('baseowner@test.local', ['ROLE_USER'], null);
        $this->member($a, $user, true); $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/company/'.$a->getId()); $this->assertResponseIsSuccessful();
        $this->httpClient->request('GET', '/api/company/'.$b->getId()); $this->assertResponseStatusCodeSame(404);
    }

    public function testBareUnenrolledAccountStillCannotAccessCompanyDirectory(): void
    {
        $user = $this->makeUser('bare@test.local', ['ROLE_USER'], null); $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/company'); $this->assertResponseStatusCodeSame(403);
    }

    public function testCompanyHeaderCannotSelectUnownedCompanyOrOverrideRoute(): void
    {
        $a = $this->company('A'); $b = $this->company('B');
        $user = $this->makeUser('companyheaders@test.local', ['ROLE_ADMIN'], null);
        $this->member($a, $user, true); $this->member($b, $user, true); $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/company/'.$a->getId(), server: ['HTTP_X_COMPANY_ID' => $b->getId()]);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testBureauDirectoryFiltersCountsAndRowsByMembership(): void
    {
        $a = $this->company('A'); $b = $this->company('B');
        $visible = $this->agency($a, 'Visible'); $this->agency($a, 'Unassigned'); $this->agency($b, 'Foreign');
        $user = $this->makeUser('bureaus@test.local', ['ROLE_ADMIN'], null);
        $this->assign($this->member($a, $user), $visible, ['employee']); $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/bureau?companyId='.$b->getId(), server: ['HTTP_X_COMPANY_ID' => $a->getId()]);
        $this->assertResponseIsSuccessful();
        $body = json_decode($this->httpClient->getResponse()->getContent(), true);
        $this->assertSame([$visible->getId()], array_column($body['data'], 'id'));
        $this->assertSame(1, $body['meta']['total']);
    }

    public function testBureauRequiresValidExplicitCompanyHeader(): void
    {
        $a = $this->company('A'); $user = $this->makeUser('missing@test.local', ['ROLE_ADMIN'], null);
        $this->member($a, $user, true); $this->authenticate($this->token($user));
        foreach ([null, '0', '-1', '1evil', '9999999999999999999999'] as $value) {
            $this->httpClient->request('GET', '/api/bureau', server: $value === null ? [] : ['HTTP_X_COMPANY_ID' => $value]);
            $this->assertResponseStatusCodeSame(400);
        }
    }

    public function testBureauShowRejectsOtherCompanyAndAgencyMismatch(): void
    {
        $a = $this->company('A'); $b = $this->company('B');
        $aa = $this->agency($a, 'AA'); $ab = $this->agency($a, 'AB'); $bb = $this->agency($b, 'BB');
        $user = $this->makeUser('showagency@test.local', ['ROLE_ADMIN'], null);
        $this->member($a, $user, true); $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/bureau/'.$aa->getId(), server: ['HTTP_X_COMPANY_ID' => $a->getId()]);
        $this->assertResponseIsSuccessful();
        $this->httpClient->request('GET', '/api/bureau/'.$bb->getId(), server: ['HTTP_X_COMPANY_ID' => $a->getId()]);
        $this->assertResponseStatusCodeSame(404);
        $this->httpClient->request('GET', '/api/bureau/'.$ab->getId(), server: ['HTTP_X_COMPANY_ID' => $a->getId(), 'HTTP_X_AGENCY_ID' => $aa->getId()]);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testUnknownLegacyOperationsAreDeniedEvenWithGlobalAdminRole(): void
    {
        $a = $this->company('A'); $user = $this->makeUser('blocked@test.local', ['ROLE_ADMIN'], null);
        $this->member($a, $user, true); $this->authenticate($this->token($user));
        foreach (['/api/reservation', '/api/voiture', '/api/utilisateur'] as $path) {
            $this->httpClient->request('GET', $path); $this->assertResponseStatusCodeSame(403);
        }
        $this->httpClient->request('PUT', '/api/company/'.$a->getId(), server: ['CONTENT_TYPE' => 'application/json'], content: '{"nom":"Wrong"}');
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame('A', $this->db()->fetchOne('SELECT nom FROM company WHERE id = ?', [$a->getId()]));
    }

    public function testRemovingLastMembershipCannotRestoreLegacyAdminAccess(): void
    {
        $a = $this->company('A'); $user = $this->makeUser('last@test.local', ['ROLE_ADMIN'], null);
        $member = $this->member($a, $user, true); $this->authenticate($this->token($user));
        $this->db()->delete('company_membership', ['id' => $member->getId()]);
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseStatusCodeSame(403);
        $this->httpClient->request('GET', '/api/company'); $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->data());
    }

    public function testProfileDoesNotExposeOldUnrelatedBureau(): void
    {
        $a = $this->company('A'); $b = $this->company('B'); $old = $this->agency($b, 'Old bureau');
        $user = $this->makeUser('profile@test.local', ['ROLE_ADMIN'], $old);
        $this->member($a, $user, true); $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/auth/me'); $this->assertResponseIsSuccessful();
        $this->assertTrue($this->data()['scopedAccessEnabled']);
        $this->assertNull($this->data()['bureau']); $this->assertNull($this->data()['companyId']);
    }

    public function testScopedClientAccountCanUseMembershipWithoutGlobalStaffPromotion(): void
    {
        $company = $this->company('A'); $user = $this->makeUser('hybrid@test.local', ['ROLE_CLIENT'], null);
        $this->member($company, $user, true); $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/company/'.$company->getId()); $this->assertResponseIsSuccessful();
        $this->httpClient->request('GET', '/api/auth/me'); $this->assertResponseIsSuccessful();
        $this->assertSame(['ROLE_CLIENT'], $this->data()['roles']);
    }

    public function testPlatformAndLegacyAdminRolesCannotCombineIntoGlobalTenantAccess(): void
    {
        $this->company('Private'); $user = $this->makeUser('combined@test.local', ['ROLE_PLATFORM_ADMIN', 'ROLE_ADMIN'], null);
        $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/company'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->db()->update('utilisateur', ['roles' => '["ROLE_ADMIN"]'], ['id' => $user->getId()]);
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseStatusCodeSame(403);
    }

    public function testCompanyNotFoundResponseDoesNotRevealForeignRecordExistence(): void
    {
        $a = $this->company('A'); $b = $this->company('B'); $user = $this->makeUser('company-private@test.local', ['ROLE_ADMIN'], null);
        $this->member($a, $user, true); $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/company/'.$b->getId()); $this->assertResponseStatusCodeSame(404);
        $foreign = $this->httpClient->getResponse()->getContent();
        $this->httpClient->request('GET', '/api/company/99999999'); $this->assertResponseStatusCodeSame(404);
        $this->assertSame($foreign, $this->httpClient->getResponse()->getContent());
    }

    public function testAgencyNotFoundResponseDoesNotRevealForeignRecordExistence(): void
    {
        $a = $this->company('A'); $b = $this->company('B'); $foreignAgency = $this->agency($b, 'Private');
        $user = $this->makeUser('agency-private@test.local', ['ROLE_ADMIN'], null);
        $this->member($a, $user, true); $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/bureau/'.$foreignAgency->getId(), server: ['HTTP_X_COMPANY_ID' => $a->getId()]);
        $this->assertResponseStatusCodeSame(404); $foreign = $this->httpClient->getResponse()->getContent();
        $this->httpClient->request('GET', '/api/bureau/99999999', server: ['HTTP_X_COMPANY_ID' => $a->getId()]);
        $this->assertResponseStatusCodeSame(404); $this->assertSame($foreign, $this->httpClient->getResponse()->getContent());
    }

    public function testPlatformRoleDoesNotSilentlyGrantTenantBusinessAccess(): void
    {
        $this->company('Private'); $user = $this->makeUser('platform@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $this->authenticate($this->token($user));
        $this->httpClient->request('GET', '/api/company'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/voiture'); $this->assertResponseStatusCodeSame(403);
    }
}
