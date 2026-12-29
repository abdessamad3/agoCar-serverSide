<?php
declare(strict_types=1);
namespace App\Controller\Api;
use App\Service\WorkspaceExpenses;
use App\Service\WorkspaceSupplierProfiles;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request,Response};
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/expenses')]
final class WorkspaceExpenseController extends AbstractController
{
    private function response(array $data): JsonResponse{$r=$this->json($data);$r->headers->set('Cache-Control','private, no-store');return $r;}
    #[Route('/suppliers',methods:['GET'])]
    public function suppliers(Request $r,WorkspaceExpenses $s): JsonResponse{return $this->response($s->suppliers($this->getUser(),$r));}
    #[Route('/suppliers/export/{format}',requirements:['format'=>'pdf|excel'],methods:['GET'])]
    public function exportSuppliers(string $format,Request $r,WorkspaceExpenses $s,\App\Service\ScopedTableDocument $document): Response
    {
        $d=$s->suppliers($this->getUser(),$r,true);$rows=[];$details=[];foreach($d['data'] as $f){$rows[]=[$f['id'],$f['name'],$f['phone']??'—',$f['email']??'—',$f['city']??'—',$f['status']];$details[]=['#'.$f['id'],$f['address']??''];}$report=['title'=>'Annuaire des fournisseurs','sheet'=>'Fournisseurs','context'=>$d['context'],'filters'=>$d['filters'],'headers'=>['ID','Nom','Téléphone','Email','Ville','État'],'rows'=>$rows,'details'=>$details];$ext=$format==='excel'?'xml':'pdf';return new Response($document->render($report,$format),200,['Content-Type'=>$format==='excel'?'application/vnd.ms-excel; charset=UTF-8':'application/pdf','Content-Disposition'=>'attachment; filename="suppliers.'.$ext.'"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }
    #[Route('/suppliers',methods:['POST'])]
    public function createSupplier(Request $r,WorkspaceExpenses $s): JsonResponse{return $this->response($s->createSupplier($this->getUser(),$r));}
    #[Route('/suppliers/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function supplierBalance(int $id,Request $r,WorkspaceExpenses $s): JsonResponse{return $this->response($s->supplierBalance($this->getUser(),$r,$id));}
    #[Route('/suppliers/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['PUT'])]
    public function updateSupplier(int $id,Request $r,WorkspaceSupplierProfiles $s): JsonResponse{return $this->response($s->update($this->getUser(),$r,$id));}
    #[Route('/suppliers/{id}/profile-history',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function supplierProfileHistory(int $id,Request $r,WorkspaceSupplierProfiles $s): JsonResponse{return $this->response($s->history($this->getUser(),$r,$id));}
    #[Route('/suppliers/{id}/archive',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function archiveSupplier(int $id,Request $r,WorkspaceSupplierProfiles $s): JsonResponse{return $this->response($s->changeState($this->getUser(),$r,$id,'archive'));}
    #[Route('/suppliers/{id}/reactivate',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function reactivateSupplier(int $id,Request $r,WorkspaceSupplierProfiles $s): JsonResponse{return $this->response($s->changeState($this->getUser(),$r,$id,'reactivate'));}
    #[Route('/suppliers/{id}/state-history',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function supplierStateHistory(int $id,Request $r,WorkspaceSupplierProfiles $s): JsonResponse{return $this->response($s->stateHistory($this->getUser(),$r,$id));}
    #[Route('',methods:['GET'])]
    public function listing(Request $r,WorkspaceExpenses $s): JsonResponse{return $this->response($s->listing($this->getUser(),$r));}
    #[Route('/export',methods:['GET'])]
    public function exportPdf(Request $r,WorkspaceExpenses $s,\App\Service\ExpenseListDocument $document): Response
    {
        return new Response($document->render($s->listing($this->getUser(),$r,null,true)),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="expenses.pdf"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }
    #[Route('/export/excel',methods:['GET'])]
    public function exportExcel(Request $r,WorkspaceExpenses $s,\App\Service\ExpenseListSpreadsheet $document): Response
    {
        return new Response($document->render($s->listing($this->getUser(),$r,null,true)),200,['Content-Type'=>'application/vnd.ms-excel; charset=UTF-8','Content-Disposition'=>'attachment; filename="expenses.xml"','Cache-Control'=>'private, no-store','Vary'=>'Authorization, X-Company-ID, X-Agency-ID','X-Content-Type-Options'=>'nosniff']);
    }
    #[Route('',methods:['POST'])]
    public function create(Request $r,WorkspaceExpenses $s): JsonResponse{return $this->response($s->create($this->getUser(),$r));}
    #[Route('/{id}',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function read(int $id,Request $r,WorkspaceExpenses $s): JsonResponse{return $this->response($s->read($this->getUser(),$r,$id));}
    #[Route('/{id}/payments',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['POST'])]
    public function pay(int $id,Request $r,WorkspaceExpenses $s): JsonResponse{return $this->response($s->pay($this->getUser(),$r,$id));}
    #[Route('/{id}/payments',requirements:['id'=>'[1-9][0-9]{0,9}'],methods:['GET'])]
    public function payments(int $id,Request $r,WorkspaceExpenses $s): JsonResponse{return $this->response($s->payments($this->getUser(),$r,$id));}
}
