<?php

declare(strict_types=1);
namespace App\Service;

/** Internal staging only: no DB export, scheduler, network transfer or restore. */
final class PrivateBackupSnapshotStore
{
    public function __construct(private string $directory, private array $sources, private string $publicDirectory) {}

    private function inside(string $path, string $parent): bool
    {
        return $path === $parent || str_starts_with($path, $parent.'/');
    }

    private function directory(string $path, bool $create): string
    {
        if (!str_starts_with($path, '/') || str_contains($path, "\0")) throw new \RuntimeException('Backup directories must be absolute.');
        $path = rtrim($path, '/'); $ancestor = $path;
        while (!file_exists($ancestor) && !is_link($ancestor)) {
            $parent = dirname($ancestor); if ($parent === $ancestor) throw new \RuntimeException('Invalid backup directory.'); $ancestor = $parent;
        }
        // Resolve every existing component rather than following linked directories.
        for ($component = $ancestor; $component !== '/'; $component = dirname($component)) {
            if (is_link($component)) throw new \RuntimeException('Linked backup directories are not permitted.');
        }
        if (!is_dir($ancestor)) throw new \RuntimeException('Backup directory parent is not a directory.');
        $resolved = realpath($ancestor);
        if ($resolved === false) throw new \RuntimeException('Backup directory cannot be resolved.');
        $canonical = $resolved.substr($path, strlen($ancestor));
        if (preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $canonical)) throw new \RuntimeException('Backup paths must be canonical.');
        if ($create && !is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) throw new \RuntimeException('Cannot create private backup directory.');
        return $canonical;
    }

    private function roots(): array
    {
        $target = $this->directory($this->directory, false);
        $public = realpath($this->publicDirectory);
        if ($public === false || $target === '/' || $this->inside($target, $public)) throw new \RuntimeException('Backup destination must be outside the public directory.');
        if ($this->sources === []) throw new \RuntimeException('Backup sources must be configured explicitly.');
        $roots = [];
        foreach ($this->sources as $label => $path) {
            if ($label === 'database' || !is_string($label) || !preg_match('/\A[a-z][a-z0-9_-]{0,49}\z/', $label) || !is_string($path)) throw new \RuntimeException('Invalid backup source configuration.');
            $root = $this->directory($path, false);
            if (!is_dir($root)) throw new \RuntimeException('A configured backup source is missing.');
            if ($this->inside($target, $root) || $this->inside($root, $target)) throw new \RuntimeException('Backup destination overlaps a source.');
            $roots[$label] = $root;
        }
        return [$target, $roots];
    }

    private function protectedDirectory(string $path): void
    {
        $this->directory($path, true);
        if (!chmod($path, 0700)) throw new \RuntimeException('Cannot protect backup directory.');
    }

    /** Copy a stable regular file to an immutable content-addressed blob. */
    private function blob(string $path, string $root): array
    {
        $this->directory(dirname($path), false);
        clearstatcache(true, $path); $before = @lstat($path);
        if (!$before || ($before['mode'] & 0170000) !== 0100000) throw new \RuntimeException('Backup source must be a regular non-linked file.');
        $input = @fopen($path, 'rb');
        if ($input === false) throw new \RuntimeException('Cannot read backup source.');
        $temporary = null; $output = null;
        try {
            $opened = fstat($input);
            if (!$opened || $opened['dev'] !== $before['dev'] || $opened['ino'] !== $before['ino']) throw new \RuntimeException('Backup source changed while opening.');
            $temporary = tempnam($root.'/staging', 'blob-');
            if ($temporary === false || !chmod($temporary, 0600)) throw new \RuntimeException('Cannot stage private backup file.');
            $output = fopen($temporary, 'wb'); if ($output === false) throw new \RuntimeException('Cannot write backup staging file.');
            $hash = hash_init('sha256'); $bytes = 0;
            while (!feof($input)) {
                $chunk = fread($input, 1048576); if ($chunk === false) throw new \RuntimeException('Backup source read failed.');
                if ($chunk === '') { if (!feof($input)) throw new \RuntimeException('Backup source read stalled.'); break; }
                hash_update($hash, $chunk); $length = strlen($chunk); $offset = 0;
                while ($offset < $length) { $written = fwrite($output, substr($chunk, $offset)); if (!$written) throw new \RuntimeException('Backup staging write failed.'); $offset += $written; }
                $bytes += $length;
            }
            if (!fflush($output) || !fsync($output)) throw new \RuntimeException('Cannot flush staged backup file.');
            fclose($output); $output = null;
            clearstatcache(true, $path); $after = @lstat($path); $final = fstat($input);
            foreach (['dev', 'ino', 'size', 'mtime', 'ctime'] as $field) {
                if (!$after || !$final || $before[$field] !== $after[$field] || $before[$field] !== $final[$field]) throw new \RuntimeException('Backup source changed during copying.');
            }
            if ($bytes !== $before['size']) throw new \RuntimeException('Backup source size changed during copying.');
            $digest = hash_final($hash); $destination = $root.'/blobs/'.$digest;
            if (is_link($destination)) throw new \RuntimeException('Linked backup blob is unsafe.');
            $new = !file_exists($destination);
            if (!$new) {
                if (!is_file($destination) || filesize($destination) !== $bytes || !hash_equals($digest, (string)hash_file('sha256', $destination))) throw new \RuntimeException('Stored backup blob integrity failed.');
            } elseif (!rename($temporary, $destination)) throw new \RuntimeException('Cannot publish backup blob.');
            return ['digest' => $digest, 'bytes' => $bytes, 'new' => $new];
        } finally {
            fclose($input); if (is_resource($output)) fclose($output);
            if (is_string($temporary) && is_file($temporary)) unlink($temporary);
        }
    }

    /** Operator supplies a separately prepared DB dump; this does not validate SQL consistency. */
    public function create(string $snapshotId, string $databaseDump, \DateTimeImmutable $createdAt, ?string $retentionFrequency = null): array
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,79}\z/', $snapshotId)) throw new \InvalidArgumentException('Invalid backup snapshot ID.');
        if ($retentionFrequency !== null && !in_array($retentionFrequency, ['daily', 'weekly', 'monthly'], true)) throw new \InvalidArgumentException('Invalid backup retention frequency.');
        [$root, $sources] = $this->roots();
        $dumpDirectory = $this->directory(dirname($databaseDump), false); $dump = $dumpDirectory.'/'.basename($databaseDump);
        if (!str_starts_with($databaseDump, '/') || $this->inside($dump, $root) || !is_file($dump) || is_link($dump) || filesize($dump) === 0) throw new \RuntimeException('An external non-empty prepared database dump is required.');
        $this->protectedDirectory($root);
        foreach (['blobs', 'snapshots', 'staging'] as $part) $this->protectedDirectory($root.'/'.$part);
        $lockPath = $root.'/.lock'; if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath))) throw new \RuntimeException('Linked backup lock is unsafe.');
        $lock = fopen($lockPath, 'c'); if ($lock === false) throw new \RuntimeException('Cannot open backup lock.');
        $temporary = null;
        try {
            if (!chmod($lockPath, 0600) || !flock($lock, LOCK_EX | LOCK_NB)) throw new \RuntimeException('Backup store is busy or cannot be protected.');
            $destination = $root.'/snapshots/'.$snapshotId.'.json';
            if (file_exists($destination) || is_link($destination)) throw new \RuntimeException('Backup snapshot already exists.');
            $files = []; $newBytes = 0; $newBlobs = 0;
            $capture = function(string $source, string $relative, string $path) use ($root, &$files, &$newBytes, &$newBlobs): void {
                $blob = $this->blob($path, $root); $files[] = ['source' => $source, 'path' => $relative, 'digest' => $blob['digest'], 'bytes' => $blob['bytes']];
                if ($blob['new']) { $newBytes += $blob['bytes']; ++$newBlobs; }
            };
            $capture('database', 'prepared-dump', $dump);
            foreach ($sources as $label => $source) {
                $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
                foreach ($iterator as $file) {
                    if ($file->isLink()) throw new \RuntimeException('Linked backup sources are unsafe.');
                    if ($file->isDir()) continue;
                    $path = $file->getPathname(); $relative = substr($path, strlen($source) + 1);
                    if (preg_match('/[\x00-\x1f\x7f\\\\]/', $relative)) throw new \RuntimeException('Backup source filename is not portable.');
                    $capture($label, $relative, $path);
                }
            }
            usort($files, static fn(array $a, array $b): int => [$a['source'], $a['path']] <=> [$b['source'], $b['path']]);
            $manifest = ['format' => 1, 'snapshotId' => $snapshotId, 'createdAt' => $createdAt->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM),
                'scope' => 'configured_sources_and_prepared_database_dump', 'databaseConsistencyValidated' => false, 'retentionFrequency' => $retentionFrequency,
                'files' => $files, 'newBlobCount' => $newBlobs, 'newBlobBytes' => $newBytes];
            $temporary = tempnam($root.'/staging', 'manifest-');
            $json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            if (strlen($json) > PrivateBackupSnapshotVerifier::MAX_MANIFEST_BYTES) throw new \RuntimeException('Backup manifest exceeds supported size.');
            if ($temporary === false || !chmod($temporary, 0600) || file_put_contents($temporary, $json) !== strlen($json)) throw new \RuntimeException('Cannot stage backup manifest.');
            $stream = fopen($temporary, 'ab');
            if ($stream === false) throw new \RuntimeException('Cannot flush backup manifest.');
            try { if (!fflush($stream) || !fsync($stream)) throw new \RuntimeException('Cannot flush backup manifest.'); } finally { fclose($stream); }
            if (!rename($temporary, $destination)) throw new \RuntimeException('Cannot publish backup manifest.');
            return $manifest;
        } finally {
            if (is_string($temporary) && is_file($temporary)) unlink($temporary);
            flock($lock, LOCK_UN); fclose($lock);
        }
    }
}
