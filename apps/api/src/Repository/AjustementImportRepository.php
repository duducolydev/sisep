<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AjustementImport;
use App\Enum\ActionAjustement;
use App\Import\ChaineDeductions;
use App\Import\IdentiteLigneImport;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AjustementImport>
 */
class AjustementImportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AjustementImport::class);
    }

    public function pour(IdentiteLigneImport $ligne): ?AjustementImport
    {
        return $this->findOneBy(['empreinte' => $ligne->empreinte(), 'rang' => $ligne->rang]);
    }

    public function deductions(): ChaineDeductions
    {
        return new ChaineDeductions($this->findBy(['action' => ActionAjustement::DEDUIRE]));
    }
}
