<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Entity\Client;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkspaceCustomerWriteTest extends ApiTestCase
{
    use WorkspaceFixtures;

    private function scope(array $roles = ['employee']): array
    {
        $company = $this->company('Writable'); $other = $this->company('Other');
        $agency = $this->agency($company, 'A'); $sibling = $this->agency($company, 'Sibling'); $foreign = $this->agency($other, 'B');
        // Its legacy bureau is deliberately unrelated to the selected workspace.
        $user = $this->makeUser('writer@test.local', ['ROLE_USER'], $foreign);
        $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, $roles);
        $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('company', 'agency', 'sibling', 'foreign', 'user', 'member', 'assignment');
    }

    private function customer(string $name, $agency, ?string $cin = null): Client
    {
        $client = $this->makeClientEntity($name); $client->setBureau($agency)->setCin($cin); $this->em->flush(); return $client;
    }

    private function write(string $method, string $url, array $data): void
    {
        $this->httpClient->request($method, $url, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($data));
    }

    public function testNameOnlyCreationUsesSelectedAgencyAndAuthenticatedCreatorAndAudit(): void
    {
        $s = $this->scope(); $this->write('POST', '/api/client?bureauId='.$s['foreign']->getId(), ['nom' => '  Minimal  ']);
        $this->assertResponseStatusCodeSame(201);
        $row = $this->db()->fetchAssociative('SELECT * FROM client');
        $this->assertSame('Minimal', $row['nom']); $this->assertNull($row['telephone']);
        $this->assertSame($s['agency']->getId(), (int) $row['bureau_id']); $this->assertSame($s['user']->getId(), (int) $row['cree_par_id']);
        $log = $this->db()->fetchAssociative("SELECT * FROM activity_log WHERE entity_type = 'Client'");
        $this->assertSame('CREATE', $log['action']); $this->assertSame((int) $row['id'], (int) $log['entity_id']);
        $this->assertSame($s['agency']->getId(), (int) $log['bureau_id']);
        $this->assertSame($s['user']->getId(), (int) $log['user_id']);
    }

    public function testPartialUpdateKeepsOwnershipAndLogsAllChangedProfileFields(): void
    {
        $s = $this->scope(); $client = $this->customer('Original', $s['agency'], 'LOCAL-IDENTITY');
        $before = $this->db()->fetchAssociative('SELECT * FROM client WHERE id = ?', [$client->getId()]);
        $this->write('PUT', '/api/client/'.$client->getId(), ['email' => 'new@example.test', 'adresseEtranger' => 'New address', 'dateNaissance' => '1990-02-03']);
        $this->assertResponseIsSuccessful();
        $row = $this->db()->fetchAssociative('SELECT * FROM client WHERE id = ?', [$client->getId()]);
        foreach (['nom', 'cin', 'bureau_id', 'cree_par_id', 'cree_au'] as $field) $this->assertSame($before[$field], $row[$field]);
        $log = $this->db()->fetchAssociative("SELECT * FROM activity_log WHERE action = 'UPDATE'");
        $new = json_decode($log['new_data'], true); $old = json_decode($log['old_data'], true);
        $this->assertSame('new@example.test', $new['email']); $this->assertSame('New address', $new['adresseEtranger']);
        $this->assertSame('1990-02-03', $new['dateNaissance']); $this->assertNull($old['email']);
        $this->assertSame($s['agency']->getId(), (int) $log['bureau_id']);
    }

    public function testForeignSiblingArchivedAndMissingUpdatesReturnNotFound(): void
    {
        $s = $this->scope(); $foreign = $this->customer('Foreign', $s['foreign']); $sibling = $this->customer('Sibling', $s['sibling']);
        $archived = $this->customer('Archived', $s['agency']);
        $this->db()->update('client', ['deleted_at' => '2026-01-01 00:00:00'], ['id' => $archived->getId()]);
        foreach ([$foreign->getId(), $sibling->getId(), $archived->getId(), 9999999] as $id) {
            $this->write('PUT', '/api/client/'.$id, ['nom' => 'Forbidden']); $this->assertResponseStatusCodeSame(404);
        }
        $this->assertSame(0, (int) $this->db()->fetchOne("SELECT COUNT(*) FROM client WHERE nom = 'Forbidden'"));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }

    #[DataProvider('invalidProfiles')]
    public function testInvalidCreationCannotPersistProfileOrHistory(string $json, int $status): void
    {
        $this->scope();
        $this->httpClient->request('POST', '/api/client', server: ['CONTENT_TYPE' => 'application/json'], content: $json);
        $this->assertResponseStatusCodeSame($status);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM client'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }

    public static function invalidProfiles(): iterable
    {
        yield 'malformed' => ['{', 400]; yield 'list' => ['[]', 400]; yield 'null' => ['null', 400];
        foreach ([[], ['nom' => ' '], ['nom' => null], ['nom' => 3], ['nom' => str_repeat('x', 101)],
            ['nom' => 'Good', 'dateNaissance' => '2026-02-30'], ['nom' => 'Good', 'cin' => ['array']],
            ['nom' => 'Good', 'telephone' => str_repeat('1', 21)], ['nom' => 'Good', 'nomExtra' => 'x']] as $i => $data) {
            yield 'invalid-'.$i => [json_encode((object) $data), 422];
        }
        foreach (['bureauId', 'bureau', 'companyId', 'creePar', 'creeAu', 'deletedAt', 'roles', 'id'] as $field) {
            yield 'server-owned-'.$field => [json_encode(['nom' => 'Good', $field => 1]), 422];
        }
    }

    public function testInvalidPartialUpdateIsAtomicAndDoesNotChangeOriginalProfile(): void
    {
        $s = $this->scope(); $client = $this->customer('Original', $s['agency']);
        $this->write('PUT', '/api/client/'.$client->getId(), ['nom' => 'Changed', 'dateNaissance' => 'invalid']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame('Original', $this->db()->fetchOne('SELECT nom FROM client WHERE id = ?', [$client->getId()]));
        $this->write('PUT', '/api/client/'.$client->getId(), ['nom' => '']); $this->assertResponseStatusCodeSame(422);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }

    #[DataProvider('identityFields')]
    public function testCrossCompanyIdentitiesAreIndependentButLocalDuplicateIsConflict(string $field, string $column): void
    {
        $s = $this->scope(); $foreign = $this->customer('Private foreign record', $s['foreign']);
        $this->db()->update('client', [$column => 'SHARED-ID'], ['id' => $foreign->getId()]);
        $this->write('POST', '/api/client', ['nom' => 'Local', $field => 'SHARED-ID']); $this->assertResponseStatusCodeSame(201);
        $this->write('POST', '/api/client', ['nom' => 'Duplicate', $field => 'SHARED-ID']); $this->assertResponseStatusCodeSame(409);
        $this->assertStringNotContainsString('Private foreign record', $this->httpClient->getResponse()->getContent());
        $this->assertSame(2, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM client'));
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }

    public static function identityFields(): iterable
    {
        yield ['cin', 'cin']; yield ['passeport', 'passeport']; yield ['permisConduite', 'permis_conduite'];
    }

    #[DataProvider('identityFields')]
    public function testDatabaseConstraintAlsoProtectsIdentityAgainstRacingInsert(string $field, string $column): void
    {
        $s = $this->scope(); $this->write('POST', '/api/client', ['nom' => 'First', $field => 'RACING-ID']);
        $this->assertResponseStatusCodeSame(201);
        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
        $this->db()->insert('client', ['nom' => 'Concurrent duplicate', $column => 'RACING-ID',
            'bureau_id' => $s['agency']->getId(), 'adresse_maroc' => '', 'cree_au' => '2026-01-01 00:00:00']);
    }

    public function testDowngradeRefusesToCollapseIndependentCompanyIdentities(): void
    {
        $s = $this->scope(); $this->customer('Foreign', $s['foreign'], 'INDEPENDENT');
        $this->customer('Local', $s['agency'], 'INDEPENDENT');
        require_once dirname(__DIR__, 2).'/src/Migrations/Version20261220094446.php';
        $migration = new \DoctrineMigrations\Version20261220094446($this->db(), new \Psr\Log\NullLogger());
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class);
        $migration->down(new \Doctrine\DBAL\Schema\Schema());
    }

    public function testMissingOrMismatchedAgencyCannotCreateAndBodyCannotMoveCustomer(): void
    {
        $s = $this->scope(); $client = $this->customer('Stable', $s['agency']);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', '');
        $this->write('POST', '/api/client', ['nom' => 'No context']); $this->assertResponseStatusCodeSame(400);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $s['foreign']->getId());
        $this->write('POST', '/api/client', ['nom' => 'Wrong context']); $this->assertResponseStatusCodeSame(404);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $s['agency']->getId());
        $this->write('PUT', '/api/client/'.$client->getId(), ['nom' => 'Moved', 'bureauId' => $s['foreign']->getId()]);
        $this->assertResponseStatusCodeSame(422);
        $row = $this->db()->fetchAssociative('SELECT nom, bureau_id FROM client WHERE id = ?', [$client->getId()]);
        $this->assertSame('Stable', $row['nom']); $this->assertSame($s['agency']->getId(), (int) $row['bureau_id']);
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM client'));
    }

    public function testConflictingIdentityUpdateDoesNotChangeAnyOtherField(): void
    {
        $s = $this->scope(); $this->customer('Existing', $s['agency'], 'TAKEN'); $client = $this->customer('Unchanged', $s['agency']);
        $this->write('PUT', '/api/client/'.$client->getId(), ['nom' => 'Must roll back', 'cin' => 'TAKEN']); $this->assertResponseStatusCodeSame(409);
        $row = $this->db()->fetchAssociative('SELECT nom, cin FROM client WHERE id = ?', [$client->getId()]);
        $this->assertSame(['nom' => 'Unchanged', 'cin' => null], $row);
    }

    public function testSameNameAndBlankIdentityDoNotBlockAnotherPerson(): void
    {
        $this->scope();
        for ($i = 0; $i < 2; $i++) {
            $this->write('POST', '/api/client', ['nom' => 'Same Name', 'cin' => '', 'passeport' => '', 'permisConduite' => '']);
            $this->assertResponseStatusCodeSame(201);
        }
        $this->assertSame(2, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM client WHERE cin IS NULL'));
    }

    public function testAccountantCannotWriteUntilExplicitGrantAndDenialAlwaysWins(): void
    {
        $s = $this->scope(['accountant']); $this->write('POST', '/api/client', ['nom' => 'Denied']); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['allowed_permissions' => json_encode(['customer.create'])], ['id' => $s['assignment']->getId()]);
        $this->write('POST', '/api/client', ['nom' => 'Allowed']); $this->assertResponseStatusCodeSame(201);
        $this->db()->update('company_membership', ['denied_permissions' => json_encode(['customer.create'])], ['id' => $s['member']->getId()]);
        $this->write('POST', '/api/client', ['nom' => 'Denied again']); $this->assertResponseStatusCodeSame(403);
    }

    public function testIdenticalUpdateDoesNotChangeTimestampOrDuplicateHistory(): void
    {
        $s = $this->scope(); $client = $this->customer('Original', $s['agency']);
        $this->write('PUT', '/api/client/'.$client->getId(), ['nom' => 'Original']); $this->assertResponseIsSuccessful();
        $this->assertNull($this->db()->fetchOne('SELECT edit_au FROM client WHERE id = ?', [$client->getId()]));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }

    public function testAgencyRevocationWithSameTokenPreventsWrite(): void
    {
        $s = $this->scope(); $this->write('POST', '/api/client', ['nom' => 'Before']); $this->assertResponseStatusCodeSame(201);
        $this->db()->update('agency_membership', ['active' => 0], ['id' => $s['assignment']->getId()]);
        $this->write('POST', '/api/client', ['nom' => 'After']); $this->assertResponseStatusCodeSame(404);
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM client'));
    }

    #[DataProvider('writeKinds')]
    public function testActivityFailureRollsBackCreationOrUpdate(bool $updating): void
    {
        $s = $this->scope(); $client = $updating ? $this->customer('Before', $s['agency']) : null;
        $this->em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void
            {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
                    if ($entity instanceof ActivityLog) throw new \RuntimeException('Activity store unavailable');
                }
            }
        });
        $this->write($updating ? 'PUT' : 'POST', $updating ? '/api/client/'.$client->getId() : '/api/client', ['nom' => 'After']);
        $this->assertResponseStatusCodeSame(500);
        $this->assertSame($updating ? ['Before'] : [], $this->db()->fetchFirstColumn('SELECT nom FROM client'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }

    public static function writeKinds(): iterable { yield [false]; yield [true]; }
}
