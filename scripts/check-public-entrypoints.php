<?php

declare(strict_types=1);

$public = dirname(__DIR__).'/public';
$unexpected = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($public, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if ($file->isFile() && preg_match('/\.(?:php[0-9]*|phtml|phar)\z/i', $file->getFilename())
        && $file->getPathname() !== $public.'/index.php') {
        $unexpected[] = substr($file->getPathname(), strlen($public) + 1);
    }
}
if (!is_file($public.'/index.php') || $unexpected !== []) {
    fwrite(STDERR, "Unexpected public PHP entrypoints: ".implode(', ', $unexpected)."\n");
    exit(1);
}
echo "Public PHP entrypoint check passed.\n";
