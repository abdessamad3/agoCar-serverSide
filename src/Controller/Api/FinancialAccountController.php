<?php

declare(strict_types=1);
namespace App\Controller\Api;

use App\Service\WorkspaceFinancialAccounts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/financial-accounts')]
final class FinancialAccountController extends AbstractController
{
    private function response(array $data): JsonResponse
    {
        $r = $this->json($data); $r->headers->set('Cache-Control', 'private, no-store'); return $r;
    }
    #[Route('', methods: ['POST'])]
    public function open(Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->open($this->getUser(), $request)); }
    #[Route('', methods: ['GET'])]
    public function listing(Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->listing($this->getUser(), $request)); }
    #[Route('/export/{format}',requirements:['format'=>'pdf|excel'],methods:['GET'])]
    public function exportDirectory(string $format,Request $request,WorkspaceFinancialAccounts $service,\App\Service\ScopedTableDocument $document): \Symfony\Component\HttpFoundation\Response
    {
        $r=$service->listing($this->getUser(),$request,true);$rows=[];foreach($r['data'] as $a)$rows[]=[$a['id'],$a['name'],$a['kind'],$a['status'],$a['shared']?'Oui':'Non',$a['recordedBalance']??'Non affiché (banque partagée)'];$report=['title'=>'Comptes de l’agence','sheet'=>'Comptes','context'=>$r['context'],'filters'=>$r['filters']+['note'=>'Les soldes globaux des banques partagées ne figurent pas dans cet annuaire. Aucun total entre comptes.'],'headers'=>['ID','Nom','Type','État','Partagé','Solde propre visible (MAD)'],'rows'=>$rows,'moneyColumns'=>[5]];$ext=$format==='excel'?'xml':'pdf';return new \Symfony\Component\HttpFoundation\Response($document->render($report,$format),200,['Content-Type'=>$format==='excel'?'application/vnd.ms-excel; charset=UTF-8':'application/pdf','Content-Disposition'=>'attachment; filename="accounts.'.$ext.'"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }
    #[Route('/refund-options', methods: ['GET'])]
    public function refundOptions(Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->refundOptions($this->getUser(), $request)); }
    #[Route('/receiving-options', methods: ['GET'])]
    public function receivingOptions(Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->receivingOptions($this->getUser(), $request)); }
    #[Route('/{id}', requirements: ['id'=>'[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function show(int $id, Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->show($this->getUser(), $request, $id)); }
    #[Route('/{id}/entries', requirements: ['id'=>'[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function entries(int $id, Request $request, WorkspaceFinancialAccounts $service): JsonResponse { return $this->response($service->entries($this->getUser(), $request, $id)); }
    #[Route('/{id}/entries/export/{format}', requirements:['id'=>'[1-9][0-9]{0,9}','format'=>'pdf|excel'], methods:['GET'])]
    public function exportEntries(int $id,string $format,Request $request,WorkspaceFinancialAccounts $service,\App\Service\ScopedTableDocument $document): \Symfony\Component\HttpFoundation\Response
    {
        $r=$service->entries($this->getUser(),$request,$id,true);$rows=[];$details=[];foreach($r['data'] as $e){$rows[]=[$e['id'],$e['kind'],$e['occurredAt'],$e['amount'],$e['actorUserId']];$details[]=['#'.$e['id'],$e['reason']];}
        $report=['title'=>'Mouvements du compte '.$r['accountName'],'sheet'=>'Mouvements','context'=>$r['context'],'filters'=>['accountId'=>$id,'calendar'=>$r['calendar']??null,'scope'=>'selected_agency','note'=>'Mouvements, pas revenus locatifs. Aucun solde global de banque partagée.'],'headers'=>['ID','Nature','Date (UTC)','Montant signé (MAD)','Utilisateur'],'rows'=>$rows,'moneyColumns'=>[3],'details'=>$details];
        $ext=$format==='excel'?'xml':'pdf';return new \Symfony\Component\HttpFoundation\Response($document->render($report,$format),200,['Content-Type'=>$format==='excel'?'application/vnd.ms-excel; charset=UTF-8':'application/pdf','Content-Disposition'=>'attachment; filename="account-'.$id.'-entries.'.$ext.'"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }

}
