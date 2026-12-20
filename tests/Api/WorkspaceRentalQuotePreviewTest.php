<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\AgencyRentalPolicy;
use App\Entity\RentalPolicy;
use App\Entity\TarifSaisonnier;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

final class WorkspaceRentalQuotePreviewTest extends ApiTestCase
{
    use WorkspaceFixtures;

    private function scope(): array
    {
        $company = $this->company('A'); $other = $this->company('B');
        $agency = $this->agency($company, 'A1'); $foreign = $this->agency($other, 'B1'); $sibling = $this->agency($company, 'A2');
        $user = $this->makeUser('quote@test.local', ['ROLE_USER'], $foreign);
        $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, ['employee']);
        $client = $this->makeClientEntity('Local'); $client->setBureau($agency);
        $car = $this->makeVoiture($agency, 'LOCAL-QUOTE');
        $r = $this->makeReservation($car, $client, 'pending');
        $r->setBureau($agency)->setWorkspaceDraftVersion(1)->setTotal('0.00')->setMontantPaye('0.00')->setPrixParJour('300.00')
            ->setDateDebut(new \DateTimeImmutable('2030-01-01 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-03 11:30'));
        $this->em->flush();
        $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('company', 'other', 'agency', 'foreign', 'sibling', 'user', 'member', 'assignment', 'car', 'client', 'r');
    }
    private function preview(int $id, array $data = ['expectedVersion' => 1]): void
    {
        $this->httpClient->request('POST', '/api/reservation/'.$id.'/pricing-preview', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode((object) $data));
    }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function season($agency, string $start, string $end, string $value, $car = null): void
    {
        $rule = (new TarifSaisonnier())->setBureau($agency)->setLibelle('Season')->setDateDebut(new \DateTimeImmutable($start))
            ->setDateFin(new \DateTimeImmutable($end))->setTypeAjustement('fixed')->setValeur($value)->setVoiture($car)->setCreeAu(new \DateTimeImmutable());
        $this->em->persist($rule); $this->em->flush();
    }
    public function testPolicyAndSeasonalReviewDoesNotPostChargesOrMutateAnyRecord(): void
    {
        $s = $this->scope(); $policy = new RentalPolicy($s['company']); $policy->setPlatformValues(['bookingExtraHoursEnabled' => true, 'bookingHourlyPrice' => '50.00', 'roundHours' => true]);
        $this->em->persist($policy); $this->em->flush();
        $this->season($s['agency'], '2030-01-02', '2030-01-03', '100.00');
        $before = $this->db()->fetchAssociative('SELECT * FROM reservation WHERE id = ?', [$s['r']->getId()]);
        $this->preview($s['r']->getId()); $this->assertResponseIsSuccessful(); $body = $this->body();
        $this->assertSame('800.00', $body['quote']['estimatedTotal']); $this->assertSame(2, $body['quote']['extraHours']['chargedHours']);
        $this->assertSame(1, $body['policySnapshot']['companyVersion']); $this->assertSame('platform', $body['policySnapshot']['sources']['bookingHourlyPrice']);
        $this->assertSame('review_required', $body['quote']['status']); $this->assertStringContainsString('no-store', $this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->assertSame($before, $this->db()->fetchAssociative('SELECT * FROM reservation WHERE id = ?', [$s['r']->getId()]));
        foreach (['paiement', 'activity_log', 'rental_policy_change'] as $table) $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
    }
    public function testForeignSiblingAndUnassignedRulesAreIgnoredAndSavedBaseRateWins(): void
    {
        $s = $this->scope();
        foreach ([$s['foreign'], $s['sibling'], null] as $agency) $this->season($agency, '2030-01-01', '2030-01-03', '999.00');
        $s['car']->setPrixJour('900.00'); $this->em->flush();
        $this->preview($s['r']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame('600.00', $this->body()['quote']['estimatedTotal']);
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM rental_policy'));
    }
    public function testRevokedDelegationIsNotUsedAndCurrentPolicyChangesAffectOnlyNewPreviews(): void
    {
        $s = $this->scope(); $p = new RentalPolicy($s['company']); $p->setDelegation([]);
        $a = new AgencyRentalPolicy($s['agency']); $a->setValues(['minimumRentalDays' => 10]);
        $this->em->persist($p); $this->em->persist($a); $this->em->flush();
        $this->preview($s['r']->getId()); $this->assertResponseIsSuccessful(); $first = $this->body();
        $this->assertTrue($first['quote']['policyChecksPassed']); $this->assertSame(1, $first['policySnapshot']['effective']['minimumRentalDays']);
        $this->db()->update('rental_policy', ['platform_values' => json_encode(['minimumRentalDays' => 3]), 'version' => 2], ['company_id' => $s['company']->getId()]);
        $this->preview($s['r']->getId()); $this->assertResponseIsSuccessful();
        $this->assertSame(['minimum_rental_days'], $this->body()['quote']['policyViolations']);
        $this->assertSame(2, $this->body()['policySnapshot']['companyVersion']);
        $this->assertSame('0.00', $this->db()->fetchOne('SELECT total FROM reservation WHERE id = ?', [$s['r']->getId()]));
    }
    #[DataProvider('deniedPermissions')]
    public function testPermissionDenialAndRevocationAreRespected(string $permission): void
    {
        $s = $this->scope(); $s['assignment']->setDeniedPermissions([$permission]); $this->em->flush();
        $this->preview($s['r']->getId()); $this->assertResponseStatusCodeSame(403);
    }
    public static function deniedPermissions(): iterable
    {
        foreach (['rental.view', 'rental.update', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view'] as $p) yield [$p];
    }
    public function testSameJwtCannotReuseRevokedMembership(): void
    {
        $s = $this->scope(); $this->preview($s['r']->getId()); $this->assertResponseIsSuccessful();
        $this->db()->update('company_membership', ['active' => 0], ['id' => $s['member']->getId()]);
        $this->preview($s['r']->getId()); $this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('foreignSources')]
    public function testForeignSourcesAndMissingRecordGiveNotFound(string $field): void
    {
        $s = $this->scope();
        if ($field === 'vehicle') $s['car']->setBureau($s['foreign']);
        elseif ($field === 'client') $s['client']->setBureau($s['sibling']);
        elseif ($field === 'bureau') $s['r']->setBureau($s['foreign']);
        $this->em->flush(); $this->preview($field === 'missing' ? 2147483647 : $s['r']->getId()); $this->assertResponseStatusCodeSame(404);
    }
    public static function foreignSources(): iterable { foreach (['vehicle', 'client', 'bureau', 'missing'] as $f) yield [$f]; }
    #[DataProvider('invalidBody')]
    public function testVersionAndPayloadValidation(array $body, int $status): void
    {
        $s = $this->scope(); $this->preview($s['r']->getId(), $body); $this->assertResponseStatusCodeSame($status);
    }
    public static function invalidBody(): iterable
    {
        yield [[], 428]; yield [['expectedVersion' => 2], 409]; yield [['expectedVersion' => '1'], 422];
        yield [['expectedVersion' => 1, 'total' => '1.00'], 422]; yield [['expectedVersion' => 1, 'companyId' => 7], 422];
    }
    public function testLegacyAndChargedRecordsCannotUseDraftPreview(): void
    {
        $s = $this->scope(); $s['r']->setWorkspaceDraftVersion(null); $this->em->flush();
        $this->preview($s['r']->getId()); $this->assertResponseStatusCodeSame(409);
        $this->db()->update('reservation', ['workspace_draft_version' => 1, 'total' => '100.00'], ['id' => $s['r']->getId()]);
        $this->preview($s['r']->getId()); $this->assertResponseStatusCodeSame(409);
    }
    public function testAmbiguousRulesFailWithoutWriting(): void
    {
        $s = $this->scope(); $this->season($s['agency'], '2030-01-01', '2030-01-03', '1.00'); $this->season($s['agency'], '2030-01-01', '2030-01-03', '2.00');
        $this->preview($s['r']->getId()); $this->assertResponseStatusCodeSame(409);
        $this->assertSame('0.00', $this->db()->fetchOne('SELECT total FROM reservation WHERE id = ?', [$s['r']->getId()]));
    }
    #[DataProvider('committedChanges')]
    public function testCurrentReviewIgnoresAnOlderRepeatableReadSnapshot(string $change): void
    {
        $s = $this->scope(); $p = new RentalPolicy($s['company']); $this->em->persist($p); $this->em->flush();
        $first = $this->db(); $second = \Doctrine\DBAL\DriverManager::getConnection($first->getParams());
        \App\Tests\Support\TestDatabaseGuard::assertSafe($second, 'test'); $first->beginTransaction();
        try {
            $this->assertSame(1, (int) $first->fetchOne('SELECT version FROM rental_policy WHERE company_id = ?', [$s['company']->getId()]));
            if ($change === 'policy') $second->update('rental_policy', ['version' => 2, 'platform_values' => json_encode(['minimumRentalDays' => 3])], ['company_id' => $s['company']->getId()]);
            elseif ($change === 'payment') $second->insert('paiement', ['reservation_id' => $s['r']->getId(), 'montant' => '1.00', 'date_paiement' => '2026-01-01', 'cree_au' => '2026-01-01', 'statut' => 'pending']);
            elseif ($change === 'season') $second->insert('tarif_saisonnier', ['bureau_id' => $s['agency']->getId(), 'workspace_version' => 1,
                'libelle' => 'Concurrent season', 'date_debut' => '2030-01-01', 'date_fin' => '2030-01-03', 'type_ajustement' => 'fixed', 'valeur' => '100.00', 'actif' => 1, 'cree_au' => '2026-01-01']);
            else $second->update('reservation', ['workspace_draft_version' => 2], ['id' => $s['r']->getId()]);
            $this->assertSame(1, (int) $first->fetchOne('SELECT version FROM rental_policy WHERE company_id = ?', [$s['company']->getId()]));
            $request = \Symfony\Component\HttpFoundation\Request::create('/api/reservation/'.$s['r']->getId().'/pricing-preview', 'POST', server: [
                'HTTP_X_COMPANY_ID' => $s['company']->getId(), 'HTTP_X_AGENCY_ID' => $s['agency']->getId(),
            ], content: json_encode(['expectedVersion' => 1]));
            try {
                $result = self::getContainer()->get(\App\Service\WorkspaceRentalQuotePreview::class)->preview($s['user'], $request, $s['r']->getId());
                if (in_array($change, ['draft', 'payment'], true)) $this->fail('A stale or paid draft was reviewed.');
                elseif ($change === 'policy') {
                    $this->assertSame(2, $result['policySnapshot']['companyVersion']);
                    $this->assertSame(['minimum_rental_days'], $result['quote']['policyViolations']);
                } else $this->assertSame('800.00', $result['quote']['estimatedTotal']);
            } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
                if (!in_array($change, ['draft', 'payment'], true)) throw $e;
                $this->assertTrue(true);
            }
        } finally { while ($first->isTransactionActive()) $first->rollBack(); $second->close(); }
    }
    public static function committedChanges(): iterable { yield ['policy']; yield ['season']; yield ['draft']; yield ['payment']; }

    public function testNonexistentLocalTimeIsRejected(): void
    {
        $s = $this->scope(); $p = new RentalPolicy($s['company']); $p->setPlatformValues(['timezone' => 'Europe/Paris']);
        $this->em->persist($p); $s['r']->setDateDebut(new \DateTimeImmutable('2030-03-31 02:30'))->setDateFin(new \DateTimeImmutable('2030-04-02 10:00')); $this->em->flush();
        $this->preview($s['r']->getId()); $this->assertResponseStatusCodeSame(422);
    }
}
