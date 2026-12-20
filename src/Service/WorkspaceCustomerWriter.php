<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AgencyMembership;
use App\Entity\Client;
use App\Entity\Utilisateur;
use App\Security\Workspace\WorkspaceAccessResolver;
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Server-owned agency/creator, strict profile fields, atomic scoped activity history. */
final class WorkspaceCustomerWriter
{
    private const STRINGS = [
        'nom' => 100, 'prenom' => 100, 'email' => 180, 'cin' => 20, 'passeport' => 30,
        'permisConduite' => 50, 'nationalite' => 50, 'telephone' => 20, 'telephoneEtranger' => 30,
        'adresseMaroc' => 255, 'adresseEtranger' => 255, 'lieuNaissance' => 100,
        'permisDelivreA' => 100, 'passeportDelivreA' => 100, 'cinDelivreA' => 100,
    ];
    private const DATES = ['dateNaissance', 'permisDelivreLe', 'passeportDelivreLe', 'cinDelivreLe',
        'cinExpiration', 'passeportExpiration', 'permisExpiration'];
    private const IDENTITY = ['cin' => 'cin', 'passeport' => 'passeport', 'permisConduite' => 'permis_conduite'];

    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private ActivityLogService $activity) {}

    public function save(Utilisateur $user, Request $request, ?int $id = null): Client
    {
        $access = $this->context->selectedAgency($user, $request);
        $permission = $id === null ? 'customer.create' : 'customer.update';
        if (!$access->allows($permission)) throw new AccessDeniedHttpException('Customer writing permission is required.');
        $data = $this->validatedData($request, $id === null);
        try {
            return $this->em->wrapInTransaction(function () use ($access, $permission, $user, $data, $id): Client {
                // Provisioning also locks the target user before its agencies. Refresh
                // membership state under that same lock order before authorizing a write.
                $this->em->lock($user, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($user);
                $this->em->lock($access->bureau, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($access->bureau);
                $this->em->refresh($access->membership);
                $assignment = $this->em->getRepository(AgencyMembership::class)->findOneBy([
                    'membership' => $access->membership, 'bureau' => $access->bureau,
                ]);
                if ($assignment) $this->em->refresh($assignment);
                $current = $this->resolver->resolve($user, $access->membership->getCompany()->getId(), $access->bureau->getId());
                if (!$current->allows($permission)) throw new AccessDeniedHttpException('Customer writing permission is required.');
                $client = $id === null ? new Client() : $this->em->getRepository(Client::class)->findOneBy([
                    'id' => $id, 'bureau' => $current->bureau,
                ]);
                if (!$client) throw new NotFoundHttpException('Client introuvable');
                if ($id !== null) {
                    $this->em->lock($client, LockMode::PESSIMISTIC_WRITE); $this->em->refresh($client);
                    if ($client->getBureau()?->getId() !== $current->bureau->getId() || $client->getDeletedAt() !== null) {
                        throw new NotFoundHttpException('Client introuvable');
                    }
                }
                foreach (self::IDENTITY as $field => $column) {
                    if (($data[$field] ?? null) !== null && $this->em->getConnection()->fetchOne(
                        "SELECT id FROM client WHERE bureau_id = ? AND $column = ? AND id <> ? LIMIT 1",
                        [$current->bureau->getId(), $data[$field], $id ?? 0]
                    )) throw new ConflictHttpException('This identity is already used in the selected agency.');
                }
                $before = $this->snapshot($client);
                foreach ($data as $field => $value) $client->{'set'.ucfirst($field)}($value);
                if ($id !== null && $before === $this->snapshot($client)) return $client;
                if ($id === null) {
                    $client->setBureau($current->bureau)->setCreePar($user)->setCreeAu(new \DateTimeImmutable());
                    $this->em->persist($client);
                } else {
                    $client->setEditAu(new \DateTimeImmutable());
                }
                $this->em->flush();
                if ($id === null) $this->activity->logCreate('Client', $client->getId(), $this->snapshot($client), $current->bureau);
                else $this->activity->logUpdate('Client', $client->getId(), $before, $this->snapshot($client), $current->bureau);
                return $client;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('This identity is already used in the selected agency.');
        }
    }

    private function validatedData(Request $request, bool $creating): array
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if (!is_array($data) || !str_starts_with(ltrim($request->getContent()), '{')) throw new BadRequestHttpException('A JSON object is required.');
        if (array_diff(array_keys($data), array_merge(array_keys(self::STRINGS), self::DATES)) !== []) {
            throw new UnprocessableEntityHttpException('Unsupported customer fields.');
        }
        foreach ($data as $field => &$value) {
            if ($value !== null && !is_string($value)) throw new UnprocessableEntityHttpException('Customer fields must be strings or null.');
            $value = $value === null ? null : trim($value);
            if (isset(self::STRINGS[$field])) {
                if ($value !== null && mb_strlen($value) > self::STRINGS[$field]) throw new UnprocessableEntityHttpException('Customer field is too long.');
                if ($value === '') $value = null;
                if ($field === 'adresseMaroc') $value ??= '';
            } elseif ($value !== null && $value !== '') {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$date || $date->format('Y-m-d') !== $value) throw new UnprocessableEntityHttpException('Dates must be valid YYYY-MM-DD values.');
                $value = $date;
            } else $value = null;
        }
        unset($value);
        if (($creating || array_key_exists('nom', $data)) && ($data['nom'] ?? null) === null) {
            throw new UnprocessableEntityHttpException('A customer name is required.');
        }
        return $data;
    }

    private function snapshot(Client $client): array
    {
        $data = [];
        foreach (array_merge(array_keys(self::STRINGS), self::DATES) as $field) {
            $value = $client->{'get'.ucfirst($field)}();
            $data[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }
        return $data;
    }
}
