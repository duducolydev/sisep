<?php

declare(strict_types=1);

namespace App\Import;

/**
 * Verdict sur une ligne du fichier : ce qu'elle deviendra (création, mise à
 * jour), pourquoi elle est écartée (doublon, déjà présente, neutralisée,
 * erreur), et de quoi l'appliquer si elle est retenue.
 */
final class LigneImport
{
    public const CREATION = 'creation';
    public const MISE_A_JOUR = 'mise_a_jour';
    public const EXISTANTE = 'existante';
    public const DOUBLON = 'doublon';
    /**
     * Deux lignes du fichier s'annulent (un engagement et son annulation
     * comptable) : aucune des deux n'est importée. Écartée sans être une
     * erreur — le fichier est juste, c'est son solde qui est nul.
     */
    public const NEUTRALISEE = 'neutralisee';
    /** Rien à enregistrer sur cette ligne, et le RSE l'a écartée pour de bon. */
    public const ECARTEE = 'ecartee';
    public const ERREUR = 'erreur';

    /** Causes d'erreur que la fenêtre d'import regroupe : ce qui se corrige de la même façon. */
    public const CAUSE_CODE_INCONNU = 'code_inconnu';
    public const CAUSE_NEGATIF_ISOLE = 'negatif_isole';
    public const CAUSE_MONTANT_NUL = 'montant_nul';
    public const CAUSE_AUTRE = 'autre';

    /**
     * @param list<string>              $messages
     * @param \Closure|null             $application écriture à exécuter si l'import est confirmé
     * @param string|null               $cause       une des CAUSE_*, sur une ligne en erreur
     * @param int|null                  $montant     montant de l'engagement, signe compris
     * @param string|null               $code        code comptable, s'il peut s'associer à une ligne depuis la fenêtre d'import
     * @param array<string, mixed>|null $ajustement  ce que la fenêtre d'import peut décider pour cette ligne, et ce qui l'a déjà été
     * @param string|null               $objet       objet de l'opération dans le fichier : ce qui distingue deux lignes d'un même code
     */
    public function __construct(
        public readonly int $ligne,
        public readonly string $libelle,
        public readonly string $statut,
        public readonly array $messages = [],
        public readonly ?\Closure $application = null,
        public readonly ?string $cause = null,
        public readonly ?int $exercice = null,
        public readonly ?int $montant = null,
        public readonly ?string $code = null,
        public readonly ?string $libelleComptable = null,
        public readonly ?array $ajustement = null,
        public readonly ?string $objet = null,
    ) {
    }

    /** @param list<string> $messages */
    public static function erreur(int $ligne, string $libelle, array $messages, string $cause = self::CAUSE_AUTRE): self
    {
        return new self($ligne, $libelle, self::ERREUR, $messages, null, $cause);
    }

    /** La même ligne, avec de quoi la filtrer et la regrouper à l'écran. */
    public function situer(?int $exercice, ?int $montant, ?string $code, ?string $libelleComptable, ?string $objet): self
    {
        return new self($this->ligne, $this->libelle, $this->statut, $this->messages, $this->application, $this->cause, $exercice, $montant, $code, $libelleComptable, $this->ajustement, $objet);
    }

    /**
     * La même ligne, avec ses messages complétés et les ajustements possibles.
     *
     * @param list<string>              $messages
     * @param array<string, mixed>|null $ajustement
     */
    public function completer(array $messages, ?array $ajustement): self
    {
        return new self($this->ligne, $this->libelle, $this->statut, [...$this->messages, ...$messages], $this->application, $this->cause, $this->exercice, $this->montant, $this->code, $this->libelleComptable, $ajustement, $this->objet);
    }

    /** Écartée ou retenue, la ligne demande un coup d'œil (plafond dépassé, date hors exercice, annulation douteuse). */
    public function demandeAttention(): bool
    {
        return self::ERREUR !== $this->statut
            && [] !== array_filter($this->messages, static fn (string $m): bool => str_contains($m, 'Attention :'));
    }

    public function estRetenue(): bool
    {
        return \in_array($this->statut, [self::CREATION, self::MISE_A_JOUR], true);
    }

    /** @return array<string, mixed> */
    public function versTableau(): array
    {
        return [
            'ligne' => $this->ligne,
            'libelle' => $this->libelle,
            'statut' => $this->statut,
            'messages' => $this->messages,
            'cause' => $this->cause,
            'attention' => $this->demandeAttention(),
            'exercice' => $this->exercice,
            'montant' => $this->montant,
            'code' => $this->code,
            'libelleComptable' => $this->libelleComptable,
            'objet' => $this->objet,
            'ajustement' => $this->ajustement,
        ];
    }
}
