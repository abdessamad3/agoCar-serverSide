<?php

declare(strict_types=1);
namespace App\Service;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Validates the approved platform settings; no scheduler or file deletion here. */
final class BackupSettings
{
    public const DEFAULTS = [
        'frequency' => 'daily', 'time' => '03:00', 'timezone' => 'Africa/Casablanca',
        'dailyRetentionDays' => 30, 'successfulCopiesToKeep' => 3,
        'additionalRetries' => 3, 'retryIntervalMinutes' => 30,
    ];

    public static function validate(array $settings): array
    {
        if (count($settings) !== count(self::DEFAULTS) || array_diff_key($settings, self::DEFAULTS)
            || array_diff_key(self::DEFAULTS, $settings)
            || !in_array($settings['frequency'] ?? null, ['daily', 'weekly', 'monthly'], true)
            || !is_string($settings['time'] ?? null) || !preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $settings['time'])
            || !is_string($settings['timezone'] ?? null) || !in_array($settings['timezone'], \DateTimeZone::listIdentifiers(), true)) {
            throw new UnprocessableEntityHttpException('Supply the complete backup settings with a valid frequency, local time and IANA timezone.');
        }
        foreach (['dailyRetentionDays' => [1, 36500], 'successfulCopiesToKeep' => [1, 10000],
            'additionalRetries' => [0, 100], 'retryIntervalMinutes' => [1, 10080]] as $key => [$minimum, $maximum]) {
            if (!is_int($settings[$key]) || $settings[$key] < $minimum || $settings[$key] > $maximum) {
                throw new UnprocessableEntityHttpException('Backup retention and retry settings must be integers within supported bounds.');
            }
        }
        return array_replace(self::DEFAULTS, $settings);
    }
}
