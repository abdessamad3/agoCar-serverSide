<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\{Bureau, Company, StoredPrivateFile};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Internal write evidence, separate from public usage metadata and financial ledgers. */
final class StoredPrivateFileRegistry
{
    public function __construct(private EntityManagerInterface $em, private PrivateStoredFileMeter $meter) {}

    public function record(Company $company, Bureau $agency, string $category, string $name, int $actor, ?array $expected = null, string $origin = 'upload'): StoredPrivateFile
    {
        $db = $this->em->getConnection();
        if (!$db->isTransactionActive()) throw new \LogicException('Private-file registration requires the upload transaction.');
        if (!in_array($origin, ['upload','generated_display','backfill_saved_document_scope','backfill_current_registration'], true) || !in_array($category, ['customer_documents', 'expense_attachments', 'bank_documents', 'vehicle_images'], true)
            || $company->getId() === null || $agency->getId() === null || $actor < 1
            || (int)$db->fetchOne('SELECT company_id FROM bureau WHERE id=?', [$agency->getId()]) !== $company->getId()) {
            throw new ConflictHttpException('Private-file ownership requires reconciliation.');
        }
        $this->meter->reset(); $file = $this->meter->inspect($category, $name);
        if ($file['status'] !== 'ok' || !$file['readable'] || $file['bytes'] < 1) throw new ConflictHttpException('Stored private-file bytes cannot be verified.');
        $digest = @hash_file('sha256', $file['key']); $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['key']);
        if (!is_string($digest) || !is_string($mime) || !in_array($mime, ['application/pdf','image/jpeg','image/png','image/webp','image/heic','image/heif'], true)) throw new ConflictHttpException('Stored private-file content requires reconciliation.');
        if ($expected !== null && (($expected['size'] ?? null) !== $file['bytes'] || ($expected['digest'] ?? null) !== $digest || ($expected['mime'] ?? null) !== $mime)) throw new ConflictHttpException('Stored private-file content changed during upload.');
        $existing = $this->em->getRepository(StoredPrivateFile::class)->findOneBy(['category' => $category, 'storedName' => $name]);
        if ($existing) {
            $data = $existing->data();
            if ($data['companyId'] !== $company->getId() || $data['agencyId'] !== $agency->getId() || $data['bytes'] !== $file['bytes'] || $data['digest'] !== $digest || $data['mime'] !== $mime) throw new ConflictHttpException('Private-file key already has different immutable ownership or bytes.');
            return $existing;
        }
        $entry = new StoredPrivateFile($company, $agency, $category, $name, $file['bytes'], $digest, $mime, $actor, $origin);
        $this->em->persist($entry); return $entry;
    }
}
