<?php
declare(strict_types=1);
namespace App\Service;
/** Cumulative actual per-line payouts, excluding amounts already reflected by a bank table. */
final class BankInstallmentBalance
{
    public static function total(array $events): int{return $events===[]?0:$events[array_key_last($events)]['paidCents'];}
    public static function after(array $events,int $checkpoint): int
    {
        $lo=0;$hi=count($events)-1;$before=0;
        while($lo<=$hi){$mid=intdiv($lo+$hi,2);if($events[$mid]['sequence']<=$checkpoint){$before=$events[$mid]['paidCents'];$lo=$mid+1;}else $hi=$mid-1;}
        return self::total($events)-$before;
    }
}
