<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\AgencyMembership;
use App\Entity\Bureau;
use App\Entity\Company;
use App\Entity\CompanyMembership;
use App\Entity\Utilisateur;
use Doctrine\DBAL\Connection;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;

trait WorkspaceFixtures
{
    private function company(string $name): Company
    {
        $company = (new Company())->setNom($name)->setCreeAu(new \DateTimeImmutable());
        $this->em->persist($company); $this->em->flush(); return $company;
    }
    private function agency(Company $company, string $name): Bureau
    {
        $agency = $this->makeBureau($name); $agency->setCompany($company); $this->em->flush(); return $agency;
    }
    private function member(Company $company, Utilisateur $user, bool $owner = false): CompanyMembership
    {
        $member = new CompanyMembership($company, $user, $owner); $this->em->persist($member); $this->em->flush(); return $member;
    }
    private function assign(CompanyMembership $member, Bureau $agency, array $roles): AgencyMembership
    {
        $assignment = new AgencyMembership($member, $agency, $roles); $this->em->persist($assignment); $this->em->flush(); return $assignment;
    }
    private function token(Utilisateur $user): string
    {
        return self::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
    }
    private function authenticate(string $token): void
    {
        $this->httpClient->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.$token);
    }
    private function db(): Connection
    {
        return self::getContainer()->get('doctrine')->getConnection();
    }
    private function data(): array
    {
        return json_decode($this->httpClient->getResponse()->getContent(), true)['data'];
    }
    private function putMembership(Company $company, Utilisateur $user, array $data): void
    {
        $this->httpClient->request('PUT', '/api/platform/companies/'.$company->getId().'/members/'.$user->getId(),
            server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($data));
    }
}
