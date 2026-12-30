<?php

declare(strict_types=1);
namespace App\Controller\Api;

use App\Service\PlatformBackupSettings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_PLATFORM_ADMIN')]
final class PlatformBackupSettingsController extends AbstractController
{
    #[Route('/api/platform/backup-settings', methods: ['GET', 'PUT'])]
    public function settings(Request $request, PlatformBackupSettings $service): JsonResponse
    {
        if ($request->query->all() !== []) throw new UnprocessableEntityHttpException('Backup settings accept no path, target or company query.');
        $result = $request->isMethod('GET') ? $service->read($this->getUser()) : $service->update($this->getUser(), $request);
        $response = $this->json($result); $response->headers->set('Cache-Control', 'private, no-store'); return $response;
    }
}
