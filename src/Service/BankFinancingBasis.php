<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Declared purchase/down-payment basis; no cash payment or interest inference. */
final class BankFinancingBasis
{
    public static function fromInput(mixed $input): ?array
    {
        if($input===null)return null;
        if(!is_array($input)||array_diff(array_keys($input),['purchaseAmount','downPaymentAmount'])||!array_key_exists('purchaseAmount',$input)||!array_key_exists('downPaymentAmount',$input))throw new UnprocessableEntityHttpException('Enter purchase amount and down payment together.');
        $purchase=WorkspacePricingMoney::cents($input['purchaseAmount'],false);$down=WorkspacePricingMoney::cents($input['downPaymentAmount'],false);
        if($purchase<=0||$down>=$purchase)throw new UnprocessableEntityHttpException('A financed purchase must have a positive amount remaining after the down payment.');
        return ['purchaseAmount'=>WorkspacePricingMoney::format($purchase),'downPaymentAmount'=>WorkspacePricingMoney::format($down),'financedAmount'=>WorkspacePricingMoney::format($purchase-$down)];
    }
    public static function checked(?array $basis): ?array
    {
        if($basis===null)return null;
        $normalized=self::fromInput(array_intersect_key($basis,array_flip(['purchaseAmount','downPaymentAmount'])));
        if(!JsonSnapshotEquality::same($normalized,$basis))throw new UnprocessableEntityHttpException('The recorded financing basis is inconsistent.');return $normalized;
    }
}
