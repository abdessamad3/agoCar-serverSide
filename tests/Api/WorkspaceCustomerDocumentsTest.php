<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\ActivityLog;
use App\Entity\Client;
use App\Entity\ClientDocument;
use App\Service\PrivateCustomerDocumentStorage;
use App\Tests\Support\WorkspaceFixtures;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class WorkspaceCustomerDocumentsTest extends ApiTestCase
{
    use WorkspaceFixtures;
    private array $temporaryFiles = [];
    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";

    private function directory(): string { return dirname(__DIR__, 2).'/var/test-customer-documents'; }

    protected function tearDown(): void
    {
        $dir = $this->directory();
        if (is_dir($dir) && !is_link($dir)) {
            foreach (new \DirectoryIterator($dir) as $file) {
                if (!$file->isDot() && ($file->isFile() || $file->isLink())) unlink($file->getPathname());
            }
        }
        foreach ($this->temporaryFiles as $file) if (is_file($file)) unlink($file);
        parent::tearDown();
    }

    private function scope(array $roles = ['employee']): array
    {
        $company = $this->company('A'); $other = $this->company('B');
        $agency = $this->agency($company, 'A1'); $sibling = $this->agency($company, 'A2'); $foreign = $this->agency($other, 'B1');
        $user = $this->makeUser('documents@test.local', ['ROLE_USER'], $foreign);
        $member = $this->member($company, $user); $assignment = $this->assign($member, $agency, $roles);
        $client = $this->makeClientEntity('Local'); $client->setBureau($agency); $this->em->flush();
        $this->authenticate($this->token($user));
        $this->httpClient->setServerParameter('HTTP_X_COMPANY_ID', (string) $company->getId());
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $agency->getId());
        return compact('company', 'agency', 'sibling', 'foreign', 'user', 'member', 'assignment', 'client');
    }

    private function file(string $content = self::PDF, string $name = 'identity.pdf'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'kh-doc-'); $this->temporaryFiles[] = $path;
        file_put_contents($path, $content);
        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    private function upload(int $id, string $type = 'autre', ?UploadedFile $file = null): void
    {
        $this->httpClient->request('POST', '/api/client/'.$id.'/documents', ['documentType' => $type], ['file' => $file ?? $this->file()]);
    }

    private function body(): array { return json_decode($this->httpClient->getResponse()->getContent(), true); }
    private function downloadUrl(int $client, int $doc): string { return '/api/client/'.$client.'/documents/'.$doc.'/download'; }

    private function document(Client $client, string $type = 'autre'): ClientDocument
    {
        $name = self::getContainer()->get(PrivateCustomerDocumentStorage::class)->put($this->file(), 'pdf');
        $doc = (new ClientDocument())->setClient($client)->setDocumentType($type)->setOriginalName('seed.pdf')
            ->setDocumentName($name)->setUploadedAt(new \DateTimeImmutable());
        $this->em->persist($doc); $this->em->flush(); return $doc;
    }

    public function testUploadStoresPrivatelyAndDownloadNeedsAuthorizedRequest(): void
    {
        $s = $this->scope(); $this->upload($s['client']->getId(), 'cin'); $this->assertResponseStatusCodeSame(201);
        $data = $this->body(); $name = $this->db()->fetchOne('SELECT document_name FROM client_document WHERE id = ?', [$data['id']]);
        $this->assertFileExists($this->directory().'/'.$name);
        $this->assertFileDoesNotExist(dirname(__DIR__, 2).'/public/uploads/client-documents/'.$name);
        $this->assertStringStartsWith('/api/client/'.$s['client']->getId().'/documents/', $data['url']);
        $this->assertArrayNotHasKey('documentName', $data);
        $this->httpClient->request('GET', $data['url']); $this->assertResponseIsSuccessful();
        $response = $this->httpClient->getResponse(); $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame(self::PDF, file_get_contents($response->getFile()->getPathname()));
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment;', $response->headers->get('Content-Disposition'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame($s['agency']->getId(), (int) $this->db()->fetchOne("SELECT bureau_id FROM activity_log WHERE entity_type = 'ClientDocument'"));
        $this->httpClient->setServerParameter('HTTP_AUTHORIZATION', '');
        $this->httpClient->request('GET', $data['url']); $this->assertResponseStatusCodeSame(403);
    }

    public function testListDownloadUploadAndArchiveCannotReachForeignOrSiblingCustomers(): void
    {
        $s = $this->scope(['manager']);
        $records = [];
        foreach ([$s['foreign'], $s['sibling']] as $agency) {
            $client = $this->makeClientEntity('Private'); $client->setBureau($agency); $this->em->flush(); $doc = $this->document($client);
            $records[] = [$client->getId(), $doc->getId()];
        }
        foreach ($records as [$clientId, $docId]) {
            $this->httpClient->request('GET', '/api/client/'.$clientId.'/documents'); $this->assertResponseStatusCodeSame(404);
            $this->httpClient->request('GET', $this->downloadUrl($clientId, $docId)); $this->assertResponseStatusCodeSame(404);
            $this->upload($clientId); $this->assertResponseStatusCodeSame(404);
            $this->httpClient->request('DELETE', '/api/client/'.$clientId.'/documents/'.$docId); $this->assertResponseStatusCodeSame(404);
        }
        $this->assertSame(2, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM client_document'));
        $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM activity_log'));
    }

    public function testDocumentIdCannotBeUsedWithAnotherAuthorizedCustomer(): void
    {
        $s = $this->scope(['manager']); $doc = $this->document($s['client']);
        $other = $this->makeClientEntity('Other local'); $other->setBureau($s['agency']); $this->em->flush();
        $this->httpClient->request('GET', $this->downloadUrl($other->getId(), $doc->getId())); $this->assertResponseStatusCodeSame(404);
        $this->httpClient->request('DELETE', '/api/client/'.$other->getId().'/documents/'.$doc->getId()); $this->assertResponseStatusCodeSame(404);
    }

    public function testReplacementArchivesOldCardAndKeepsBothFiles(): void
    {
        $s = $this->scope(); $old = $this->document($s['client'], 'cin'); $oldName = $old->getDocumentName();
        $this->upload($s['client']->getId(), 'cin'); $this->assertResponseStatusCodeSame(201); $new = $this->body();
        $this->assertNotNull($this->db()->fetchOne('SELECT deleted_at FROM client_document WHERE id = ?', [$old->getId()]));
        $this->assertFileExists($this->directory().'/'.$oldName);
        $this->assertCount(2, glob($this->directory().'/*'));
        $this->httpClient->request('GET', '/api/client/'.$s['client']->getId().'/documents'); $this->assertResponseIsSuccessful();
        $this->assertSame([$new['id']], array_column($this->body(), 'id'));
        $this->httpClient->request('GET', $this->downloadUrl($s['client']->getId(), $old->getId())); $this->assertResponseStatusCodeSame(404);
    }

    public function testArchivePreservesFileAndRemovesNormalDownloadAccess(): void
    {
        $s = $this->scope(['manager']); $doc = $this->document($s['client']);
        $this->httpClient->request('DELETE', '/api/client/'.$s['client']->getId().'/documents/'.$doc->getId()); $this->assertResponseStatusCodeSame(204);
        $this->assertFileExists($this->directory().'/'.$doc->getDocumentName());
        $this->assertNotNull($this->db()->fetchOne('SELECT deleted_at FROM client_document WHERE id = ?', [$doc->getId()]));
        $this->assertSame('ARCHIVE', $this->db()->fetchOne("SELECT action FROM activity_log WHERE entity_type = 'ClientDocument'"));
        $this->httpClient->request('GET', $this->downloadUrl($s['client']->getId(), $doc->getId())); $this->assertResponseStatusCodeSame(404);
    }

    public function testFinancialAndCustomerViewPermissionsDoNotGrantDocumentAccess(): void
    {
        $s = $this->scope(['accountant']); $doc = $this->document($s['client']);
        $this->httpClient->request('GET', '/api/client/'.$s['client']->getId().'/documents'); $this->assertResponseStatusCodeSame(403);
        $this->httpClient->request('GET', $this->downloadUrl($s['client']->getId(), $doc->getId())); $this->assertResponseStatusCodeSame(403);
        $this->upload($s['client']->getId()); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['allowed_permissions' => json_encode(['customer.document_view'])], ['id' => $s['assignment']->getId()]);
        $this->httpClient->request('GET', $this->downloadUrl($s['client']->getId(), $doc->getId())); $this->assertResponseIsSuccessful();
        $this->upload($s['client']->getId()); $this->assertResponseStatusCodeSame(403);
    }

    public function testExplicitDenialWinsAndRevocationAffectsExistingDownloadUrl(): void
    {
        $s = $this->scope(['manager']); $doc = $this->document($s['client']); $url = $this->downloadUrl($s['client']->getId(), $doc->getId());
        $this->httpClient->request('GET', $url); $this->assertResponseIsSuccessful();
        $this->db()->update('company_membership', ['denied_permissions' => json_encode(['customer.document_view'])], ['id' => $s['member']->getId()]);
        $this->httpClient->request('GET', $url); $this->assertResponseStatusCodeSame(403);
        $this->db()->update('agency_membership', ['active' => 0], ['id' => $s['assignment']->getId()]);
        $this->upload($s['client']->getId()); $this->assertResponseStatusCodeSame(404);
    }

    public function testEmployeeCannotArchiveWithoutSeparatePermission(): void
    {
        $s = $this->scope(); $doc = $this->document($s['client']);
        $this->httpClient->request('DELETE', '/api/client/'.$s['client']->getId().'/documents/'.$doc->getId()); $this->assertResponseStatusCodeSame(403);
        $this->assertNull($this->db()->fetchOne('SELECT deleted_at FROM client_document WHERE id = ?', [$doc->getId()]));
    }

    public function testMissingHeaderAndForgedOwnershipFieldsCannotUpload(): void
    {
        $s = $this->scope();
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', ''); $this->upload($s['client']->getId()); $this->assertResponseStatusCodeSame(400);
        $this->httpClient->setServerParameter('HTTP_X_AGENCY_ID', (string) $s['agency']->getId());
        $this->httpClient->request('POST', '/api/client/'.$s['client']->getId().'/documents', ['clientId' => 99], ['file' => $this->file()]);
        $this->assertResponseStatusCodeSame(400); $this->assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM client_document'));
    }

    public function testInvalidUploadsCannotReplaceCurrentDocument(): void
    {
        $s = $this->scope(); $old = $this->document($s['client'], 'cin');
        foreach ([['', 'empty.pdf', 400], ['<?php echo 1;', 'photo.jpg', 415], ['<svg></svg>', 'picture.svg', 415],
            ["%PDF-1.4\n".str_repeat('x', 20 * 1024 * 1024), 'large.pdf', 413]] as [$content, $name, $status]) {
            $this->upload($s['client']->getId(), 'cin', $this->file($content, $name)); $this->assertResponseStatusCodeSame($status);
        }
        $this->upload($s['client']->getId(), 'invalid'); $this->assertResponseStatusCodeSame(400);
        $this->assertNull($this->db()->fetchOne('SELECT deleted_at FROM client_document WHERE id = ?', [$old->getId()]));
        $this->assertCount(1, glob($this->directory().'/*'));
    }

    public function testFailedActivityRestoresReplacedDocumentAndRemovesNewFile(): void
    {
        $s = $this->scope(); $old = $this->document($s['client'], 'cin');
        $this->em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void
            {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
                    if ($entity instanceof ActivityLog && $entity->getAction() === 'CREATE') throw new \RuntimeException('Activity unavailable');
                }
            }
        });
        $this->upload($s['client']->getId(), 'cin'); $this->assertResponseStatusCodeSame(500);
        $this->assertNull($this->db()->fetchOne('SELECT deleted_at FROM client_document WHERE id = ?', [$old->getId()]));
        $this->assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM client_document'));
        $this->assertCount(1, glob($this->directory().'/*')); $this->assertFileExists($this->directory().'/'.$old->getDocumentName());
        $this->assertSame(0,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }

    public function testMissingTraversalAndSymlinkTargetsNeverDownload(): void
    {
        $s = $this->scope(); $doc = $this->document($s['client']); $name = $doc->getDocumentName();
        $this->em->clear();
        foreach (['missing.pdf', '../../.env', 'link.pdf'] as $bad) {
            if ($bad === 'link.pdf') symlink($this->directory().'/'.$name, $this->directory().'/link.pdf');
            $this->db()->update('client_document', ['document_name' => $bad], ['id' => $doc->getId()]);
            $this->httpClient->request('GET', $this->downloadUrl($s['client']->getId(), $doc->getId())); $this->assertResponseStatusCodeSame(404);
        }
    }

    public function testMisleadingOriginalExtensionCannotControlDownloadTypeOrFilename(): void
    {
        $s = $this->scope(); $this->upload($s['client']->getId(), 'autre', $this->file(self::PDF, 'photo.php'));
        $this->assertResponseStatusCodeSame(201); $data = $this->body();
        $this->httpClient->request('GET', $data['url']); $this->assertResponseIsSuccessful();
        $headers = $this->httpClient->getResponse()->headers;
        $this->assertSame('application/pdf', $headers->get('Content-Type'));
        $this->assertStringContainsString('photo.pdf', $headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('.php', $headers->get('Content-Disposition'));
    }

    public function testStorageRejectsPublicConfigurationBeforeMovingAnUpload(): void
    {
        $public = dirname(__DIR__, 2).'/public';
        $storage = new PrivateCustomerDocumentStorage($public.'/unsafe-customer-test', $public);
        try {
            $storage->put($this->file(), 'pdf');
            $this->fail('Public customer storage was accepted.');
        } catch (\RuntimeException $failure) {
            $this->assertStringContainsString('outside the public', $failure->getMessage());
        }
        $this->assertDirectoryDoesNotExist($public.'/unsafe-customer-test');
    }

    public function testArchiveAuditFailureLeavesDocumentAvailableAndFileIntact(): void
    {
        $s = $this->scope(['manager']); $doc = $this->document($s['client']);
        $this->em->getEventManager()->addEventListener(['onFlush'], new class {
            public function onFlush(\Doctrine\ORM\Event\OnFlushEventArgs $event): void
            {
                foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
                    if ($entity instanceof ActivityLog) throw new \RuntimeException('Activity unavailable');
                }
            }
        });
        $this->httpClient->request('DELETE', '/api/client/'.$s['client']->getId().'/documents/'.$doc->getId()); $this->assertResponseStatusCodeSame(500);
        $this->assertNull($this->db()->fetchOne('SELECT deleted_at FROM client_document WHERE id = ?', [$doc->getId()]));
        $this->assertFileExists($this->directory().'/'.$doc->getDocumentName());
    }

    public function testOldStaticUrlDoesNotServePrivateFile(): void
    {
        $s = $this->scope(); $doc = $this->document($s['client']);
        $this->httpClient->request('GET', '/uploads/client-documents/'.$doc->getDocumentName()); $this->assertResponseStatusCodeSame(404);
    }

    public function testApprovedTwentyMbPdfDefaultAcceptsIdentityDocumentAboveTenMb(): void
    {
        $s=$this->scope();$content="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n".str_repeat('x',11*1048576);$this->upload($s['client']->getId(),'cin',$this->file($content,'large-identity-document.pdf'));$this->assertResponseIsSuccessful();$this->assertSame(1,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM client_document'));$this->assertCount(1,glob($this->directory().'/*'));
    }
    public function testNewPrivateFilesRetainImmutableByteEvidenceAfterCardReplacementAndArchive(): void
    {
        $s=$this->scope(['manager']);$id=$s['client']->getId();$this->upload($id,'cin');$this->assertResponseIsSuccessful();$this->upload($id,'cin');$this->assertResponseIsSuccessful();$doc=$this->body();
        $rows=$this->db()->fetchAllAssociative('SELECT company_id,bureau_id,category,byte_size,digest FROM stored_private_file ORDER BY id');$this->assertCount(2,$rows);
        foreach($rows as $r){$this->assertSame($s['company']->getId(),(int)$r['company_id']);$this->assertSame($s['agency']->getId(),(int)$r['bureau_id']);$this->assertSame('customer_documents',$r['category']);$this->assertSame(strlen(self::PDF),(int)$r['byte_size']);$this->assertSame(hash('sha256',self::PDF),$r['digest']);}
        $this->httpClient->request('DELETE','/api/client/'.$id.'/documents/'.$doc['id']);$this->assertResponseIsSuccessful();$this->assertSame(2,(int)$this->db()->fetchOne('SELECT COUNT(*) FROM stored_private_file'));
    }

}
