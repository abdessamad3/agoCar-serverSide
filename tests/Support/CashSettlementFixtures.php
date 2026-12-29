<?php
declare(strict_types=1);
namespace App\Tests\Support;
use App\Entity\{FinancialAccount,FinancialAccountEntry};
trait CashSettlementFixtures
{
    use WorkspaceFixtures;
    protected function post(string $url,array $d): void{$this->httpClient->request('POST',$url,server:['CONTENT_TYPE'=>'application/json'],content:json_encode((object)$d));}
    protected function body(): array{return json_decode($this->httpClient->getResponse()->getContent(),true);}
    protected function observeCash(array $s,string $amount='900.00',string $kind='cash'): array
    {
        $id=$s['accounts'][$kind]->getId();$this->httpClient->request('GET','/api/financial-accounts/'.$id.'/cash-review-preview');$this->assertResponseIsSuccessful();$p=$this->body();$this->post('/api/financial-accounts/'.$id.'/cash-reviews',['expectedReviewVersion'=>$p['reviewVersion'],'expectedEntryId'=>$p['expectedEntryId'],'countedAmount'=>$amount,'requestKey'=>'settlement-count-'.$kind.'-'.$p['reviewVersion'],'reason'=>'Actual count investigated']);$this->assertResponseIsSuccessful();return $this->body();
    }
    protected function scope(bool $grant=true,bool $owner=true,string $counted='900.00',string $opening='1000.00'): array
    {
        $company=$this->company('Cash settlements');$agency=$this->agency($company,'Local');$other=$this->agency($company,'Other');$foreign=$this->agency($this->company('Foreign'),'Foreign');$user=$this->makeUser('cash-settlements@test.local',['ROLE_USER'],$foreign);$member=$this->member($company,$user,$owner);$assignment=$this->assign($member,$agency,['accountant']);$this->assign($member,$other,['accountant']);if($grant)$assignment->setAllowedPermissions(['financial.cash_settlement_request']);$accounts=[];
        foreach([['cash',$agency,$opening],['zero',$agency,'0.00'],['bank',$agency,'0.00'],['other',$other,'0.00'],['foreign',$foreign,'0.00']] as [$name,$bureau,$amount]){$account=new FinancialAccount($bureau,$bureau->getCompany()->getId(),$user->getId(),['requestKey'=>'settlement-account-'.$name,'name'=>$name,'kind'=>$name==='bank'?'bank':'cash','openingAmount'=>$amount,'openedAt'=>new \DateTimeImmutable('2026-01-01T00:00:00Z'),'reason'=>'Existing funds']);$this->em->persist($account);$this->em->persist(new FinancialAccountEntry($account,$user->getId()));$accounts[$name]=$account;}$this->em->flush();$this->authenticate($this->token($user));$this->httpClient->setServerParameter('HTTP_X_COMPANY_ID',(string)$company->getId());$this->httpClient->setServerParameter('HTTP_X_AGENCY_ID',(string)$agency->getId());$s=compact('company','agency','other','foreign','user','member','assignment','accounts');$s['review']=$this->observeCash($s,$counted);return $s;
    }
    protected function payload(array $s,array $extra=[]): array{return array_replace(['reviewId'=>$s['review']['id'],'expectedReviewVersion'=>$s['review']['reviewVersion'],'expectedEntryId'=>$s['review']['cutoffEntryId'],'requestKey'=>'cash-settlement-original','reason'=>'Residual remains after investigation'],$extra);}
    protected function record(array $s,array $extra=[],string $kind='cash'): void{$this->post('/api/financial-accounts/'.$s['accounts'][$kind]->getId().'/cash-settlements',$this->payload($s,$extra));}
    protected function reject(array $s,int $id,array $extra=[],string $kind='cash'): void{$this->post('/api/financial-accounts/'.$s['accounts'][$kind]->getId().'/cash-settlements/'.$id.'/reject',array_replace(['expectedVersion'=>1,'requestKey'=>'cash-settlement-rejection','reason'=>'Review source records again'],$extra));}
}
