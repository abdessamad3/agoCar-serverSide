<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\WorkspaceFixtures;

final class WorkspaceModeTest extends ApiTestCase
{
    use WorkspaceFixtures;

    public function testUnenrolledLegacyAdminCannotReadTenantOrResetPlatformPassword(): void
    {
        $company = $this->company('Managed');
        $owner = $this->makeUser('managed-owner@test.local', ['ROLE_USER'], null); $this->member($company, $owner, true);
        $platform = $this->makeUser('platform-protected@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $legacy = $this->makeUser('unenrolled@test.local', ['ROLE_ADMIN'], null);
        $original = $this->db()->fetchOne('SELECT password FROM utilisateur WHERE id = ?', [$platform->getId()]);
        $this->authenticate($this->token($legacy));
        $this->httpClient->request('GET', '/api/company'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/company/'.$company->getId()); $this->assertResponseStatusCodeSame(404);
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseStatusCodeSame(403);
        $this->httpClient->request('PUT', '/api/utilisateur/'.$platform->getId(), server: ['CONTENT_TYPE' => 'application/json'], content: '{"password":"NotAllowed123!"}');
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame($original, $this->db()->fetchOne('SELECT password FROM utilisateur WHERE id = ?', [$platform->getId()]));
    }

    public function testUnscopedPublicCatalogIsBlockedButIdentityLoginStaysAvailable(): void
    {
        $company = $this->company('Managed'); $agency = $this->agency($company, 'Private');
        $owner = $this->makeUser('catalog-owner@test.local', ['ROLE_USER'], null); $this->member($company, $owner, true);
        $car = $this->makeVoiture($agency, 'PRIVATE-CAR'); $car->setCategorie('confidential'); $this->em->flush();
        $this->httpClient->request('GET', '/api/site/voitures/categories'); $this->assertResponseStatusCodeSame(403);
        $this->assertStringNotContainsString('confidential', $this->httpClient->getResponse()->getContent());
        $this->httpClient->request('POST', '/api/auth/login', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['email' => $owner->getEmail(), 'password' => 'test-password']));
        $this->assertResponseIsSuccessful(); $this->assertTrue($this->data()['user']['workspaceMode']);
    }

    public function testActivationCannotDisappearWhenAllOriginalMarkersAreRemoved(): void
    {
        $company = $this->company('A'); $owner = $this->makeUser('marker@test.local', ['ROLE_USER'], null); $this->member($company, $owner, true);
        $legacy = $this->makeUser('marker-legacy@test.local', ['ROLE_ADMIN'], null); $this->authenticate($this->token($legacy));
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseStatusCodeSame(403);
        $this->db()->executeStatement('DELETE FROM company_membership');
        $this->db()->executeStatement('UPDATE utilisateur SET scoped_access_enabled = 0');
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT enabled FROM workspace_mode_state WHERE id = 1'));
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseStatusCodeSame(403);
        $this->httpClient->request('GET', '/api/company'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
    }

    public function testCutoverAppliesToExistingUnenrolledSessionOnItsNextRequest(): void
    {
        $company = $this->company('A');
        $legacy = $this->makeUser('existing-session@test.local', ['ROLE_ADMIN'], null);
        $other = $this->makeUser('cutover-signal@test.local', ['ROLE_USER'], null);
        $this->authenticate($this->token($legacy));
        $this->httpClient->request('GET', '/api/company'); $this->assertResponseIsSuccessful(); $this->assertCount(1, $this->data());
        $this->db()->update('utilisateur', ['scoped_access_enabled' => 1], ['id' => $other->getId()]);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT scoped_access_enabled FROM utilisateur WHERE id = ?', [$legacy->getId()]));
        $this->httpClient->request('GET', '/api/company'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/reservation'); $this->assertResponseStatusCodeSame(403);
    }

    public function testUnassignedBaseAccountCanDiscoverOnlyItsEmptyScope(): void
    {
        $company = $this->company('Private'); $owner = $this->makeUser('base-owner@test.local', ['ROLE_USER'], null); $this->member($company, $owner, true);
        $visitor = $this->makeUser('base-visitor@test.local', ['ROLE_USER'], null); $this->authenticate($this->token($visitor));
        $this->httpClient->request('GET', '/api/company'); $this->assertResponseIsSuccessful(); $this->assertSame([], $this->data());
        $this->httpClient->request('GET', '/api/bureau', server: ['HTTP_X_COMPANY_ID' => $company->getId()]); $this->assertResponseStatusCodeSame(404);
        $this->httpClient->request('GET', '/api/auth/me'); $this->assertResponseIsSuccessful();
        $this->assertTrue($this->data()['workspaceMode']); $this->assertNull($this->data()['companyId']);
    }

    public function testMissingActivationStateFailsClosedInsteadOfOpeningLegacyData(): void
    {
        $this->company('Private'); $legacy = $this->makeUser('missing-state@test.local', ['ROLE_ADMIN'], null);
        $this->authenticate($this->token($legacy)); $this->db()->delete('workspace_mode_state', ['id' => 1]);
        $this->httpClient->request('GET', '/api/company'); $this->assertResponseStatusCodeSame(503);
        $this->assertStringNotContainsString('Private', $this->httpClient->getResponse()->getContent());
    }
}
