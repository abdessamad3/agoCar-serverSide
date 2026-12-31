<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\Utilisateur;
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Read scopes remain separate authorities; their permissions are never unioned. */
final class WorkspaceReadScopes
{
    public function __construct(private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver){}
    /** @return array<int,WorkspaceAccess> Indexed by permitted agency ID. */
    public function allowed(Utilisateur $user,Request $request,string $permission): array
    {
        if($request->headers->has('X-Agency-ID')){
            $access=$this->context->selectedAgency($user,$request);if(!$access->allows($permission))throw new AccessDeniedHttpException('Operation viewing permission is required.');return [$access->bureau->getId()=>$access];
        }
        $company=$this->context->companyId($request);$result=[];
        foreach($this->context->agencies($user,$request) as $agency){$access=$this->resolver->resolve($user,$company,$agency->getId());if($access->allows($permission))$result[$agency->getId()]=$access;}
        if(!$result)throw new AccessDeniedHttpException('Operation viewing permission is required.');return $result;
    }
}
