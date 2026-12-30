<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ExpenseAttachment;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Local backend storage; the configured directory must be outside the web root. */
final class PrivateExpenseAttachmentStorage
{
    public function __construct(private string $directory, private string $publicDirectory) {}

    public function put(UploadedFile $file, string $extension): string
    {
        $name = bin2hex(random_bytes(16)).'.'.$extension;
        $file->move($this->root(true), $name);
        if (!chmod($this->root(false).'/'.$name, 0600)) {
            unlink($this->root(false).'/'.$name);
            throw new \RuntimeException('Unable to protect a expense attachment upload.');
        }
        return $name;
    }

    public function discard(string $name): void
    {
        try { $path = $this->path($name); } catch (NotFoundHttpException) { return; }
        if (!unlink($path)) throw new \RuntimeException('Unable to remove an uncommitted expense attachment upload.');
    }

    public function response(ExpenseAttachment $document): BinaryFileResponse
    {
        $path = $this->path($document->getStoredName());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if($mime!==$document->getMime()||filesize($path)!==$document->getSize()||!hash_equals($document->getDigest(),hash_file('sha256',$path)))throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('Attachment content requires review.');
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'application/pdf'], true)) {
            throw new NotFoundHttpException('Document not found.');
        }
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $mime);
        $name = self::safeOriginalName($document->getOriginalName() ?? 'document');
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heif', 'application/pdf' => 'pdf'][$mime];
        $name = (pathinfo($name, PATHINFO_FILENAME) ?: 'document').'.'.$extension;
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'document';
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name, $fallback);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Vary', 'Authorization, X-Company-ID, X-Agency-ID');
        return $response;
    }

    public static function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1f\x7f]/u', '', $name) ?? '';
        return mb_substr(trim($name), 0, 255) ?: 'document';
    }

    private function path(?string $name): string
    {
        if (!$name || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,254}\z/', $name)) {
            throw new NotFoundHttpException('Document not found.');
        }
        $root = $this->root(false); $candidate = $root.'/'.$name;
        $path = realpath($candidate);
        if (!$path || is_link($candidate) || dirname($path) !== $root || !is_file($path)) {
            throw new NotFoundHttpException('Document not found.');
        }
        return $path;
    }

    private function root(bool $create): string
    {
        if (!str_starts_with($this->directory, '/')) throw new \RuntimeException('Expense attachment storage must be an absolute private directory.');
        // Check ancestors before creating anything, including symlinked locations.
        $ancestor = $this->directory;
        while (!file_exists($ancestor) && !is_link($ancestor)) $ancestor = dirname($ancestor);
        $canonical = realpath($ancestor); $public = realpath($this->publicDirectory);
        if (!$canonical || !$public || $canonical === $public || str_starts_with($canonical, $public.'/')) {
            throw new \RuntimeException('Expense attachment storage must be outside the public directory.');
        }
        if (!is_dir($this->directory)) {
            if (!$create) throw new NotFoundHttpException('Document not found.');
            if (!mkdir($this->directory, 0700, true) && !is_dir($this->directory)) throw new \RuntimeException('Expense attachment storage is unavailable.');
        }
        $root = realpath($this->directory);
        if (!$root || $root === $public || str_starts_with($root, $public.'/')) throw new \RuntimeException('Unsafe expense attachment storage directory.');
        return $root;
    }
}
