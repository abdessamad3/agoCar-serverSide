<?php

declare(strict_types=1);
namespace App\Service;

/** Metadata-only inventory of fixed legacy upload categories; never serves public bytes. */
final class LegacyRegisteredFileMeter
{
    private const DIRECTORIES = [
        'legacy_vehicle_images' => ['cars'], 'legacy_vehicle_gallery' => ['cars'], 'legacy_company_logos' => ['logos'],
        'legacy_damage_photos' => ['damage-photos'], 'legacy_return_photos' => ['damage-photos'],
        'legacy_credit_documents' => ['credit-documents'], 'legacy_credit_receipts' => ['credit-payments'],
        'legacy_technical_documents' => ['technical-inspection','compliance'], 'legacy_oil_document' => ['vidange'],
        'legacy_oil_documents' => ['vidange'], 'legacy_repair_documents' => ['reparation','damage-receipts'],
        'legacy_adblue_documents' => ['adblue'],
        'legacy_expense_documents' => ['depense-documents'], 'legacy_expense_receipts' => ['payment-receipts'],
        'legacy_insurance_documents' => ['compliance', 'insurance'], 'legacy_vignette_documents' => ['compliance', 'vignette'],
    ];
    private ?array $root = null;
    public function __construct(private string $publicDirectory) {}
    public function reset(): void { $this->root = null; }
    public function supports(string $category): bool { return isset(self::DIRECTORIES[$category]); }
    private function root(): array
    {
        if ($this->root !== null) return $this->root;
        $public = realpath($this->publicDirectory);
        if (!$public || !is_dir($public)) return $this->root = ['safe' => false, 'path' => null];
        $uploads = $public.'/uploads';
        if (is_link($uploads) || (file_exists($uploads) && !is_dir($uploads))) return $this->root = ['safe' => false, 'path' => null];
        return $this->root = ['safe' => true, 'path' => is_dir($uploads) ? $uploads : null];
    }
    public function configured(string $category): bool
    {
        if (!$this->supports($category) || !$this->root()['safe']) return false;
        $root = $this->root()['path'];
        if ($root === null) return true;
        foreach (self::DIRECTORIES[$category] as $directory) {
            $dir = $root.'/'.$directory;
            if (is_link($dir) || (file_exists($dir) && !is_dir($dir))) return false;
        }
        return true;
    }
    public function inspect(string $category, mixed $name): array
    {
        if (!$this->configured($category)) return ['status' => 'configuration'];
        if (!is_string($name)) return ['status' => 'unsafe'];
        $directory = null;
        foreach (self::DIRECTORIES[$category] as $allowed) {
            $prefix = '/uploads/'.$allowed.'/';
            if (str_starts_with($name, $prefix)) { $directory = $allowed; $name = substr($name, strlen($prefix)); break; }
        }
        if ($directory === null) {
            if (count(self::DIRECTORIES[$category]) !== 1) return ['status' => 'unsafe'];
            $directory = self::DIRECTORIES[$category][0];
        }
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,254}\z/', $name)) return ['status' => 'unsafe'];
        $root = $this->root()['path']; if ($root === null) return ['status' => 'missing'];
        $dir = $root.'/'.$directory; if (!is_dir($dir)) return ['status' => 'missing'];
        $candidate = $dir.'/'.$name; clearstatcache(true, $candidate);
        if (is_link($candidate)) return ['status' => 'unsafe'];
        $path = realpath($candidate); if (!$path || !is_file($path)) return ['status' => 'missing'];
        if (dirname($path) !== $dir) return ['status' => 'unsafe'];
        $bytes = @filesize($path); if (!is_int($bytes) || $bytes < 0) return ['status' => 'unreadable'];
        return ['status' => 'ok', 'bytes' => $bytes, 'readable' => is_readable($path), 'key' => $path];
    }
}
