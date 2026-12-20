<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** Interpret V1 wall times conservatively; preparation is elapsed, nonbillable time. */
final class RentalAvailabilityWindow
{
    public function instants(string $text, \DateTimeZone $zone): array
    {
        $naive = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $text, new \DateTimeZone('UTC'));
        if (!$naive || $naive->format('Y-m-d H:i:s') !== $text || (int) $naive->format('Y') < 1000 || (int) $naive->format('Y') > 9999) return [];
        $offsets = [$zone->getOffset($naive) => true];
        foreach ($zone->getTransitions($naive->getTimestamp() - 172800, $naive->getTimestamp() + 172800) ?: [] as $transition) $offsets[$transition['offset']] = true;
        $result = [];
        foreach (array_keys($offsets) as $offset) {
            $instant = $naive->getTimestamp() - $offset;
            if ((new \DateTimeImmutable('@'.$instant))->setTimezone($zone)->format('Y-m-d H:i:s') === $text) $result[] = $instant;
        }
        sort($result); return array_values(array_unique($result));
    }

    public function requested(\DateTimeImmutable $start, \DateTimeImmutable $end, \DateTimeZone $zone): array
    {
        $starts = $this->instants($start->format('Y-m-d H:i:s'), $zone); $ends = $this->instants($end->format('Y-m-d H:i:s'), $zone);
        if (count($starts) !== 1 || count($ends) !== 1 || $ends[0] <= $starts[0]) throw new BadRequestHttpException('Use unambiguous, existing company-local start/end times in the supported date range.');
        return [$starts[0], $ends[0]];
    }

    public function blocks(string $start, string $end, \DateTimeZone $zone, int $requestedStart, int $requestedEnd, int $minutes): bool
    {
        $starts = $this->instants($start, $zone); $ends = $this->instants($end, $zone);
        // Bad existing times require review, rather than advertising that vehicle as free.
        if (!$starts || !$ends || max($ends) <= min($starts)) return true;
        return min($starts) < $requestedEnd + $minutes * 60 && max($ends) + $minutes * 60 > $requestedStart;
    }

    public function envelope(\DateTimeImmutable $start, \DateTimeImmutable $end, int $minutes): array
    {
        $utc = new \DateTimeZone('UTC');
        $a = new \DateTimeImmutable($start->format('Y-m-d H:i:s'), $utc); $b = new \DateTimeImmutable($end->format('Y-m-d H:i:s'), $utc);
        $min = new \DateTimeImmutable('1000-01-01 00:00:00', $utc); $max = new \DateTimeImmutable('9999-12-31 23:59:59', $utc);
        // Two days cover offset changes in the naive V1 storage; precise comparison follows.
        $a = $a->modify('-'.$minutes.' minutes')->modify('-2 days'); $b = $b->modify('+'.$minutes.' minutes')->modify('+2 days');
        return [($a < $min ? $min : $a)->format('Y-m-d H:i:s'), ($b > $max ? $max : $b)->format('Y-m-d H:i:s')];
    }
}
