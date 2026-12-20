<?php

declare(strict_types=1);

namespace App\Security\Workspace;

use App\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class WorkspaceRequestContext
{
    public function __construct(private WorkspaceAccessResolver $access) {}

    public function selectedAgency(Utilisateur $user, Request $request): WorkspaceAccess
    {
        return $this->agency($user, $request, $this->positiveHeader($request, 'X-Agency-ID'));
    }

    public function companyId(Request $request): int
    {
        return $this->positiveHeader($request, 'X-Company-ID');
    }

    public function agency(Utilisateur $user, Request $request, int $agencyId): WorkspaceAccess
    {
        if ($request->headers->has('X-Agency-ID') && $this->positiveHeader($request, 'X-Agency-ID') !== $agencyId) {
            throw new NotFoundHttpException('Agency not found.');
        }
        $context = $this->access->resolve($user, $this->companyId($request), $agencyId);
        $request->attributes->set('_workspace_access', $context);
        return $context;
    }

    public function agencies(Utilisateur $user, Request $request): array
    {
        $companyId = $this->companyId($request);
        if ($request->headers->has('X-Agency-ID')) {
            return [$this->agency($user, $request, $this->positiveHeader($request, 'X-Agency-ID'))->bureau];
        }
        return $this->access->agencies($user, $companyId);
    }

    private function positiveHeader(Request $request, string $name): int
    {
        $value = $request->headers->get($name, '');
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/', $value)) {
            throw new BadRequestHttpException('A valid '.$name.' header is required.');
        }
        return (int) $value;
    }
}
