<?php

declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceAccountTransfers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request,Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/financial-accounts/transfers')]
final class AccountTransferController extends AbstractController
{
    private function response(array $data): JsonResponse {$r=$this->json($data);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('',methods:['POST'])]
    public function record(Request $request,WorkspaceAccountTransfers $service): JsonResponse {return $this->response($service->record($this->getUser(),$request));}
    #[Route('',methods:['GET'])]
    public function listing(Request $request,WorkspaceAccountTransfers $service): JsonResponse {return $this->response($service->listing($this->getUser(),$request));}
    #[Route('/options',methods:['GET'])]
    public function options(Request $request,WorkspaceAccountTransfers $service): JsonResponse {return $this->response($service->options($this->getUser(),$request));}
    #[Route('/export/{format}',requirements:['format'=>'pdf|excel'],methods:['GET'])]
    public function export(string $format,Request $request,WorkspaceAccountTransfers $service,\App\Service\ScopedTableDocument $document): Response
    {
        $r=$service->listing($this->getUser(),$request,true);$rows=[];$details=[];foreach($r['data'] as $t){$rows[]=[$t['id'],$t['transferredAt'],$t['sourceAgencyId'],$t['sourceAccountId'],$t['targetAgencyId'],$t['targetAccountId'],$t['amount'],$t['bankFeeAmount']??'—'];$details[]=['#'.$t['id'],$t['reason']];}
        $report=['title'=>'Historique des transferts','sheet'=>'Transferts','context'=>$r['context'],'filters'=>['calendar'=>$r['calendar']??null,'note'=>'Transferts internes, pas revenus locatifs. Frais source masqués à destination.'],'headers'=>['ID','Date (UTC)','Agence source','Compte source','Agence cible','Compte cible','Montant (MAD)','Frais source visibles (MAD)'],'rows'=>$rows,'moneyColumns'=>[6,7],'details'=>$details];$ext=$format==='excel'?'xml':'pdf';return new Response($document->render($report,$format),200,['Content-Type'=>$format==='excel'?'application/vnd.ms-excel; charset=UTF-8':'application/pdf','Content-Disposition'=>'attachment; filename="transfers.'.$ext.'"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }

}
