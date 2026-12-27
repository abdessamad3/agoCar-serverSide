<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\Fournisseur;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class SupplierStateHistory
{
    public function __construct(private EntityManagerInterface $em){}
    public function review(Fournisseur $supplier,WorkspaceAccess $a,bool $lock=false,bool $strict=false): void
    {
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT * FROM supplier_state_change WHERE supplier_id=? ORDER BY source_version'.($lock?' FOR UPDATE':''),[$supplier->getId()]);
        if(($strict||$rows)&&$supplier->getWorkspaceCreation()===null)throw new ConflictHttpException('Review legacy supplier provenance before managing its state.');
        // Preserve old archived-source financial reads/payments; do not adopt that archive as proof.
        if(!$strict&&!$rows&&$supplier->getStateVersion()===1)return;
        $version=1;$archivedAt=null;
        foreach($rows as $row){
            $expected=$archivedAt===null?'archive':'reactivate';
            if((int)$row['company_id']!==$a->membership->getCompany()->getId()||(int)$row['bureau_id']!==$a->bureau->getId()||(int)$row['source_version']!==$version||$row['action']!==$expected||(int)$row['actor_user_id']<1||trim($row['reason'])==='')throw new ConflictHttpException('Supplier state history requires reconciliation.');
            $archivedAt=$expected==='archive'?$row['recorded_at']:null;++$version;
        }
        if($supplier->getStateVersion()!==$version||$supplier->getDeletedAt()?->format('Y-m-d H:i:s')!==$archivedAt)throw new ConflictHttpException('Supplier state cache requires reconciliation.');
    }
}
