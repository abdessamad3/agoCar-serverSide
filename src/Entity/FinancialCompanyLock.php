<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

/** Transaction mutex only, not a balance or an authorization grant. */
#[ORM\Entity(readOnly: true)]
class FinancialCompanyLock
{
    #[ORM\Id, ORM\Column] private int $companyId;
}
