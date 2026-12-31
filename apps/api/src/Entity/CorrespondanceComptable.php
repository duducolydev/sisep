<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\HorodatageTrait;
use App\Entity\Trait\IdentifiantsTrait;
use App\Repository\CorrespondanceComptableRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ligne du PTBA associée par le RSE à un code comptable que la table livrée
 * avec l'application (`App\Import\CodesComptables`) ne connaît pas (décision
 * du 31/12/2026). Même principe que cette table : un rattachement explicite,
 * jamais déduit d'une ressemblance de libellés.
 *
 * Une ligne par code. Elle se modifie, elle ne se supprime pas : le journal
 * garde l'état avant et après. Changer l'association ne déplace aucune
 * écriture déjà importée.
 *
 * Cible activité OU sous-activité, comme une dotation : contrainte
 * `chk_correspondance_cible` en base.
 */
#[ORM\Entity(repositoryClass: CorrespondanceComptableRepository::class)]
#[ORM\Table(name: 'correspondances_comptables')]
#[ORM\HasLifecycleCallbacks]
class CorrespondanceComptable
{
    use IdentifiantsTrait;
    use HorodatageTrait;

    #[ORM\Column(length: 5, unique: true)]
    private string $code;

    /** Libellé de la ligne tel que l'écrit la comptabilité : pour s'y retrouver, il ne sert pas au rattachement. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $libelleComptable = null;

    /**
     * La ligne choisie, en clair (« 1.2.2 — Enquête… »), au moment du choix.
     * Pour le journal : sans elle, changer d'association n'y laisserait que
     * deux identifiants. L'affichage, lui, lit toujours la cible.
     */
    #[ORM\Column(type: 'text')]
    private string $lignePtba;

    #[ORM\ManyToOne(targetEntity: Activite::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Activite $activite = null;

    #[ORM\ManyToOne(targetEntity: SousActivite::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?SousActivite $sousActivite = null;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Utilisateur $associePar;

    public function __construct(string $code, Activite|SousActivite $cible, ?string $libelleComptable, Utilisateur $associePar)
    {
        $this->initialiserUuid();
        $this->code = $code;
        $this->associer($cible, $libelleComptable, $associePar);
    }

    /** Sans libellé fourni, celui qui est connu est conservé. */
    public function associer(Activite|SousActivite $cible, ?string $libelleComptable, Utilisateur $associePar): void
    {
        $this->activite = $cible instanceof Activite ? $cible : null;
        $this->sousActivite = $cible instanceof SousActivite ? $cible : null;
        $this->lignePtba = $this->getActiviteParente()->getCode().' — '.$cible->getLibelle();
        $this->libelleComptable = $libelleComptable ?? $this->libelleComptable;
        $this->associePar = $associePar;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLibelleComptable(): ?string
    {
        return $this->libelleComptable;
    }

    public function getCible(): Activite|SousActivite
    {
        return $this->activite ?? $this->sousActivite;
    }

    public function getActiviteParente(): Activite
    {
        return $this->activite ?? $this->sousActivite->getActivite();
    }

    public function getAssociePar(): Utilisateur
    {
        return $this->associePar;
    }
}
