<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** One-way platform cutover; no public reset operation exists. */
#[ORM\Entity(readOnly: true)]
class WorkspaceModeState
{
    #[ORM\Id, ORM\Column]
    private int $id = 1;

    #[ORM\Column(options: ['default' => false])]
    private bool $enabled = false;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $activatedAt = null;
}
