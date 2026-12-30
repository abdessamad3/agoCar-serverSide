<?php

declare(strict_types=1);
namespace App\Service;

/** Independent read-only integrity check; this is not an application restore test. */
final class PrivateBackupSnapshotVerifier
{
    public const MAX_MANIFEST_BYTES = 64 * 1048576;
    public function __construct(private string $directory, private string $publicDirectory) {}

    private function regular(string $path): void
    {
        clearstatcache(true, $path); $stat = @lstat($path);
        if (!$stat || ($stat['mode'] & 0170000) !== 0100000 || is_link($path)) throw new \RuntimeException('Backup evidence must be a regular private file.');
    }
    private function root(): string
    {
        if (!str_starts_with($this->directory, '/')) throw new \RuntimeException('Backup store must be absolute.');
        $root = realpath($this->directory); $public = realpath($this->publicDirectory);
        if (!$root || !$public || !is_dir($root) || $root === '/' || $root === $public || str_starts_with($root, $public.'/')) throw new \RuntimeException('Backup store must exist outside the public directory.');
        for ($part = rtrim($this->directory, '/'); $part !== '/'; $part = dirname($part)) {
            if (is_link($part)) throw new \RuntimeException('Linked backup store is unsafe.');
        }
        foreach (['snapshots', 'blobs'] as $part) {
            if (!is_dir($root.'/'.$part) || is_link($root.'/'.$part) || realpath($root.'/'.$part) !== $root.'/'.$part) throw new \RuntimeException('Backup evidence directory is unsafe.');
        }
        return $root;
    }
    private function validPath(mixed $path): bool
    {
        if (!is_string($path) || $path === '' || str_starts_with($path, '/') || preg_match('/[\x00-\x1f\x7f\\\\]/', $path)) return false;
        foreach (explode('/', $path) as $part) if ($part === '' || $part === '.' || $part === '..') return false;
        return true;
    }
    /** Complete local manifest set under one shared lock; a bad entry aborts it. */
    public function catalog(): array
    {
        $root = $this->root(); $this->regular($root.'/.lock');
        $lock = @fopen($root.'/.lock', 'rb'); if ($lock === false) throw new \RuntimeException('Cannot read backup lock.');
        try {
            if (!flock($lock, LOCK_SH | LOCK_NB)) throw new \RuntimeException('Backup store is busy.');
            $reports = [];
            foreach (new \DirectoryIterator($root.'/snapshots') as $entry) {
                if ($entry->isDot()) continue;
                if (!preg_match('/\A([A-Za-z0-9][A-Za-z0-9_-]{0,79})\.json\z/', $entry->getFilename(), $match)) throw new \RuntimeException('Unexpected backup catalog entry; review required.');
                $reports[] = $this->verify($match[1]);
            }
            usort($reports, static fn(array $a, array $b): int => $a['snapshotId'] <=> $b['snapshotId']);
            return $reports;
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public function verify(string $snapshotId): array
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,79}\z/', $snapshotId)) throw new \InvalidArgumentException('Invalid backup snapshot ID.');
        $root = $this->root(); $lockPath = $root.'/.lock'; $this->regular($lockPath);
        $lock = @fopen($lockPath, 'rb'); if ($lock === false) throw new \RuntimeException('Cannot read backup lock.');
        try {
            if (!flock($lock, LOCK_SH | LOCK_NB)) throw new \RuntimeException('Backup store is busy.');
            $path = $root.'/snapshots/'.$snapshotId.'.json'; $this->regular($path);
            if (filesize($path) > self::MAX_MANIFEST_BYTES) throw new \RuntimeException('Backup manifest exceeds supported size.');
            $json = @file_get_contents($path); if (!is_string($json)) throw new \RuntimeException('Cannot read backup manifest.');
            try { $manifest = json_decode($json, true, 512, JSON_THROW_ON_ERROR); }
            catch (\JsonException $e) { throw new \RuntimeException('Invalid backup manifest JSON.', 0, $e); }
            $keys = ['format','snapshotId','createdAt','scope','databaseConsistencyValidated','files','newBlobCount','newBlobBytes'];
            if (!is_array($manifest) || array_diff(array_keys($manifest), [...$keys, 'retentionFrequency']) || array_diff($keys, array_keys($manifest))
                || $manifest['format'] !== 1 || $manifest['snapshotId'] !== $snapshotId
                || $manifest['scope'] !== 'configured_sources_and_prepared_database_dump'
                || $manifest['databaseConsistencyValidated'] !== false || !is_string($manifest['createdAt'])
                || !is_array($manifest['files']) || !array_is_list($manifest['files']) || $manifest['files'] === []
                || !is_int($manifest['newBlobCount']) || $manifest['newBlobCount'] < 0
                || !is_int($manifest['newBlobBytes']) || $manifest['newBlobBytes'] < 0) throw new \RuntimeException('Invalid backup manifest structure.');
            if (($manifest['retentionFrequency'] ?? null) !== null && !in_array($manifest['retentionFrequency'], ['daily','weekly','monthly'], true)) throw new \RuntimeException('Invalid backup retention frequency.');
            $created = \DateTimeImmutable::createFromFormat(DATE_ATOM, $manifest['createdAt']);
            if (!$created || $created->format(DATE_ATOM) !== $manifest['createdAt']) throw new \RuntimeException('Invalid backup manifest date.');
            $seen = []; $blobs = []; $databaseCount = 0; $bytes = 0;
            foreach ($manifest['files'] as $entry) {
                $entryKeys = ['source','path','digest','bytes'];
                if (!is_array($entry) || array_diff(array_keys($entry), $entryKeys) || array_diff($entryKeys, array_keys($entry))
                    || !is_string($entry['source']) || !preg_match('/\A[a-z][a-z0-9_-]{0,49}\z/', $entry['source'])
                    || !$this->validPath($entry['path']) || !is_string($entry['digest']) || !preg_match('/\A[0-9a-f]{64}\z/', $entry['digest'])
                    || !is_int($entry['bytes']) || $entry['bytes'] < 0) throw new \RuntimeException('Invalid backup file reference.');
                $identity = $entry['source'].'/'.$entry['path'];
                if (isset($seen[$identity])) throw new \RuntimeException('Duplicate backup file reference.');
                $seen[$identity] = true;
                if ($entry['source'] === 'database') {
                    if ($entry['path'] !== 'prepared-dump' || $entry['bytes'] === 0) throw new \RuntimeException('Invalid database dump reference.');
                    ++$databaseCount;
                }
                $digest = $entry['digest'];
                if (isset($blobs[$digest])) {
                    if ($blobs[$digest] !== $entry['bytes']) throw new \RuntimeException('Contradictory backup blob size.');
                    continue;
                }
                $blob = $root.'/blobs/'.$digest; $this->regular($blob);
                if (filesize($blob) !== $entry['bytes'] || !hash_equals($digest, (string)@hash_file('sha256', $blob))) throw new \RuntimeException('Backup blob content integrity failed.');
                $blobs[$digest] = $entry['bytes']; $bytes += $entry['bytes'];
            }
            if ($databaseCount !== 1) throw new \RuntimeException('Backup requires exactly one database dump reference.');
            return ['snapshotId' => $snapshotId, 'manifestDigest' => hash('sha256', $json), 'integrityVerified' => true,
                'fileReferenceCount' => count($manifest['files']), 'uniqueBlobCount' => count($blobs), 'uniqueBlobBytes' => $bytes,
                'applicationRestoreValidated' => false, 'databaseConsistencyValidated' => false,
                'remoteTransferVerified' => false, 'readOnly' => true, 'manifest' => $manifest];
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }
}
