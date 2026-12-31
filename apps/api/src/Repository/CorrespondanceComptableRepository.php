<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CorrespondanceComptable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CorrespondanceComptable>
 */
class CorrespondanceComptableRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CorrespondanceComptable::class);
    }

    /** @return array<int|string, CorrespondanceComptable> code => correspondance (PHP range « 12211 » en entier) */
    public function parCode(): array
    {
        $parCode = [];
        foreach ($this->findBy([], ['code' => 'ASC']) as $correspondance) {
            $parCode[$correspondance->getCode()] = $correspondance;
        }

        return $parCode;
    }
}
