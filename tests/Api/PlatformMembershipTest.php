<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

final class PlatformMembershipTest extends ApiTestCase
{
    use WorkspaceFixtures;

    public function testPlatformGrantIsScopedAuditedAndDoesNotChangeGlobalRoles(): void
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1');
        $actor = $this->makeUser('actor@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('target@test.local', ['ROLE_ADMIN'], null);
        $targetToken = $this->token($target);
        $this->authenticate($this->token($actor));
        $body = ['reason' => 'Assign rental duties', 'agencies' => [['id' => $agency->getId(), 'roles' => ['employee']]]];
        $this->putMembership($company, $target, $body); $this->assertResponseIsSuccessful();
        $this->assertFalse($this->data()['unchanged']);
        $this->assertSame(['ROLE_ADMIN'], json_decode($this->db()->fetchOne('SELECT roles FROM utilisateur WHERE id = ?', [$target->getId()]), true));
        $audit = $this->db()->fetchAssociative('SELECT * FROM workspace_access_change');
        $this->assertSame($actor->getId(), (int) $audit['actor_user_id']);
        $this->assertSame('Assign rental duties', $audit['reason']);
        $this->assertSame([], json_decode($audit['before_state'], true));
        $this->assertSame(['employee'], json_decode($audit['after_state'], true)['agencies'][0]['roles']);
        $this->authenticate($targetToken);
        $this->httpClient->request('GET', '/api/depense'); $this->assertResponseStatusCodeSame(403);
        $this->httpClient->request('GET', '/api/workspaces/'.$company->getId().'/agencies/'.$agency->getId().'/access');
        $this->assertResponseIsSuccessful();
        $this->assertNotContains('rental.price_override', $this->data()['permissions']);
    }

    public function testIdenticalRetryDoesNotDuplicateAuditAndOmittedAssignmentsStay(): void
    {
        $company = $this->company('A'); $a = $this->agency($company, 'A1'); $b = $this->agency($company, 'A2');
        $actor = $this->makeUser('retryactor@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('retrytarget@test.local', ['ROLE_USER'], null);
        $this->authenticate($this->token($actor));
        $body = ['reason' => 'Initial assignments', 'agencies' => [['id' => $a->getId(), 'roles' => ['manager', 'accountant']], ['id' => $b->getId(), 'roles' => ['employee']]]];
        $this->putMembership($company, $target, $body); $this->assertResponseIsSuccessful();
        $body['agencies'][0]['roles'] = ['accountant', 'manager'];
        $this->putMembership($company, $target, $body); $this->assertResponseIsSuccessful();
        $this->assertTrue($this->data()['unchanged']); $this->assertNull($this->data()['auditId']);
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM workspace_access_change'));
        $this->putMembership($company, $target, ['reason' => 'Adjust one agency', 'agencies' => [['id' => $a->getId(), 'roles' => ['employee']]]]);
        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $this->data()['state']['agencies']);
        $this->assertSame(2, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM workspace_access_change'));
    }
    public function testExplicitVehicleCreationGrantWorksWithoutLegacyAdminAndCanBeRevokedWithSameToken(): void
    {
        $company=$this->company('Vehicle grants');$agency=$this->agency($company,'A');$actor=$this->makeUser('vehicle-platform@test.local',['ROLE_PLATFORM_ADMIN'],null);$target=$this->makeUser('vehicle-employee@test.local',['ROLE_USER'],null);$actorToken=$this->token($actor);$targetToken=$this->token($target);$this->authenticate($actorToken);
        $body=['reason'=>'Assign fleet setup','agencies'=>[['id'=>$agency->getId(),'roles'=>['employee'],'allowedPermissions'=>['vehicle.create','pricing.manage']]]];$this->putMembership($company,$target,$body);$this->assertResponseIsSuccessful();$this->authenticate($targetToken);
        $this->httpClient->request('GET','/api/workspaces/'.$company->getId().'/agencies/'.$agency->getId().'/access');$this->assertResponseIsSuccessful();$this->assertContains('vehicle.create',$this->data()['permissions']);$this->assertNotContains('vehicle.update',$this->data()['permissions']);$this->assertNotContains('vehicle.image_upload',$this->data()['permissions']);
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());$profile=['marque'=>'Dacia','modele'=>'Sandero','annee'=>2024,'kilometrageActuel'=>15000,'typeCarburant'=>'essence','prixJour'=>'250.00'];
        $this->httpClient->request('POST','/api/workspaces/vehicles',server:['CONTENT_TYPE'=>'application/json'],content:json_encode($profile));$this->assertResponseStatusCodeSame(201);
        $this->authenticate($actorToken);$body['reason']='Withdraw fleet setup';$body['agencies'][0]['deniedPermissions']=['vehicle.create'];$this->putMembership($company,$target,$body);$this->assertResponseIsSuccessful();$this->authenticate($targetToken);
        $this->httpClient->request('POST','/api/workspaces/vehicles',server:['CONTENT_TYPE'=>'application/json'],content:json_encode($profile));$this->assertResponseStatusCodeSame(403);$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM voiture'));
        $this->assertSame(['ROLE_USER'],json_decode($this->db()->fetchOne('SELECT roles FROM utilisateur WHERE id=?',[$target->getId()]),true));
    }

    public function testCompanyOwnerCannotUsePlatformProvisioningOrElevateSelf(): void
    {
        $company = $this->company('A'); $target = $this->makeUser('owner@test.local', ['ROLE_ADMIN'], null);
        $this->member($company, $target, true); $this->authenticate($this->token($target));
        $this->putMembership($company, $target, ['reason' => 'Not permitted', 'owner' => true]);
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM workspace_access_change'));
    }

    public function testLegacyAdminIsNotImplicitlyPlatformAdministrator(): void
    {
        $company = $this->company('A'); $actor = $this->makeUser('legacyadmin@test.local', ['ROLE_ADMIN'], null);
        $target = $this->makeUser('legacytarget@test.local', ['ROLE_USER'], null); $this->authenticate($this->token($actor));
        $this->putMembership($company, $target, ['reason' => 'Not permitted', 'owner' => true]);
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM company_membership'));
    }

    public function testCrossCompanyAgencyRejectsWholeRequestWithoutPartialGrant(): void
    {
        $a = $this->company('A'); $b = $this->company('B'); $aa = $this->agency($a, 'AA'); $bb = $this->agency($b, 'BB');
        $actor = $this->makeUser('crossactor@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('crosstarget@test.local', ['ROLE_USER'], null); $this->authenticate($this->token($actor));
        $this->putMembership($a, $target, ['reason' => 'Invalid mix', 'owner' => true, 'agencies' => [
            ['id' => $aa->getId(), 'roles' => ['manager']], ['id' => $bb->getId(), 'roles' => ['employee']]]]);
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM company_membership'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM workspace_access_change'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT scoped_access_enabled FROM utilisateur WHERE id = ?', [$target->getId()]));
    }

    public function testMembershipSuspensionPreservesAuditAndCannotRestoreLegacyAccess(): void
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1');
        $actor = $this->makeUser('revokeactor@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('revoketarget@test.local', ['ROLE_ADMIN'], null);
        $actorToken = $this->token($actor); $targetToken = $this->token($target); $this->authenticate($actorToken);
        $this->putMembership($company, $target, ['reason' => 'Grant', 'owner' => true]); $this->assertResponseIsSuccessful();
        $this->authenticate($targetToken);
        $this->httpClient->request('GET', '/api/workspaces/'.$company->getId().'/agencies/'.$agency->getId().'/access'); $this->assertResponseIsSuccessful();
        $this->authenticate($actorToken);
        $this->putMembership($company, $target, ['reason' => 'Suspend', 'active' => false]); $this->assertResponseIsSuccessful();
        $this->authenticate($targetToken);
        $this->httpClient->request('GET', '/api/workspaces/'.$company->getId().'/agencies/'.$agency->getId().'/access'); $this->assertResponseStatusCodeSame(404);
        $this->httpClient->request('GET', '/api/depense'); $this->assertResponseStatusCodeSame(403);
        $this->assertSame(2, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM workspace_access_change'));
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM company_membership'));
    }

    public function testRemovingPlatformRoleRevokesProvisioningWithSameToken(): void
    {
        $company = $this->company('A'); $actor = $this->makeUser('rootrevoke@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('roottarget@test.local', ['ROLE_USER'], null); $this->authenticate($this->token($actor));
        $this->db()->update('utilisateur', ['roles' => '["ROLE_USER"]'], ['id' => $actor->getId()]);
        $this->putMembership($company, $target, ['reason' => 'After revocation', 'owner' => true]);
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM company_membership'));
    }

    public function testAuditFailureRollsBackGrantAndAccountEnrollment(): void
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1');
        $actor = $this->makeUser('auditactor@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('audittarget@test.local', ['ROLE_USER'], null);
        $this->authenticate($this->token($actor));
        $this->em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void
            {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
                    if ($entity instanceof \App\Entity\WorkspaceAccessChange) throw new \RuntimeException('Audit store unavailable');
                }
            }
        });
        $this->putMembership($company, $target, ['reason' => 'Must remain atomic', 'owner' => true,
            'agencies' => [['id' => $agency->getId(), 'roles' => ['manager']]]]);
        $this->assertResponseStatusCodeSame(500);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM company_membership'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM agency_membership'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM workspace_access_change'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT scoped_access_enabled FROM utilisateur WHERE id = ?', [$target->getId()]));
    }

    public function testLegacyUserEditorCannotMintPlatformRole(): void
    {
        $actor = $this->makeUser('oldeditor@test.local', ['ROLE_ADMIN'], null);
        $target = $this->makeUser('editor-target@test.local', ['ROLE_STAFF'], null);
        $this->authenticate($this->token($actor));
        $this->httpClient->request('PUT', '/api/utilisateur/'.$target->getId(), server: ['CONTENT_TYPE' => 'application/json'], content: '{"roles":["ROLE_PLATFORM_ADMIN"]}');
        $this->assertResponseStatusCodeSame(400);
        $this->assertSame(['ROLE_STAFF'], json_decode($this->db()->fetchOne('SELECT roles FROM utilisateur WHERE id = ?', [$target->getId()]), true));
    }

    public function testDisabledPlatformActorCannotGrantWithExistingToken(): void
    {
        $company = $this->company('A'); $actor = $this->makeUser('disabled-root@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('disabled-root-target@test.local', ['ROLE_USER'], null);
        $this->authenticate($this->token($actor));
        $this->db()->update('utilisateur', ['actif' => 0], ['id' => $actor->getId()]);
        $this->putMembership($company, $target, ['reason' => 'Must be refused', 'owner' => true]);
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM company_membership'));
    }

    #[DataProvider('invalidAgencyFields')]
    public function testInvalidAgencyAuthorityCannotCreateGrant(array $fields): void
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1');
        $actor = $this->makeUser('invalid-agency-actor@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('invalid-agency-target@test.local', ['ROLE_USER'], null);
        $this->authenticate($this->token($actor));
        $this->putMembership($company, $target, ['reason' => 'Invalid authority', 'agencies' => [array_merge(['id' => $agency->getId()], $fields)]]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM company_membership'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM workspace_access_change'));
    }

    public static function invalidAgencyFields(): iterable
    {
        yield 'platform role is never agency scoped' => [['roles' => ['ROLE_PLATFORM_ADMIN']]];
        yield 'nested roles rejected cleanly' => [['roles' => [['manager']]]];
        yield 'unknown grant rejected' => [['allowedPermissions' => ['platform.admin']]];
    }

    public function testDuplicateAgencyEntriesCannotPartiallyGrant(): void
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1');
        $actor = $this->makeUser('duplicate-actor@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('duplicate-target@test.local', ['ROLE_USER'], null); $this->authenticate($this->token($actor));
        $entry = ['id' => $agency->getId(), 'roles' => ['employee']];
        $this->putMembership($company, $target, ['reason' => 'Duplicate input', 'agencies' => [$entry, $entry]]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM agency_membership'));
    }

    public function testPlatformActorCannotUseTenantOwnerGrantAsUntimedSupportAccess(): void
    {
        $company = $this->company('A'); $actor = $this->makeUser('self-root@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $this->authenticate($this->token($actor));
        $this->putMembership($company, $actor, ['reason' => 'Not a support session', 'owner' => true]);
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM company_membership'));
    }

    #[DataProvider('invalidBodies')]
    public function testInvalidRequestCannotLeaveMembershipOrAudit(array $body): void
    {
        $company = $this->company('A'); $actor = $this->makeUser('invalidactor@test.local', ['ROLE_PLATFORM_ADMIN'], null);
        $target = $this->makeUser('invalidtarget@test.local', ['ROLE_USER'], null); $this->authenticate($this->token($actor));
        $this->putMembership($company, $target, $body); $this->assertResponseStatusCodeSame(422);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM company_membership'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM workspace_access_change'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT scoped_access_enabled FROM utilisateur WHERE id = ?', [$target->getId()]));
    }

    public static function invalidBodies(): iterable
    {
        yield 'missing reason' => [['owner' => true]];
        yield 'whitespace reason' => [['reason' => '  ', 'owner' => true]];
        yield 'global roles forbidden' => [['reason' => 'x', 'roles' => ['ROLE_PLATFORM_ADMIN']]];
        yield 'strict boolean' => [['reason' => 'x', 'owner' => 'true']];
        yield 'unknown permission' => [['reason' => 'x', 'deniedPermissions' => ['undeclared.action']]];
        yield 'null agencies' => [['reason' => 'x', 'agencies' => null]];
        yield 'invalid permission shape' => [['reason' => 'x', 'deniedPermissions' => 'payment.refund']];
    }
}
