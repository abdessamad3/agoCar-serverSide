<?php
declare(strict_types=1);
namespace App\EventSubscriber;
use App\Entity\FinancialAccountEntry;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
/** A late cash movement may overlap a count already settled; require explicit linked review. */
#[AsDoctrineListener(event:Events::onFlush)]
final class SettledCashBackfillGuard
{
    public function onFlush(OnFlushEventArgs $event): void
    {
        $entries=[];$ids=[];foreach($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity)if($entity instanceof FinancialAccountEntry&&$entity->getAccount()->getKind()==='cash'){$d=$entity->data();if(in_array($d['kind'],['opening_balance','cash_settlement'],true))continue;$entries[]=$d;$ids[]=$d['accountId'];}if(!$entries)return;
        $at=$event->getObjectManager()->getConnection()->fetchAllKeyValue("SELECT s.account_id,MAX(r.recorded_at) FROM cash_settlement_request s JOIN cash_review r ON r.id=s.review_id JOIN cash_settlement_decision d ON d.request_id=s.id WHERE d.outcome='approve' AND d.entry_id IS NOT NULL AND s.account_id IN (?) GROUP BY s.account_id FOR UPDATE",[array_values(array_unique($ids))],[ArrayParameterType::INTEGER]);
        foreach($entries as $entry){$occurred=(new \DateTimeImmutable($entry['occurredAt']))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');if(isset($at[$entry['accountId']])&&$occurred<$at[$entry['accountId']])throw new ConflictHttpException('Review the possible cash settlement link before recording this older cash movement.');}
    }
}
