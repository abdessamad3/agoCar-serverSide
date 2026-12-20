<?php

declare(strict_types=1);

// A web server serves static uploads before Symfony authorization runs.
$directory = dirname(__DIR__).'/public/uploads/client-documents';
if (is_link($directory)) {
    fwrite(STDERR, "Public customer document storage must not be a symlink.\n"); exit(1);
}
if (is_dir($directory)) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->isFile() || $file->isLink()) {
            fwrite(STDERR, "Public customer documents remain. Restrict old static URLs and move the files to private storage before release.\n"); exit(1);
        }
    }
}
echo "Private customer document storage preflight passed.\n";
