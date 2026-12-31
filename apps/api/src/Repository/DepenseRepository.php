<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Depense;
use App\Entity\Engagement;
use App\Enum\StatutEcriture;
use App\ValueObject\Montant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Depense>
 */
class DepenseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Depense::class);
    }

    /**
     * Dépenses en brouillon, les plus anciennes d'abord — l'écran « À
     * valider » du budget. La portée par structure suit l'activité de
     * l'engagement (filtre `portee_activite` sur les jointures).
     *
     * @return list<Depense>
     */
    public function brouillons(int $limite): array
    {
        /** @var list<Depense> $resultat */
        $resultat = $this->createQueryBuilder('d')
            ->join('d.engagement', 'e')
            ->leftJoin('e.activite', 'a_portee')
            ->leftJoin('e.sousActivite', 'l_portee')
            ->leftJoin('l_portee.activite', 'la_portee')
            ->andWhere('d.supprimeLe IS NULL')
            ->andWhere('d.statut = :statut')
            ->andWhere('a_portee.id IS NOT NULL OR la_portee.id IS NOT NULL')
            ->setParameter('statut', StatutEcriture::BROUILLON)
            ->orderBy('d.dateDepense', 'ASC')
            ->addOrderBy('d.id', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();

        return $resultat;
    }

    /**
     * Les mêmes que compterVivantes(), de la plus ancienne à la plus récente.
     *
     * @return list<Depense>
     */
    public function vivantes(Engagement $engagement): array
    {
        /** @var list<Depense> $depenses */
        $depenses = $this->createQueryBuilder('d')
            ->andWhere('d.engagement = :engagement')
            ->andWhere('d.statut <> :annule')
            ->andWhere('d.supprimeLe IS NULL')
            ->setParameter('engagement', $engagement)
            ->setParameter('annule', StatutEcriture::ANNULE)
            ->orderBy('d.dateDepense', 'ASC')
            ->addOrderBy('d.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $depenses;
    }

    /** Dépenses de l'engagement ni annulées ni supprimées : tant qu'il en porte, il ne s'annule pas. */
    public function compterVivantes(Engagement $engagement): int
    {
        return (int) $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->andWhere('d.engagement = :engagement')
            ->andWhere('d.statut <> :annule')
            ->andWhere('d.supprimeLe IS NULL')
            ->setParameter('engagement', $engagement)
            ->setParameter('annule', StatutEcriture::ANNULE)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Les mêmes sommes que sommeValidee(), pour tous les engagements d'un
     * coup : l'aperçu d'un import en demande une par ligne. Jamais pour une
     * validation, qui relit la sienne sous le verrou de l'engagement.
     *
     * @return array<int, int> engagement_id => total validé, en FCFA
     */
    public function sommesValidees(): array
    {
        /** @var list<array{engagement: int|string, total: int|string}> $lignes */
        $lignes = $this->createQueryBuilder('d')
            ->select('IDENTITY(d.engagement) AS engagement, SUM(d.montant) AS total')
            ->andWhere('d.statut = :statut')
            ->setParameter('statut', StatutEcriture::VALIDE)
            ->groupBy('d.engagement')
            ->getQuery()
            ->getArrayResult();

        $sommes = [];
        foreach ($lignes as $ligne) {
            $sommes[(int) $ligne['engagement']] = (int) $ligne['total'];
        }

        return $sommes;
    }

    /** Somme des dépenses déjà validées pour l'engagement (§ 5.1). */
    public function sommeValidee(Engagement $engagement): Montant
    {
        $total = $this->createQueryBuilder('d')
            ->select('COALESCE(SUM(d.montant), 0) AS total')
            ->andWhere('d.engagement = :engagement')
            ->andWhere('d.statut = :statut')
            ->setParameter('engagement', $engagement)
            ->setParameter('statut', StatutEcriture::VALIDE)
            ->getQuery()
            ->getSingleScalarResult();

        return Montant::fromFcfa((int) $total);
    }
}
