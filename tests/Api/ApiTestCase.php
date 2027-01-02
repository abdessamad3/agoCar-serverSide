<?php

namespace App\Tests\Api;

use App\Entity\Bureau;
use App\Entity\Client;
use App\Entity\Reservation;
use App\Entity\Utilisateur;
use App\Entity\Voiture;
use App\Tests\Support\TestDatabaseGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Shared fixture helpers for the bureau-scoping integration tests. Every test
 * runs against the dedicated local test database (never dev, never prod) and
 * each test method's changes are left in place within that run -- tables are
 * truncated in setUp() so tests stay independent of each other and of
 * whatever was run before.
 */
abstract class ApiTestCase extends WebTestCase
{
    protected EntityManagerInterface $em;
    protected KernelBrowser $httpClient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->httpClient = static::createClient();
        $this->em = static::getContainer()->get('doctrine')->getManager();

        // Keep tests independent: wipe every table any fixture or controller action under
        // test can write to. Missing one here is a real trap -- TRUNCATE resets
        // auto_increment, so a later test's freshly-created row can reuse an id that an
        // untruncated table still has an orphaned row for (e.g. a Contrat left over from a
        // previous test's reservation #1 silently attaching itself to the next test's own
        // reservation #1), producing a failure that looks unrelated to what that test does.
        $conn = $this->em->getConnection();
        TestDatabaseGuard::assertSafe($conn, self::$kernel->getEnvironment());
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ([
                'seasonal_price_command', 'vehicle_image_record', 'private_image_display', 'private_file_backfill', 'stored_private_file', 'backup_policy', 'platform_storage_notification', 'notification', 'platform_storage_alert', 'upload_limit_policy', 'vehicle_bank_document', 'vehicle_bank_closure', 'vehicle_bank_payment', 'vehicle_bank_schedule_version', 'vehicle_bank_financing', 'excess_payment_correction', 'credit_fee_allocation_execution', 'credit_fee_allocation_review', 'expense_vat_assessment', 'company_vat_policy', 'fournisseur', 'expense_payment_receipt', 'workspace_expense_record', 'financial_company_lock', 'cash_settlement_correction', 'cash_settlement_decision', 'cash_settlement_request', 'cash_review', 'expense_attachment', 'supplier_state_change', 'supplier_profile_change', 'shared_bank_opening_correction', 'shared_bank_state_change', 'shared_bank_access', 'shared_bank_account', 'financial_opening_correction', 'financial_account_state_change', 'financial_account_transfer', 'rental_payment_correction', 'rental_payment_void', 'credit_refund_receipt_access', 'customer_credit_refund', 'customer_credit_restoration', 'customer_credit_use', 'customer_credit', 'cancellation_fee_payment', 'refund_receipt_access', 'rental_refund', 'rental_payment_receipt', 'financial_account_entry', 'financial_account', 'rental_cancellation_fee_decision', 'rental_cancellation', 'rental_agreement_revision', 'rental_confirmation', 'rental_follow_up', 'rental_price_acceptance', 'rental_policy_change', 'agency_rental_policy', 'rental_policy', 'tarif_saisonnier', 'client_document', 'activity_log', 'workspace_access_change', 'agency_membership', 'company_membership',
                'reservation', 'voiture_image', 'voiture', 'client', 'utilisateur', 'bureau', 'company',
                'contrat', 'vehicle_delivery', 'vehicle_return_inspection', 'damage', 'paiement',
                // Added Phase 12.5: these weren't wiped, so a UNIQUE constraint
                // (e.g. credit.voiture_id) could collide with a row a PREVIOUS
                // test left behind in an untruncated table, even though the
                // table it references (voiture) resets its auto-increment every test.
                'credit', 'achat_voiture', 'achat_installment', 'vente',
                'financial_institution', 'vehicle_credit', 'vehicle_credit_payment',
                'vehicle_credit_document', 'vehicle_credit_reminder', 'payment_attachment',
                'depense', 'paiement_depense',
                // Added Phase 12.6: reparation/assurance needed by the vehicle-sale
                // regression tests (open-repair blocking, insurance archiving).
                'reparation', 'assurance',
                // Maintenance rows must not survive an interrupted/previous run and
                // attach their actor/vehicle FKs to freshly reused fixture IDs.
                'vignette', 'vidange', 'adblue', 'suivi_technique', 'infraction',
            ] as $table) {
                $conn->executeStatement("TRUNCATE TABLE `$table`");
            }
            $conn->insert('backup_policy',['scope_key'=>'platform','settings'=>'[]','version'=>0,'actor_user_id'=>0,'reason'=>'Approved backup defaults','recorded_at'=>gmdate('Y-m-d H:i:s')]);
            $conn->insert('platform_storage_alert',['scope_key'=>'probe','kind'=>'storage_probe_failure','active'=>0,'episode'=>0,'payload'=>'[]','observed_at'=>null]);
            $conn->insert('upload_limit_policy',['scope_key'=>'platform','company_id'=>null,'max_image_bytes'=>null,'max_pdf_bytes'=>null,'version'=>0,'actor_user_id'=>0,'reason'=>'Approved default upload limits','recorded_at'=>gmdate('Y-m-d H:i:s')]);
            $conn->executeStatement('INSERT INTO workspace_mode_state (id, enabled, activated_at) VALUES (1, 0, NULL) ON DUPLICATE KEY UPDATE enabled = 0, activated_at = NULL');
        } finally {
            $conn->executeStatement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    protected function makeBureau(string $nom): Bureau
    {
        $bureau = new Bureau();
        $bureau->setNom($nom);
        $bureau->setStatut('actif');
        $bureau->setCreeAu(new \DateTimeImmutable());
        $this->em->persist($bureau);
        $this->em->flush();

        return $bureau;
    }

    protected function makeUser(string $email, array $roles, ?Bureau $bureau): Utilisateur
    {
        $user = new Utilisateur();
        $user->setEmail($email);
        $user->setNom('Test');
        $user->setPrenom('User');
        $user->setRoles($roles);
        $user->setActif(true);
        $user->setBureau($bureau);
        $user->setCreeAu(new \DateTimeImmutable());

        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, 'test-password'));

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function makeVoiture(Bureau $bureau, string $immatriculation): Voiture
    {
        $voiture = new Voiture();
        $voiture->setMarque('Dacia');
        $voiture->setModele('Sandero');
        $voiture->setImmatriculation($immatriculation);
        $voiture->setBureau($bureau);
        $voiture->setAnnee(2024);
        // Non-zero: FleetLifecycleManager::VehicleSnapshot::isSetupIncomplete()
        // treats kilometrageActuel == 0 as "setup gate not cleared" (a real
        // operational vehicle always has a real odometer reading), which would
        // otherwise force a resync (TemporalSyncTriggered etc.) to resolve to
        // SETUP -- not a valid transition from the 'disponible' status below.
        $voiture->setKilometrageActuel(15000);
        $voiture->setTypeCarburant('essence');
        $voiture->setClimatisation(true);
        $voiture->setPrixJour('250.00');
        $voiture->setVoitureStatus('disponible');
        $voiture->setReservationStatus('disponible');
        $voiture->setCreeAu(new \DateTimeImmutable());
        $this->em->persist($voiture);
        $this->em->flush();

        return $voiture;
    }

    protected function makeClientEntity(string $nom): Client
    {
        $client = new Client();
        $client->setNom($nom);
        $client->setTelephone('0600000000');
        $client->setBureau(null);
        $client->setCreeAu(new \DateTimeImmutable());
        $this->em->persist($client);
        $this->em->flush();

        return $client;
    }

    protected function makeReservation(Voiture $voiture, Client $client, string $status = 'confirmed'): Reservation
    {
        $reservation = new Reservation();
        $reservation->setVoiture($voiture);
        $reservation->setClient($client);
        $reservation->setDateDebut(new \DateTimeImmutable('today'));
        $reservation->setDateFin(new \DateTimeImmutable('+2 days'));
        $reservation->setTotal('500.00');
        // Set before the first persist, same as any other initial field --
        // ReservationStatusWriteGuard only fires on updates to an already-
        // persisted row, so this does not need to go through
        // ReservationLifecycleManager::transition().
        $reservation->setReservationStatus($status);
        $reservation->setCreeAu(new \DateTimeImmutable());
        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }

    protected function assertForbiddenOrNotFound(Response $response, string $message = ''): void
    {
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_NOT_FOUND, Response::HTTP_FORBIDDEN],
            $message ?: 'Expected cross-bureau access to be blocked (404/403), got ' . $response->getStatusCode() . "\n" . $response->getContent()
        );
    }
}
