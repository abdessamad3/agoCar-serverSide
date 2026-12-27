<?php
declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\{ActivityLog, FinancialAccount, FinancialAccountEntry, Utilisateur};
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceOpeningCorrectionsTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private function scope(string $role = 'accountant', bool $grant = true, bool $owner = false): array
    {
        $company = $this->company('Opening correction'); $agency = $this->agency($company, 'Local');
        $other = $this->agency($company, 'Other'); $foreign = $this->agency($this->company('Foreign'), 'Outside');
        $user = $this->makeUser('opening-correction@test.local', ['ROLE_USER'], $foreign);
        $member = $this->member($company, $user, $owner); $assignment = $this->assign($member, $agency, [$role]);
        if ($grant) $assignment->setAllowedPermissions(['financial.account_correct_opening']);
        $accounts = [];
        foreach ([$agency, $other, $foreign] as $n => $bureau) {
            $account = new FinancialAccount($bureau, $bureau->getCompany()->getId(), $user->getId(), [
                'requestKey' => 'opening-fixture-'.$n, 'name' => 'Existing bank', 'kind' => 'bank', 'openingAmount' => '2000.00',
                'openedAt' => new \DateTimeImmutable('2026-01-01T00:00:00Z'), 'reason' => 'Existing actual funds']);
            $this->em->persist($account); $this->em->persist(new FinancialAccountEntry($account, $user->getId())); $accounts[] = $account;
        }
        $this->em->flush(); [$account, $otherAccount, $foreignAccount] = $accounts;
        $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string)$company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string)$agency->getId());
        return compact('company', 'agency', 'user', 'member', 'assignment', 'account', 'otherAccount', 'foreignAccount');
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function payload(array $extra = []): array
    {
        return array_replace(['expectedVersion' => 1, 'requestKey' => 'correct-original-opening', 'newAmount' => '1800.00',
            'correctedAt' => '2026-02-01T00:00:00Z', 'reason' => 'Opening was entered incorrectly'], $extra);
    }
    private function record(array $scope, array $extra = []): void
    {
        $this->httpClient->request('POST', '/api/financial-accounts/'.$scope['account']->getId().'/opening-corrections',
            server: ['CONTENT_TYPE' => 'application/json'], content: json_encode((object)$this->payload($extra)));
    }
    public function testCorrectionRetainsOriginalAndOnlyPostsDifferenceAndHistory(): void
    {
        $s = $this->scope(); $original = $this->db()->fetchAssociative("SELECT * FROM financial_account_entry WHERE account_id=? AND entry_key='opening'", [$s['account']->getId()]);
        $this->record($s); $this->assertResponseIsSuccessful(); $proof = $this->body();
        $this->assertSame('-200.00', $proof['adjustmentAmount']); $this->assertSame('0.00', $proof['newOperatingExpense']);
        $this->assertSame('0.00', $proof['newRentalRevenue']);
        $this->assertSame($original, $this->db()->fetchAssociative("SELECT * FROM financial_account_entry WHERE account_id=? AND entry_key='opening'", [$s['account']->getId()]));
        $this->assertSame('2000.00', $this->db()->fetchOne('SELECT opening_amount FROM financial_account WHERE id=?', [$s['account']->getId()]));
        $this->assertSame(0, (int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
        $this->assertSame(0, (int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));
        $this->httpClient->request('GET', '/api/financial-accounts/'.$s['account']->getId()); $this->assertResponseIsSuccessful();
        $this->assertSame('1800.00', $this->body()['recordedBalance']); $this->assertSame('1800.00', $this->body()['currentOpeningAmount']);
        $this->assertSame(2, $this->body()['openingVersion']); $this->assertSame('2000.00', $this->body()['openingAmount']);
        $this->record($s, ['expectedVersion' => 2, 'requestKey' => 'second-opening-correction', 'newAmount' => '2100.00']);
        $this->assertResponseIsSuccessful(); $this->assertSame('300.00', $this->body()['adjustmentAmount']);
        $this->record($s); $this->assertResponseIsSuccessful(); $this->assertSame($proof, $this->body());
        $this->httpClient->request('GET', '/api/financial-accounts/'.$s['account']->getId().'/opening-corrections?limit=1');
        $this->assertResponseIsSuccessful(); $this->assertSame(2, $this->body()['meta']['total']);
        $this->assertCount(1, $this->body()['data']); $this->assertSame('2100.00', $this->body()['account']['recordedBalance']);
    }
    #[DataProvider('roles')]
    public function testNewCorrectionAuthorityRequiresExplicitGrantEvenForOwner(string $role, bool $owner): void
    {
        $s = $this->scope($role, false, $owner); $this->record($s); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['allowed_permissions' => json_encode(['financial.account_correct_opening', 'report.financial_view'])], ['id' => $s['assignment']->getId()]);
        $this->record($s); $this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership', ['denied_permissions' => json_encode(['financial.account_correct_opening'])], ['id' => $s['assignment']->getId()]);
        $this->record($s); $this->assertResponseStatusCodeSame(403);
    }
    public static function roles(): iterable { foreach (['accountant', 'manager', 'employee'] as $role) yield [$role, false]; yield ['employee', true]; }
    #[DataProvider('invalidInputs')]
    public function testStrictInputOrVersionConflictDoesNotPost(array $extra, int $status): void
    {
        $s = $this->scope(); $this->record($s, $extra); $this->assertResponseStatusCodeSame($status);
        $this->assertSame(0, (int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_opening_correction'));
        $this->assertSame(3, (int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public static function invalidInputs(): iterable
    {
        foreach ([['newAmount' => '-1.00'], ['newAmount' => '1.001'], ['newAmount' => 1.2], ['newAmount' => null],
            ['newAmount' => '100000000.00'], ['correctedAt' => '2026-02-30T00:00:00Z'], ['correctedAt' => '2099-01-01T00:00:00Z'],
            ['correctedAt' => '2026-02-01'], ['reason' => ' '], ['requestKey' => 'x'], ['expectedVersion' => '1'], ['expectedVersion' => 0],
            ['companyId' => 1], ['openedAt' => '2026-01-02T00:00:00Z'], ['balance' => '1800.00']] as $extra) yield [$extra, 422];
        yield [['expectedVersion' => 2], 409]; yield [['newAmount' => '2000.00'], 409];
        yield [['correctedAt' => '2025-12-31T00:00:00Z'], 409];
    }
    public function testForeignScopeMissingVersionAndChangedKeyReuse(): void
    {
        $s = $this->scope(); foreach (['otherAccount', 'foreignAccount'] as $key) { $x = $s; $x['account'] = $s[$key]; $this->record($x); $this->assertResponseStatusCodeSame(404); }
        $data = $this->payload(); unset($data['expectedVersion']);
        $this->httpClient->request('POST', '/api/financial-accounts/'.$s['account']->getId().'/opening-corrections', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($data));
        $this->assertResponseStatusCodeSame(428); $this->record($s); $this->assertResponseIsSuccessful();
        $this->record($s, ['newAmount' => '1700.00']); $this->assertResponseStatusCodeSame(409);
    }
    #[DataProvider('corruptions')]
    public function testCorruptProofOrOrphanEntryBlocksReadsAndFurtherCorrections(string $kind): void
    {
        $s = $this->scope(); $this->record($s); $this->assertResponseIsSuccessful(); $proof = $this->body();
        if ($kind === 'missing') $this->db()->delete('financial_opening_correction', ['id' => $proof['id']]);
        elseif ($kind === 'entry') $this->db()->update('financial_account_entry', ['amount' => '-201.00'], ['id' => $proof['ledgerEntryId']]);
        elseif ($kind === 'scope') $this->db()->update('financial_opening_correction', ['bureau_id' => 999], ['id' => $proof['id']]);
        elseif ($kind === 'account') $this->db()->update('financial_opening_correction', ['account_id' => $s['otherAccount']->getId()], ['id' => $proof['id']]);
        elseif ($kind === 'version') $this->db()->update('financial_opening_correction', ['source_version' => 3], ['id' => $proof['id']]);
        else $this->db()->update('financial_opening_correction', ['old_amount' => '2100.00'], ['id' => $proof['id']]);
        $this->httpClient->request('GET', '/api/financial-accounts/'.$s['account']->getId()); $this->assertResponseStatusCodeSame(409);
        $this->record($s, ['expectedVersion' => 2, 'requestKey' => 'later-correction-attempt', 'newAmount' => '1700.00']); $this->assertResponseStatusCodeSame(409);
    }
    public static function corruptions(): iterable { foreach (['missing', 'entry', 'scope', 'account', 'version', 'chain'] as $kind) yield [$kind]; }
    public function testAuditFailureRollsBackProofAndEntry(): void
    {
        $s = $this->scope(); $em = self::getContainer()->get('doctrine')->getManager(); $user = $em->find(Utilisateur::class, $s['user']->getId());
        $em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $x)
                    if ($x instanceof ActivityLog && $x->getEntityType() === 'FinancialOpeningCorrection') throw new \RuntimeException('Correction audit unavailable');
            }
        });
        $request = Request::create('/opening-corrections', 'POST', server: ['HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId()], content: json_encode($this->payload()));
        try { self::getContainer()->get(\App\Service\WorkspaceOpeningCorrections::class)->record($user, $request, $s['account']->getId()); $this->fail('Audit ignored'); }
        catch (\RuntimeException $e) { $this->assertSame('Correction audit unavailable', $e->getMessage()); }
        $this->assertSame(0, (int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_opening_correction'));
        $this->assertSame(3, (int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_account_entry'));
    }
    public function testArchiveBlocksNewCorrectionButRetainsExactRetry(): void
    {
        $s = $this->scope(); $this->record($s, ['newAmount' => '0.00']); $this->assertResponseIsSuccessful(); $proof = $this->body();
        $this->httpClient->request('POST', '/api/financial-accounts/'.$s['account']->getId().'/archive', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['expectedVersion' => 1, 'requestKey' => 'archive-corrected-bank', 'reason' => 'Actual original funds were zero']));
        $this->assertResponseIsSuccessful(); $this->record($s, ['newAmount' => '0.00']); $this->assertResponseIsSuccessful(); $this->assertSame($proof, $this->body());
        $this->record($s, ['expectedVersion' => 2, 'requestKey' => 'new-archived-correction', 'newAmount' => '100.00']); $this->assertResponseStatusCodeSame(409);
    }
    public function testMigrationCannotDiscardRetainedEvidence(): void
    {
        $s = $this->scope(); $this->record($s); $this->assertResponseIsSuccessful();
        require_once dirname(__DIR__, 2).'/src/Migrations/Version20261222120000.php';
        $migration = new \DoctrineMigrations\Version20261222120000($this->db(), new \Psr\Log\NullLogger());
        $this->expectException(\Doctrine\Migrations\Exception\AbortMigration::class); $migration->down(new \Doctrine\DBAL\Schema\Schema());
    }
    #[DataProvider('concurrentChanges')]
    public function testCommittedCorrectionOrRevocationOverridesOlderTransactionSnapshot(string $kind): void
    {
        $s = $this->scope(); $first = $this->db();
        $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test');
        $em = self::getContainer()->get('doctrine')->getManager(); $user = $em->find(Utilisateur::class, $s['user']->getId());
        $first->beginTransaction();
        try {
            $this->assertSame(0, (int)$first->fetchOne('SELECT COUNT(*) FROM financial_opening_correction'));
            $second->beginTransaction();
            if (in_array($kind, ['retry', 'stale'], true)) {
                $at = gmdate('Y-m-d H:i:s'); $d = $this->payload();
                $second->insert('financial_account_entry', ['account_id' => $s['account']->getId(), 'company_id' => $s['company']->getId(),
                    'bureau_id' => $s['agency']->getId(), 'entry_key' => 'opening-correction:1', 'kind' => 'opening_correction',
                    'amount' => '-200.00', 'occurred_at' => '2026-02-01 00:00:00', 'recorded_at' => $at,
                    'actor_user_id' => $s['user']->getId(), 'reason' => $d['reason']]);
                $second->insert('financial_opening_correction', ['account_id' => $s['account']->getId(), 'entry_id' => (int)$second->lastInsertId(),
                    'company_id' => $s['company']->getId(), 'bureau_id' => $s['agency']->getId(), 'actor_user_id' => $s['user']->getId(),
                    'source_version' => 1, 'request_key' => $d['requestKey'], 'reason' => $d['reason'], 'old_amount' => '2000.00',
                    'new_amount' => '1800.00', 'adjustment_amount' => '-200.00', 'corrected_at' => '2026-02-01 00:00:00', 'recorded_at' => $at]);
            } elseif ($kind === 'revocation') {
                $second->update('agency_membership', ['allowed_permissions' => '[]'], ['id' => $s['assignment']->getId()]);
            } else {
                $second->update('financial_account', ['bureau_id' => $s['otherAccount']->getBureau()->getId()], ['id' => $s['account']->getId()]);
            }
            $second->commit(); $this->assertSame(0, (int)$first->fetchOne('SELECT COUNT(*) FROM financial_opening_correction'));
            $data = $this->payload($kind === 'stale' ? ['requestKey' => 'different-stale-correction'] : []);
            $request = Request::create('/opening-corrections', 'POST', server: ['HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId()], content: json_encode($data));
            try {
                $result = self::getContainer()->get(\App\Service\WorkspaceOpeningCorrections::class)->record($user, $request, $s['account']->getId());
                if ($kind !== 'retry') $this->fail('Current committed state ignored');
                $this->assertSame('1800.00', $result['newAmount']);
            } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
                if ($kind !== 'stale') throw $e; $this->assertNotSame('', $e->getMessage());
            } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
                if ($kind !== 'revocation') throw $e; $this->assertNotSame('', $e->getMessage());
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e) {
                if ($kind !== 'scope') throw $e; $this->assertNotSame('', $e->getMessage());
            }
        } finally {
            while ($first->isTransactionActive()) $first->rollBack(); $second->close();
        }
        $this->assertSame(in_array($kind, ['retry', 'stale'], true) ? 1 : 0, (int)$first->fetchOne('SELECT COUNT(*) FROM financial_opening_correction'));
    }
    public static function concurrentChanges(): iterable { foreach (['retry', 'stale', 'revocation', 'scope'] as $kind) yield [$kind]; }
    public function testCorrectedOpeningChangesAvailableTransferFundsWithoutIncomeOrExpense(): void
    {
        $s = $this->scope(); $target = new FinancialAccount($s['agency'], $s['company']->getId(), $s['user']->getId(), [
            'requestKey' => 'local-cash-transfer-target', 'name' => 'Cash', 'kind' => 'cash', 'openingAmount' => '0.00',
            'openedAt' => new \DateTimeImmutable('2026-01-01T00:00:00Z'), 'reason' => 'No initial cash']);
        $this->em->persist($target); $this->em->persist(new FinancialAccountEntry($target, $s['user']->getId())); $this->em->flush();
        $this->record($s); $this->assertResponseIsSuccessful();
        $transfer = ['sourceAccountId' => $s['account']->getId(), 'targetAccountId' => $target->getId(), 'amount' => '1900.00',
            'transferredAt' => '2026-03-01T00:00:00Z', 'requestKey' => 'transfer-after-correction', 'reason' => 'Actual internal transfer', 'confirmedActualTransfer' => true];
        $this->httpClient->request('POST', '/api/financial-accounts/transfers', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($transfer));
        $this->assertResponseStatusCodeSame(409); $transfer['amount'] = '1800.00';
        $this->httpClient->request('POST', '/api/financial-accounts/transfers', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($transfer));
        $this->assertResponseIsSuccessful(); $this->record($s, ['expectedVersion' => 2, 'requestKey' => 'correct-after-real-transfer', 'newAmount' => '1700.00']);
        $this->assertResponseIsSuccessful();
        $this->httpClient->request('GET', '/api/financial-accounts/'.$s['account']->getId()); $this->assertResponseIsSuccessful();
        $this->assertSame('-100.00', $this->body()['recordedBalance']);
        $this->assertSame(0, (int)$this->db()->fetchOne('SELECT COUNT(*) FROM depense'));
        $this->assertSame(0, (int)$this->db()->fetchOne('SELECT COUNT(*) FROM paiement'));
    }
    public function testCorrectionCannotOverflowCurrentOrdinaryAccountBalance(): void
    {
        $s=$this->scope();$cash=new FinancialAccount($s['agency'],$s['company']->getId(),$s['user']->getId(),[
            'requestKey'=>'large-actual-cash-opening','name'=>'Actual cash','kind'=>'cash','openingAmount'=>'99999999.99',
            'openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Actual existing cash']);
        $this->em->persist($cash);$this->em->persist(new FinancialAccountEntry($cash,$s['user']->getId()));$this->em->flush();
        $this->httpClient->request('POST','/api/financial-accounts/transfers',server:['CONTENT_TYPE'=>'application/json'],content:json_encode([
            'sourceAccountId'=>$cash->getId(),'targetAccountId'=>$s['account']->getId(),'amount'=>'99997999.99','requestKey'=>'actual-ordinary-bank-deposit',
            'transferredAt'=>'2026-02-02T00:00:00Z','reason'=>'Actual bank deposit','confirmedActualTransfer'=>true]));
        $this->assertResponseIsSuccessful();$this->record($s,['newAmount'=>'2001.00']);$this->assertResponseStatusCodeSame(409);
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM financial_opening_correction'));
    }
}
