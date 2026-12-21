<?php

declare(strict_types=1);
namespace App\Tests\Api;

use App\Entity\RentalPolicy;
use App\Entity\RentalPriceAcceptance;
use App\Entity\TarifSaisonnier;
use App\Tests\Support\WorkspaceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class WorkspaceRentalAlternativesTest extends ApiTestCase
{
    use WorkspaceFixtures;

    private function scope(bool $accepted = false, bool $sourceBlocked = true, array $roles = ['employee']): array
    {
        $company = $this->company('A'); $agency = $this->agency($company, 'A1'); $sibling = $this->agency($company, 'A2');
        $other = $this->company('B'); $foreign = $this->agency($other, 'B1');
        $user = $this->makeUser('alternatives@test.local', ['ROLE_USER'], $foreign); $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, $roles);
        $client = $this->makeClientEntity('Local'); $client->setBureau($agency); $foreignClient = $this->makeClientEntity('Foreign'); $foreignClient->setBureau($foreign);
        $car = $this->makeVoiture($agency, 'ALT-SOURCE'); $car->setPrixJour('300.00')->setCategorie('sedan');
        $free = $this->makeVoiture($agency, 'ALT-FREE'); $free->setPrixJour('250.00')->setCategorie('sedan');
        $higher = $this->makeVoiture($agency, 'ALT-HIGH'); $higher->setPrixJour('400.00')->setCategorie('suv');
        $blocked = $this->makeVoiture($agency, 'ALT-BLOCKED'); $prep = $this->makeVoiture($agency, 'ALT-PREPARATION');
        $pending = $this->makeVoiture($agency, 'ALT-PENDING'); $pending->setPrixJour('260.00');
        $retired = $this->makeVoiture($agency, 'ALT-RETIRED');
        $deleted = $this->makeVoiture($agency, 'ALT-DELETED'); $deleted->setDeletedAt(new \DateTimeImmutable());
        $foreignCar = $this->makeVoiture($foreign, 'ALT-FOREIGN'); $siblingCar = $this->makeVoiture($sibling, 'ALT-SIBLING');
        $r = $this->makeReservation($car, $client, 'pending'); $fr = $this->makeReservation($foreignCar, $foreignClient);
        $r->setBureau($agency)->setWorkspaceDraftVersion(1)->setTotal('0.00')->setMontantPaye('0.00')->setPrixParJour('300.00')
            ->setDateDebut(new \DateTimeImmutable('2030-01-10 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-12 11:30'));
        $busy = $this->makeReservation($blocked, $client, 'confirmed'); $busy->setDateDebut(new \DateTimeImmutable('2030-01-11 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-13 10:00'));
        $preparing = $this->makeReservation($prep, $client, 'confirmed'); $preparing->setDateDebut(new \DateTimeImmutable('2030-01-09 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-10 09:30'));
        $competing = $this->makeReservation($pending, $client, 'pending'); $competing->setDateDebut($r->getDateDebut())->setDateFin($r->getDateFin());
        if ($sourceBlocked) { $occupied = $this->makeReservation($car, $client, 'confirmed'); $occupied->setDateDebut(new \DateTimeImmutable('2030-01-11 10:00'))->setDateFin(new \DateTimeImmutable('2030-01-13 10:00')); }
        $this->em->flush(); $this->db()->update('voiture', ['voiture_status' => 'vendu'], ['id' => $retired->getId()]); $this->em->refresh($retired); $price = null;
        if ($accepted) {
            $request = Request::create('/review', 'POST', server: ['HTTP_X_COMPANY_ID' => $company->getId(), 'HTTP_X_AGENCY_ID' => $agency->getId()], content: '{"expectedVersion":1}');
            $snapshot = self::getContainer()->get(\App\Service\WorkspaceRentalQuotePreview::class)->preview($user, $request, $r->getId());
            $price = new RentalPriceAcceptance($r, $user->getId(), $company->getId(), $agency->getId(), 'Saved agreement', $snapshot); $this->em->persist($price); $r->recordPriceAcceptance($price); $r->setWorkspaceDraftVersion(2); $this->em->flush();
        }
        $this->authenticate($this->token($user)); $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId()); $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('company', 'agency', 'sibling', 'other', 'foreign', 'user', 'member', 'assignment', 'client', 'car', 'free', 'higher', 'blocked', 'prep', 'pending', 'retired', 'deleted', 'foreignCar', 'siblingCar', 'r', 'fr', 'price');
    }
    private function get(array $s, string $query = ''): void { $this->httpClient->request('GET', '/api/reservation/'.$s['r']->getId().'/alternatives'.$query); }
    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function ids(): array { return array_column(array_column($this->body()['data'], 'vehicle'), 'id'); }
    private function season($agency, string $start, string $end, string $value, $vehicle = null): void
    {
        $t = (new TarifSaisonnier())->setBureau($agency)->setLibelle('Season')->setDateDebut(new \DateTimeImmutable($start))->setDateFin(new \DateTimeImmutable($end))
            ->setTypeAjustement('fixed')->setValeur($value)->setVoiture($vehicle)->setCreeAu(new \DateTimeImmutable()); $this->em->persist($t); $this->em->flush();
    }
    private function policy(array $s, array $values): void { $p = new RentalPolicy($s['company']); $p->setPlatformValues($values); $this->em->persist($p); $this->em->flush(); }
    public function testEntirePeriodAvailabilityPreparationAndSignedPriceComparisonDoNotMutateRecords(): void
    {
        $s = $this->scope(); $before = $this->db()->fetchAssociative('SELECT * FROM reservation WHERE id = ?', [$s['r']->getId()]);
        $this->get($s); $this->assertResponseIsSuccessful(); $b = $this->body();
        $this->assertTrue($b['needsAlternative']); $this->assertSame('confirmed_booking_or_preparation', $b['unavailabilityReason']);
        $this->assertSame([$s['free']->getId(), $s['higher']->getId(), $s['pending']->getId()], $this->ids());
        $this->assertSame(['-100.00', '200.00', '-80.00'], array_column($b['data'], 'priceDifference'));
        $this->assertSame('600.00', $b['referencePricing']['quote']['estimatedTotal']); $this->assertSame('vehicle_id', $b['ranking']);
        $this->assertContains('same_category', $b['data'][0]['reasons']); $this->assertTrue($b['requiresNewCustomerApproval']); $this->assertTrue($b['requiresNewPriceAcceptance']);
        $this->assertSame('advisory_only', $b['status']); $this->assertStringContainsString('no-store', $this->httpClient->getResponse()->headers->get('Cache-Control'));
        $this->assertArrayNotHasKey('dailyUnits', $b['data'][0]['pricing']['quote']);
        $this->assertSame($before, $this->db()->fetchAssociative('SELECT * FROM reservation WHERE id = ?', [$s['r']->getId()]));
        foreach (['paiement', 'rental_policy', 'rental_follow_up', 'rental_confirmation', 'activity_log'] as $table) $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
    }
    public function testAvailabilityFiltersBeforePaginationAndSearchCannotExpandScope(): void
    {
        $s = $this->scope(); $this->get($s, '?limit=1&page=1&bureauId='.$s['foreign']->getId()); $this->assertResponseIsSuccessful(); $this->assertSame(3, $this->body()['meta']['total']); $this->assertSame([$s['free']->getId()], $this->ids());
        $this->get($s, '?limit=1&page=2'); $this->assertSame([$s['higher']->getId()], $this->ids());
        $this->get($s, '?limit=1&page=4'); $this->assertSame([], $this->ids()); $this->assertSame(3, $this->body()['meta']['total']);
        $this->get($s, '?search=FOREIGN'); $this->assertSame([], $this->ids()); $this->get($s, '?search=HIGH'); $this->assertSame([$s['higher']->getId()], $this->ids());
    }
    public function testSeasonalUnitsHourlyRoundingAndVehicleSpecificRuleAreSharedWithPricing(): void
    {
        $s = $this->scope(); $this->policy($s, ['bookingExtraHoursEnabled' => true, 'bookingHourlyPrice' => '50.00', 'roundHours' => true]);
        $this->season($s['agency'], '2030-01-10', '2030-01-10', '100.00'); $this->season($s['agency'], '2030-01-11', '2030-01-12', '200.00'); $this->season($s['agency'], '2030-01-11', '2030-01-12', '0.00', $s['free']);
        $this->get($s); $this->assertResponseIsSuccessful(); $b = $this->body(); $this->assertSame('1000.00', $b['referencePricing']['quote']['estimatedTotal']);
        $this->assertSame('700.00', $b['data'][0]['pricing']['quote']['estimatedTotal']); $this->assertSame('-300.00', $b['data'][0]['priceDifference']);
        $this->assertSame(2, $b['data'][0]['pricing']['quote']['extraHours']['chargedHours']); $this->assertCount(2, $b['data'][0]['pricing']['quote']['appliedRules']);
    }
    public function testAcceptedReferenceDoesNotFollowChangedVehicleOrHourlyPrices(): void
    {
        $s = $this->scope(true); $this->policy($s, ['bookingExtraHoursEnabled' => true, 'bookingHourlyPrice' => '50.00', 'roundHours' => true]);
        $this->db()->update('voiture', ['prix_jour' => '900.00'], ['id' => $s['car']->getId()]); $before = $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance');
        $this->get($s); $this->assertResponseIsSuccessful(); $b = $this->body();
        $this->assertSame('accepted_agreement', $b['referencePricing']['status']); $this->assertSame('600.00', $b['referencePricing']['quote']['estimatedTotal']);
        $this->assertSame('600.00', $b['data'][0]['pricing']['quote']['estimatedTotal']); $this->assertSame('0.00', $b['data'][0]['priceDifference']); $this->assertSame($before, $this->db()->fetchOne('SELECT snapshot FROM rental_price_acceptance'));
    }
    public function testAmbiguousCandidatePriceIsReportedWithoutHidingOtherAvailableVehicles(): void
    {
        $s = $this->scope(); $this->season($s['agency'], '2030-01-01', '2030-01-31', '10.00', $s['free']); $this->season($s['agency'], '2030-01-01', '2030-01-31', '20.00', $s['free']);
        $this->get($s); $this->assertResponseIsSuccessful(); $b = $this->body(); $this->assertSame(3, $b['meta']['total']);
        $this->assertSame(['ambiguous_seasonal_rules'], $b['data'][0]['pricing']['issues']); $this->assertNull($b['data'][0]['priceDifference']); $this->assertSame('800.00', $b['data'][1]['pricing']['quote']['estimatedTotal']);
    }
    public function testUnpriceableReferenceLeavesValidAlternativeQuotesWithoutInventingDifference(): void
    {
        $s = $this->scope(); $this->season($s['agency'], '2030-01-01', '2030-01-31', '10.00'); $this->season($s['agency'], '2030-01-01', '2030-01-31', '20.00'); $this->season($s['agency'], '2030-01-01', '2030-01-31', '50.00', $s['free']);
        $this->get($s); $this->assertResponseIsSuccessful(); $b = $this->body(); $this->assertNull($b['referencePricing']['quote']); $this->assertSame('600.00', $b['data'][0]['pricing']['quote']['estimatedTotal']); $this->assertNull($b['data'][0]['priceDifference']);
    }
    public function testForeignSiblingAndUnassignedSeasonalRulesDoNotChangeQuotes(): void
    {
        $s = $this->scope(); foreach ([$s['foreign'], $s['sibling'], null] as $agency) $this->season($agency, '2030-01-01', '2030-01-31', '999.00');
        $this->get($s); $this->assertResponseIsSuccessful(); $this->assertSame('500.00', $this->body()['data'][0]['pricing']['quote']['estimatedTotal']);
    }
    public function testZeroPreparationAndDefaultNonblockingMaintenanceAreRespected(): void
    {
        $s = $this->scope(false, false); $this->db()->update('voiture', ['voiture_status' => 'maintenance'], ['id' => $s['free']->getId()]); $this->em->refresh($s['free']); $this->policy($s, ['preparationMinutes' => 0]);
        $this->get($s); $this->assertResponseIsSuccessful(); $this->assertFalse($this->body()['needsAlternative']); $this->assertContains($s['prep']->getId(), $this->ids()); $this->assertContains($s['free']->getId(), $this->ids());
    }
    public function testRetiredSourceNeedsAlternativeWithoutMutatingItsStatus(): void
    {
        $s = $this->scope(false, false); $this->db()->update('voiture', ['voiture_status' => 'vendu'], ['id' => $s['car']->getId()]); $this->em->refresh($s['car']); $this->get($s); $this->assertResponseIsSuccessful(); $this->assertTrue($this->body()['needsAlternative']); $this->assertSame('retired_vehicle', $this->body()['unavailabilityReason']);
    }
    public function testPolicyViolationsAreVisibleEvenForPhysicallyAvailableCars(): void
    {
        $s = $this->scope(); $this->policy($s, ['minimumRentalDays' => 3]); $this->get($s); $this->assertResponseIsSuccessful();
        $this->assertFalse($this->body()['data'][0]['pricing']['quote']['policyChecksPassed']); $this->assertSame(['minimum_rental_days'], $this->body()['data'][0]['pricing']['quote']['policyViolations']);
    }
    #[DataProvider('denials')]
    public function testPermissionDenialsPreventAlternativeAndPriceExposure(string $permission): void
    {
        $s = $this->scope(); $s['assignment']->setDeniedPermissions([$permission]); $this->em->flush(); $this->get($s); $this->assertResponseStatusCodeSame(403);
    }
    public static function denials(): iterable { foreach (['rental.alternatives_view', 'rental.view', 'customer.view', 'vehicle.view', 'pricing.view', 'policy.view', 'rental.update'] as $p) yield [$p]; }
    public function testFinancialViewerCanReceiveExplicitReadGrantWithoutRentalEditingRights(): void
    {
        $s = $this->scope(false, false, ['accountant']); $s['assignment']->setAllowedPermissions(['rental.alternatives_view']); $this->em->flush(); $this->get($s); $this->assertResponseIsSuccessful();
        $this->db()->update('agency_membership', ['denied_permissions' => json_encode(['report.financial_view'])], ['id' => $s['assignment']->getId()]); $this->get($s); $this->assertResponseStatusCodeSame(403);
    }
    public function testSameJwtCannotReuseRevokedMembership(): void
    {
        $s = $this->scope(); $this->get($s); $this->assertResponseIsSuccessful(); $this->db()->update('company_membership', ['active' => 0], ['id' => $s['member']->getId()]); $this->get($s); $this->assertResponseStatusCodeSame(404);
    }
    #[DataProvider('badSources')]
    public function testInaccessibleOrOperationalSourcesAreNotReplacementCandidates(string $kind, int $status): void
    {
        $s = $this->scope();
        if ($kind === 'foreign') $s['r'] = $s['fr'];
        elseif ($kind === 'client') $s['client']->setBureau($s['sibling']);
        elseif ($kind === 'bureau') $s['r']->setBureau($s['foreign']);
        elseif ($kind === 'deleted') $s['car']->setDeletedAt(new \DateTimeImmutable());
        elseif ($kind === 'legacy') $s['r']->setWorkspaceDraftVersion(null);
        else $s['r']->setTotal('100.00');
        $this->em->flush(); $this->get($s); $this->assertResponseStatusCodeSame($status);
    }
    public static function badSources(): iterable { yield ['foreign', 404]; yield ['client', 404]; yield ['bureau', 404]; yield ['deleted', 404]; yield ['legacy', 409]; yield ['charged', 409]; }
    #[DataProvider('acceptedChanges')]
    public function testAcceptedGeometryOrTimezoneChangesRequireExplicitReview(string $kind): void
    {
        $s = $this->scope(true);
        if ($kind === 'geometry') { $this->db()->update('reservation', ['date_fin' => '2030-01-13 11:30:00'], ['id' => $s['r']->getId()]); $this->em->refresh($s['r']); }
        else $this->policy($s, ['timezone' => 'Europe/Paris']);
        $this->get($s); $this->assertResponseStatusCodeSame(409);
    }
    public static function acceptedChanges(): iterable { yield ['geometry']; yield ['timezone']; }
}
