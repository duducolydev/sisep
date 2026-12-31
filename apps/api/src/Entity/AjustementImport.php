<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Trait\HorodatageTrait;
use App\Entity\Trait\IdentifiantsTrait;
use App\Enum\ActionAjustement;
use App\Import\IdentiteLigneImport;
use App\Repository\AjustementImportRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Décision du RSE sur une ligne d'un extrait de la comptabilité, prise depuis
 * la fenêtre d'import (décision du 31/12/2026). Le fichier, lui, ne change
 * pas : la comptabilité le renverra tel quel, enrichi des mois suivants. La
 * décision se rattache donc à la **ligne d'origine**, par son empreinte et son
 * rang parmi les lignes identiques, et se rejoue à chaque import.
 *
 * Un ajustement par ligne. Il se remplace ou se retire (`RETIRE`), il ne se
 * supprime pas : le journal garde l'état avant et après.
 */
#[ORM\Entity(repositoryClass: AjustementImportRepository::class)]
#[ORM\Table(name: 'ajustements_import')]
#[ORM\UniqueConstraint(name: 'uniq_ajustement_ligne', columns: ['empreinte', 'rang'])]
#[ORM\HasLifecycleCallbacks]
class AjustementImport
{
    use IdentifiantsTrait;
    use HorodatageTrait;

    #[ORM\Column(length: 40)]
    private string $empreinte;

    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $rang;

    /**
     * La ligne telle qu'elle est dans le fichier, en clair.
     *
     * @var array<string, string>
     */
    #[ORM\Column(type: 'json')]
    private array $origine;

    #[ORM\Column(length: 20, enumType: ActionAjustement::class)]
    private ActionAjustement $action;

    /** La décision en une phrase, pour l'aperçu et le journal. */
    #[ORM\Column(type: 'text')]
    private string $resume;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $motif = null;

    /**
     * Selon l'action : valeurs corrigées, ligne rapprochée, ou paiements
     * repris lors d'une déduction.
     *
     * @var array<string, mixed>
     */
    #[ORM\Column(type: 'json')]
    private array $valeurs = [];

    #[ORM\ManyToOne(targetEntity: Activite::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Activite $activite = null;

    #[ORM\ManyToOne(targetEntity: SousActivite::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?SousActivite $sousActivite = null;

    /** Déduction : l'engagement annulé, dont la ligne du fichier porte encore l'ancien montant. */
    #[ORM\ManyToOne(targetEntity: Engagement::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Engagement $engagementOrigine = null;

    /** Déduction : l'engagement ressaisi au montant réduit ; null s'il a été annulé en totalité. */
    #[ORM\ManyToOne(targetEntity: Engagement::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Engagement $engagementRemplacant = null;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Utilisateur $ajustePar;

    /** @param array<string, mixed> $valeurs */
    public function __construct(IdentiteLigneImport $ligne, ActionAjustement $action, string $resume, Utilisateur $ajustePar, array $valeurs = [])
    {
        $this->initialiserUuid();
        $this->empreinte = $ligne->empreinte();
        $this->rang = $ligne->rang;
        $this->origine = $ligne->champs;
        $this->decider($action, $resume, $ajustePar, $valeurs);
    }

    /**
     * Remplace la décision précédente, tout entière.
     *
     * @param array<string, mixed> $valeurs
     */
    public function decider(ActionAjustement $action, string $resume, Utilisateur $ajustePar, array $valeurs = []): void
    {
        $this->action = $action;
        $this->resume = $resume;
        $this->ajustePar = $ajustePar;
        $this->valeurs = $valeurs;
        $this->motif = null;
        $this->activite = null;
        $this->sousActivite = null;
        $this->engagementOrigine = null;
        $this->engagementRemplacant = null;
    }

    public function rattacherA(Activite|SousActivite $cible): void
    {
        $this->activite = $cible instanceof Activite ? $cible : null;
        $this->sousActivite = $cible instanceof SousActivite ? $cible : null;
    }

    public function deduire(Engagement $origine, ?Engagement $remplacant, string $motif): void
    {
        $this->engagementOrigine = $origine;
        $this->engagementRemplacant = $remplacant;
        $this->motif = $motif;
    }

    /** Clé de la ligne visée, comparable à IdentiteLigneImport::cle(). */
    public function cle(): string
    {
        return $this->empreinte.'|'.$this->rang;
    }

    public function getAction(): ActionAjustement
    {
        return $this->action;
    }

    public function getResume(): string
    {
        return $this->resume;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    /** @return array<string, mixed> */
    public function getValeurs(): array
    {
        return $this->valeurs;
    }

    /** @return array<string, string> */
    public function getOrigine(): array
    {
        return $this->origine;
    }

    /** La ligne du PTBA choisie à la place de celle du fichier, s'il y en a une. */
    public function getCible(): Activite|SousActivite|null
    {
        return $this->activite ?? $this->sousActivite;
    }

    public function getEngagementOrigine(): ?Engagement
    {
        return $this->engagementOrigine;
    }

    public function getEngagementRemplacant(): ?Engagement
    {
        return $this->engagementRemplacant;
    }

    public function getAjustePar(): Utilisateur
    {
        return $this->ajustePar;
    }
}
