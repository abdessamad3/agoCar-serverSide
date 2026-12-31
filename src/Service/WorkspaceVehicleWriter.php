<?php
declare(strict_types=1);
namespace App\Service;

use App\Entity\{AgencyMembership,Utilisateur,Voiture};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,NotFoundHttpException,UnprocessableEntityHttpException};

/** Profile writes only. Lifecycle, agency transfer, purchases and accepted rental prices have their own workflows. */
final class WorkspaceVehicleWriter
{
    private const STRINGS=['marque'=>60,'modele'=>60,'version'=>60,'immatriculation'=>30,'vin'=>50,'typeCarburant'=>30,'transmission'=>30,'couleur'=>30,'categorie'=>40];
    private const INTEGERS=['annee'=>9999,'kilometrageActuel'=>2147483647,'places'=>2147483647,'portes'=>2147483647,'puissanceCv'=>2147483647];
    private const REQUIRED=['marque','modele','annee','kilometrageActuel','typeCarburant','prixJour'];
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private ActivityLogService $activity){}

    private function authorize(WorkspaceAccess $access,string $permission,array $data): void
    {
        if(!$access->allows($permission))throw new AccessDeniedHttpException('Scoped vehicle writing permission is required.');
        if(array_key_exists('prixJour',$data)&&!$access->allows('pricing.manage'))throw new AccessDeniedHttpException('Pricing management permission is required to set a daily rate.');
    }
    public function save(Utilisateur $user,Request $request,?int $id=null): Voiture
    {
        $access=$this->context->selectedAgency($user,$request);$permission=$id===null?'vehicle.create':'vehicle.update';$data=$this->validate($request,$id===null);$this->authorize($access,$permission,$data);
        return $this->em->wrapInTransaction(function()use($user,$access,$permission,$data,$id):Voiture{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($access->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($access->membership,LockMode::PESSIMISTIC_WRITE);
            $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$access->membership,'bureau'=>$access->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $current=$this->resolver->resolve($user,$access->membership->getCompany()->getId(),$access->bureau->getId());$this->authorize($current,$permission,$data);
            $vehicle=$id===null?new Voiture():$this->em->getRepository(Voiture::class)->findOneBy(['id'=>$id,'bureau'=>$current->bureau]);
            if(!$vehicle)throw new NotFoundHttpException('Vehicle not found.');
            if($id!==null){
                $this->em->refresh($vehicle,LockMode::PESSIMISTIC_WRITE);
                if($vehicle->getDeletedAt()!==null||$vehicle->getBureau()?->getId()!==$current->bureau->getId())throw new NotFoundHttpException('Vehicle not found.');
                if(in_array($vehicle->getVoitureStatus(),['vendu','archive','decommissioned'],true))throw new ConflictHttpException('Retired vehicles require their dedicated history workflow.');
            }
            $before=$this->snapshot($vehicle);foreach($data as $field=>$value)$vehicle->{'set'.ucfirst($field)}($value);
            if($id!==null&&$before===$this->snapshot($vehicle))return $vehicle;
            $now=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
            if($id===null){
                // Preserve V1's initial draft state; profile fields cannot transition it.
                $vehicle->setBureau($current->bureau)->setCreePar($user)->setCreeAu($now)->setVoitureStatus('brouillon')->setReservationStatus('confirmed');$this->em->persist($vehicle);
            }else $vehicle->setEditAu($now);
            $this->em->flush();
            if($id===null)$this->activity->logCreate('Voiture',$vehicle->getId(),$this->snapshot($vehicle),$current->bureau);
            else $this->activity->logUpdate('Voiture',$vehicle->getId(),$before,$this->snapshot($vehicle),$current->bureau);
            return $vehicle;
        });
    }
    private function validate(Request $request,bool $creating): array
    {
        if(strlen($request->getContent())>32768||$request->files->count())throw new UnprocessableEntityHttpException('Use bounded JSON profile fields; images use their dedicated upload.');
        try{$data=json_decode($request->getContent(),true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($data)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($data),array_merge(array_keys(self::STRINGS),array_keys(self::INTEGERS),['climatisation','prixJour'])))throw new UnprocessableEntityHttpException('Unsupported vehicle profile fields.');
        foreach($data as $field=>&$value){
            if(isset(self::STRINGS[$field])){
                if($value!==null&&(!is_string($value)||str_contains($value,"\0")))throw new UnprocessableEntityHttpException('Vehicle text fields must be strings or null.');
                $value=$value===null?null:trim($value);if($value==='')$value=null;
                if($value!==null&&mb_strlen($value)>self::STRINGS[$field])throw new UnprocessableEntityHttpException('Vehicle text is too long.');
            }elseif(isset(self::INTEGERS[$field])){
                if($value!==null&&(!is_int($value)||$value<0||$value>self::INTEGERS[$field]))throw new UnprocessableEntityHttpException('Use valid non-negative whole numbers.');
                if($field==='annee'&&$value!==null&&$value<1)throw new UnprocessableEntityHttpException('Use a positive vehicle year.');
            }elseif($field==='climatisation'){
                if(!is_bool($value))throw new UnprocessableEntityHttpException('Air conditioning must be a boolean.');
            }else $value=WorkspacePricingMoney::format(WorkspacePricingMoney::cents($value,false));
        }unset($value);
        foreach(self::REQUIRED as $field)if(($creating||array_key_exists($field,$data))&&($data[$field]??null)===null)throw new UnprocessableEntityHttpException('Required vehicle profile fields are missing.');
        return $data;
    }
    private function snapshot(Voiture $vehicle): array
    {
        $data=[];foreach(array_merge(array_keys(self::STRINGS),array_keys(self::INTEGERS),['prixJour']) as $field)$data[$field]=$vehicle->{'get'.ucfirst($field)}();$data['climatisation']=$vehicle->isClimatisation();return $data;
    }
}
