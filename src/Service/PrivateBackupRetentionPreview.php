<?php

declare(strict_types=1);
namespace App\Service;

/** Preview only. No manifest/blob deletion and no remote backup success claim. */
final class PrivateBackupRetentionPreview
{
    public function __construct(private PrivateBackupSnapshotVerifier $verifier) {}

    public function preview(array $settings, \DateTimeImmutable $now): array
    {
        $settings = BackupSettings::validate($settings); $catalog = $this->verifier->catalog();
        $localNow = $now->setTimezone(new \DateTimeZone($settings['timezone']));
        $cutoff = $localNow->modify('-'.$settings['dailyRetentionDays'].' days');
        $selected = []; $all = [];
        foreach ($catalog as $report) {
            $manifest = $report['manifest']; $stamp = new \DateTimeImmutable($manifest['createdAt']);
            $record = ['snapshotId' => $report['snapshotId'], 'createdAt' => $stamp, 'manifestDigest' => $report['manifestDigest'], 'manifest' => $manifest];
            $all[] = $record;
            if (($manifest['retentionFrequency'] ?? null) === $settings['frequency'] && $stamp <= $now) $selected[] = $record;
        }
        usort($selected, static fn(array $a, array $b): int => $b['createdAt'] <=> $a['createdAt']);
        $newest = $selected[0]['createdAt'] ?? null;
        $countBoundary = $selected[$settings['successfulCopiesToKeep'] - 1]['createdAt'] ?? null;
        $keep = []; $candidates = []; $protected = []; $released = []; $catalogIdentity = [];
        foreach ($all as $record) {
            $manifest = $record['manifest']; $stamp = $record['createdAt']; $frequency = $manifest['retentionFrequency'] ?? null;
            $reason = null;
            if ($frequency === null) $reason = 'unclassified_snapshot_requires_review';
            elseif ($frequency !== $settings['frequency']) $reason = 'other_schedule_preserved';
            elseif ($stamp > $now) $reason = 'future_recorded_time_requires_review';
            elseif ($newest !== null && $stamp == $newest) $reason = 'latest_verified_copy_protected';
            elseif ($settings['frequency'] === 'daily' && $stamp >= $cutoff) $reason = 'within_daily_retention';
            elseif ($settings['frequency'] !== 'daily' && ($countBoundary === null || $stamp >= $countBoundary)) $reason = 'within_successful_copy_count';
            $row = ['snapshotId' => $record['snapshotId'], 'manifestDigest' => $record['manifestDigest'], 'reason' => $reason ?? 'outside_selected_retention'];
            if ($reason !== null) $keep[] = $row; else $candidates[] = $row;
            foreach ($manifest['files'] as $file) {
                if ($reason !== null) $protected[$file['digest']] = true; else $released[$file['digest']] = true;
            }
            $catalogIdentity[] = [$record['snapshotId'], $record['manifestDigest']];
        }
        $protectedDigests = array_keys($protected); sort($protectedDigests);
        $releaseCandidates = array_keys(array_diff_key($released, $protected)); sort($releaseCandidates);
        return ['scope' => 'verified_local_staging_catalog', 'readOnly' => true, 'deletionAuthorized' => false,
            'remoteSuccessfulBackupCatalogValidated' => false, 'applicationRestoreValidated' => false,
            'frequency' => $settings['frequency'], 'dailyCutoff' => $cutoff->format(DATE_ATOM),
            'observedSnapshotCount' => count($all), 'catalogDigest' => hash('sha256', json_encode($catalogIdentity, JSON_THROW_ON_ERROR)),
            'retained' => $keep, 'candidateSnapshots' => $candidates, 'protectedBlobDigests' => $protectedDigests,
            'candidateReleasedBlobDigests' => $releaseCandidates];
    }
}
