<?php

namespace App\Tests\Command;

use App\Command\SetupClientCommand;
use App\Tests\Support\TestDatabaseGuard;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Phase 12.3 Stage 1: SetupClientCommand is destructive (TRUNCATEs every
 * business table) and used to have a hardcoded admin email/password with no
 * safeguards at all. These tests cover the hardening: no hardcoded
 * credentials, a hard refusal in 'prod', a required confirmation before
 * wiping, and a safe, non-destructive failure when required input is
 * missing in non-interactive mode.
 */
final class SetupClientCommandTest extends KernelTestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->db = self::getContainer()->get(Connection::class);

        TestDatabaseGuard::assertSafe($this->db, self::$kernel->getEnvironment());

        $this->db->executeStatement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach (['paiement_depense', 'depense', 'expense_vat_assessment', 'company_vat_policy', 'fournisseur', 'expense_payment_receipt', 'workspace_expense_record', 'financial_company_lock', 'cash_settlement_decision', 'cash_settlement_request', 'cash_review', 'expense_attachment', 'supplier_state_change', 'supplier_profile_change', 'shared_bank_opening_correction', 'shared_bank_state_change', 'shared_bank_access', 'shared_bank_account', 'financial_opening_correction', 'financial_account_state_change', 'financial_account_transfer', 'rental_payment_correction', 'rental_payment_void', 'credit_refund_receipt_access', 'customer_credit_refund', 'customer_credit_restoration', 'customer_credit_use', 'customer_credit', 'cancellation_fee_payment', 'refund_receipt_access', 'rental_refund', 'rental_payment_receipt', 'financial_account_entry', 'financial_account', 'rental_cancellation_fee_decision', 'rental_cancellation', 'rental_agreement_revision', 'rental_confirmation', 'rental_follow_up', 'rental_price_acceptance', 'rental_policy_change', 'agency_rental_policy', 'rental_policy', 'workspace_access_change', 'agency_membership', 'company_membership', 'utilisateur', 'bureau', 'company', 'parametres', 'conditions_contrat'] as $t) {
                $this->db->executeStatement("TRUNCATE TABLE `$t`");
            }
            $this->db->executeStatement('INSERT INTO workspace_mode_state (id, enabled, activated_at) VALUES (1, 0, NULL) ON DUPLICATE KEY UPDATE enabled = 0, activated_at = NULL');
        } finally {
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    public function testForceCannotEraseWorkspaceAuditHistory(): void
    {
        $this->db->insert('workspace_access_change', [
            'actor_user_id' => 0, 'company_id' => 99, 'target_user_id' => 99,
            'reason' => 'Preserve historical access review', 'before_state' => '[]', 'after_state' => '[]',
            'created_at' => '2026-12-19 12:00:00',
        ]);
        $tester = new CommandTester($this->makeCommand());
        $exit = $tester->execute(['--admin-email' => 'reset@test.local', '--admin-password' => 'Password123', '--force' => true], ['interactive' => false]);
        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('legacy reset is disabled', preg_replace('/\s+/', ' ', $tester->getDisplay()));
        $this->assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM workspace_access_change'));
        $this->assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM utilisateur'));
    }

    public function testForceCannotReopenLegacyModeAfterAllGrantsWereRemoved(): void
    {
        $this->db->executeStatement('UPDATE workspace_mode_state SET enabled = 1, activated_at = CURRENT_TIMESTAMP() WHERE id = 1');
        $tester = new CommandTester($this->makeCommand());
        $exit = $tester->execute(['--admin-email' => 'reset@test.local', '--admin-password' => 'Password123', '--force' => true], ['interactive' => false]);
        $this->assertSame(Command::FAILURE, $exit);
        $this->assertSame(1, (int) $this->db->fetchOne('SELECT enabled FROM workspace_mode_state WHERE id = 1'));
        $this->assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM utilisateur'));
    }

    private function makeCommand(string $environment = 'test'): SetupClientCommand
    {
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getEnvironment')->willReturn($environment);

        return new SetupClientCommand($this->db, $hasher, $kernel);
    }

    public function testRefusesToRunInProd(): void
    {
        $tester = new CommandTester($this->makeCommand('prod'));
        $exit = $tester->execute(
            ['--admin-email' => 'a@test.local', '--admin-password' => 'Password123'],
            ['interactive' => false]
        );

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('Refusing', $tester->getDisplay());

        $count = (int) $this->db->fetchOne('SELECT COUNT(*) FROM utilisateur');
        $this->assertSame(0, $count, 'Nothing should have been written when refused for the prod environment.');
    }

    public function testFailsWithoutEmailWhenNonInteractive(): void
    {
        $tester = new CommandTester($this->makeCommand());
        $exit = $tester->execute(['--admin-password' => 'Password123'], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('admin-email', $tester->getDisplay());

        $count = (int) $this->db->fetchOne('SELECT COUNT(*) FROM utilisateur');
        $this->assertSame(0, $count);
    }

    public function testFailsWithoutPasswordWhenNonInteractive(): void
    {
        $tester = new CommandTester($this->makeCommand());
        $exit = $tester->execute(['--admin-email' => 'a@test.local'], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('admin-password', $tester->getDisplay());
    }

    public function testRejectsAWeakPassword(): void
    {
        $tester = new CommandTester($this->makeCommand());
        $exit = $tester->execute(
            ['--admin-email' => 'a@test.local', '--admin-password' => 'short'],
            ['interactive' => false]
        );

        $this->assertSame(Command::FAILURE, $exit);
    }

    public function testRejectsAnInvalidEmail(): void
    {
        $tester = new CommandTester($this->makeCommand());
        $exit = $tester->execute(
            ['--admin-email' => 'not-an-email', '--admin-password' => 'Password123'],
            ['interactive' => false]
        );

        $this->assertSame(Command::FAILURE, $exit);
    }

    public function testDecliningConfirmationAbortsWithoutWiping(): void
    {
        $tester = new CommandTester($this->makeCommand());
        $tester->setInputs(['no']);
        $exit = $tester->execute(['--admin-email' => 'a@test.local', '--admin-password' => 'Password123']);

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringContainsString('Aborted', $tester->getDisplay());

        $count = (int) $this->db->fetchOne('SELECT COUNT(*) FROM utilisateur');
        $this->assertSame(0, $count, 'Declining the confirmation prompt must not create or delete anything.');
    }

    public function testForceSkipsConfirmationAndCompletesSetup(): void
    {
        $tester = new CommandTester($this->makeCommand());
        $exit = $tester->execute([
            '--admin-email'    => 'newadmin@test.local',
            '--admin-password' => 'Password123',
            '--force'          => true,
        ], ['interactive' => false]);

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringNotContainsString('Password123', $tester->getDisplay(), 'The password must never be echoed back.');

        $row = $this->db->fetchAssociative(
            "SELECT email, roles FROM utilisateur WHERE email = 'newadmin@test.local'"
        );
        $this->assertNotFalse($row, 'The admin account should have been created.');
        $this->assertSame(['ROLE_ADMIN'], json_decode($row['roles'], true));

        $bureauCount = (int) $this->db->fetchOne('SELECT COUNT(*) FROM bureau');
        $this->assertSame(1, $bureauCount);
        $this->assertSame(1, (int) $this->db->fetchOne('SELECT id FROM conditions_contrat'));
        $this->assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM conditions_contrat'));
    }

    public function testScopedSupplierAlonePreventsLegacyReset(): void
    {
        $tester=new CommandTester($this->makeCommand());$exit=$tester->execute(['--admin-email'=>'supplier-admin@test.local','--admin-password'=>'Password123','--force'=>true],['interactive'=>false]);$this->assertSame(Command::SUCCESS,$exit);$bureau=(int)$this->db->fetchOne('SELECT id FROM bureau LIMIT 1');$this->db->insert('fournisseur',['raison_sociale'=>'Scoped supplier','bureau_id'=>$bureau,'cree_au'=>gmdate('Y-m-d H:i:s')]);
        $next=new CommandTester($this->makeCommand());$exit=$next->execute(['--admin-email'=>'replacement@test.local','--admin-password'=>'Password123','--force'=>true],['interactive'=>false]);$this->assertSame(Command::FAILURE,$exit);$this->assertSame(1,(int)$this->db->fetchOne('SELECT COUNT(*) FROM fournisseur WHERE bureau_id=?',[$bureau]));$this->assertSame(1,(int)$this->db->fetchOne("SELECT COUNT(*) FROM utilisateur WHERE email='supplier-admin@test.local'"));
    }

}
