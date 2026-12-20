<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Pure booking calculation. No accepted charges, late-return fees or persistence. */
final class RentalBookingQuote
{
    public const MAX_DAYS = 10000;

    public function calculate(string $baseRate, \DateTimeImmutable $start, \DateTimeImmutable $end, array $policy, array $rules, \DateTimeImmutable $now): array
    {
        $zone = new \DateTimeZone($policy['timezone']);
        $start = $start->setTimezone($zone); $end = $end->setTimezone($zone);
        if ($end <= $start) throw new UnprocessableEntityHttpException('The end must be after the start.');
        $base = WorkspacePricingMoney::cents($baseRate, false);
        $units = []; $cursor = $start; $days = 0; $total = 0;
        // Anchor every boundary to the initial local clock, avoiding accumulated DST drift.
        while (true) {
            $next = $start->modify('+'.($days + 1).' days');
            if ($next > $end) break;
            if ($days >= self::MAX_DAYS) throw new UnprocessableEntityHttpException('The quote exceeds the supported duration.');
            $price = $this->daily($base, $cursor, $rules);
            $total = $this->add($total, $price['cents']);
            $units[] = ['start' => $cursor->format(DATE_ATOM), 'end' => $next->format(DATE_ATOM),
                'dailyPrice' => WorkspacePricingMoney::format($price['cents']), 'rule' => $price['rule']];
            $cursor = $next; $days++;
        }
        $remaining = $end->getTimestamp() - $cursor->getTimestamp();
        $hours = $policy['bookingExtraHoursEnabled'] ? intdiv($remaining, 3600) : 0;
        if ($policy['bookingExtraHoursEnabled'] && $policy['roundHours'] && $remaining % 3600 >= 1800) $hours++;
        $extra = 0; $cap = null; $extraRule = null;
        if ($remaining > 0) {
            $price = $this->daily($base, $cursor, $rules); $cap = $price['cents']; $extraRule = $price['rule'];
            $extra = min($cap, $hours * WorkspacePricingMoney::cents($policy['bookingHourlyPrice'], false));
            $total = $this->add($total, $extra);
        }
        $violations = [];
        if ($days < $policy['minimumRentalDays']) $violations[] = 'minimum_rental_days';
        if ($start->getTimestamp() < $now->getTimestamp() + $policy['minimumAdvanceHours'] * 3600) $violations[] = 'minimum_advance_hours';
        return ['status' => 'review_required', 'basis' => 'policy_and_seasonal_booking', 'currency' => 'MAD',
            'baseDailyPrice' => WorkspacePricingMoney::format($base), 'fullDays' => $days, 'dailyUnits' => $units,
            'extraHours' => ['enabled' => $policy['bookingExtraHoursEnabled'], 'remainingSeconds' => $remaining,
                'chargedHours' => $hours, 'hourlyPrice' => $policy['bookingHourlyPrice'],
                'dailyCap' => $cap === null ? null : WorkspacePricingMoney::format($cap), 'rule' => $extraRule,
                'amount' => WorkspacePricingMoney::format($extra)],
            'estimatedTotal' => WorkspacePricingMoney::format($total), 'policyViolations' => $violations,
            'policyChecksPassed' => $violations === [],
            'uncheckedRequirements' => ['availability_and_preparation', 'employee_call_and_customer_validation', 'final_price_acceptance']];
    }

    private function daily(int $base, \DateTimeImmutable $at, array $rules): array
    {
        $day = $at->format('Y-m-d'); $specific = []; $general = [];
        foreach ($rules as $rule) {
            if ($rule['start'] > $day || $rule['end'] < $day) continue;
            if ($rule['vehicleSpecific']) $specific[] = $rule; else $general[] = $rule;
        }
        $matches = $specific ?: $general;
        if (count($matches) > 1) throw new ConflictHttpException('Ambiguous active seasonal rules require review.');
        $rule = $matches[0] ?? null;
        return ['cents' => $rule ? WorkspacePricingMoney::adjusted($base, WorkspacePricingMoney::cents($rule['value']), $rule['type']) : $base,
            'rule' => $rule ? ['id' => $rule['id'], 'version' => $rule['version'], 'type' => $rule['type'], 'value' => $rule['value']] : null];
    }

    private function add(int $total, int $amount): int
    {
        if ($amount > WorkspacePricingMoney::MAX - $total) throw new UnprocessableEntityHttpException('The quote exceeds supported monetary limits.');
        return $total + $amount;
    }
}
