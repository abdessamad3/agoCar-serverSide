<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Company;
use App\Entity\Utilisateur;
use App\Security\Workspace\MembershipProvisioner;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/platform/companies', name: 'api_platform_membership_')]
#[IsGranted('ROLE_PLATFORM_ADMIN')]
class PlatformMembershipController extends AbstractController
{
    #[Route('/{companyId}/members/{userId}', name: 'upsert', requirements: ['companyId' => '[1-9][0-9]{0,9}', 'userId' => '[1-9][0-9]{0,9}'], methods: ['PUT'])]
    public function upsert(int $companyId, int $userId, Request $request, EntityManagerInterface $em, MembershipProvisioner $provisioner): JsonResponse
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        $company = $em->find(Company::class, $companyId);
        $target = $em->find(Utilisateur::class, $userId);
        if (!$company || !$target) throw $this->createNotFoundException('Company or account not found.');
        try { return $this->json(['data' => $provisioner->provision($this->getUser(), $company, $target, $data)]); }
        catch (UniqueConstraintViolationException) { return $this->json(['message' => 'Concurrent membership update; reload and retry.'], 409); }
    }
}
