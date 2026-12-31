<?php

declare(strict_types=1);

namespace App\Alerte;

use App\Enum\MotifAlerteTrimestre;
use App\Repository\ParametreRepository;

/**
 * Détection des retards d'exécution budgétaire d'un trimestre (demande de
 * l'UGP du 31/12/2026). Deux motifs, ceux que l'UGP a nommés :
 *
 *  - **dépense faible** — la consommation du trimestre (dépensé du trimestre
 *    sur dotation du trimestre) accuse un écart trop grand sur la part écoulée
 *    du trimestre. Même forme que la vigilance du § 5.3, ramenée au trimestre :
 *    un seuil d'écart, pas un seuil absolu, pour que la même règle vaille à
 *    J-30 comme au dernier jour. À J-30 d'un trimestre de 92 jours, 67 % est
 *    écoulé : avec le seuil par défaut (−0,20), l'alerte part en dessous de
 *    47 % de consommation. Le dernier jour, en dessous de 80 %.
 *
 *  - **engagé non décaissé** — le trimestre se termine sur des engagements
 *    validés qui n'ont pas été payés. Mesuré en cumul depuis le début de
 *    l'exercice, pas sur le seul trimestre : un engagement de T1 encore
 *    impayé en T2 est précisément ce qu'il faut signaler. Réservé au dernier
 *    palier — « atteindre la fin du trimestre sans dépenser le montant
 *    engagé » ne se constate pas à J-30.
 *
 * Trois paramètres, éditables depuis /admin/parametres comme les seuils de
 * vigilance (P6) : les paliers d'envoi, le seuil d'écart et le plancher en
 * FCFA au-dessous duquel un reliquat ne mérite pas un courriel — sans lui,
 * trois droits de timbre impayés alerteraient une direction générale.
 *
 * Idempotence : aucune colonne nouvelle, aucune trace à maintenir. Les paliers
 * sont des jours restants exacts, comme pour les échéances de contrat, donc un
 * cron quotidien n'envoie qu'un courriel par palier et par trimestre.
 */
final class RetardsTrimestriels
{
    public const CODE_PALIERS = 'alertes.trimestre_jours';
    public const CODE_SEUIL_DEPENSE = 'alertes.trimestre_seuil_depense';
    public const CODE_RESTE_MINIMUM = 'alertes.trimestre_reste_minimum';

    public const DEFAUT_PALIERS = '30,7,0';
    public const DEFAUT_SEUIL_DEPENSE = -0.20;
    public const DEFAUT_RESTE_MINIMUM = 1000000;

    public function __construct(private readonly ParametreRepository $parametres)
    {
    }

    /**
     * Le trimestre en cours de l'exercice, ou null si la date n'est pas dans
     * l'exercice : la tâche tourne tous les jours, y compris quand l'exercice
     * ouvert est celui de l'an prochain ou de l'an dernier.
     */
    public function trimestreCourant(\DateTimeImmutable $maintenant, int $annee): ?FenetreTrimestre
    {
        if ((int) $maintenant->format('Y') !== $annee) {
            return null;
        }

        $numero = (int) ceil(((int) $maintenant->format('n')) / 3);
        $debut = new \DateTimeImmutable(\sprintf('%d-%02d-01', $annee, ($numero - 1) * 3 + 1), $maintenant->getTimezone());

        return new FenetreTrimestre($numero, $debut, $debut->modify('+3 months -1 day'), $maintenant);
    }

    /** Vrai le jour exact d'un palier configuré, faux les autres jours. */
    public function estPalier(FenetreTrimestre $fenetre): bool
    {
        return \in_array($fenetre->joursRestants, $this->paliers(), true);
    }

    public function dernierPalier(FenetreTrimestre $fenetre): bool
    {
        $paliers = $this->paliers();

        return [] !== $paliers && $fenetre->joursRestants === min($paliers);
    }

    /**
     * @param list<array<string, mixed>> $unites tels que les rend ExecutionTrimestrielleReader
     *
     * @return list<AlerteExecution> dans l'ordre du PTBA
     */
    public function detecter(array $unites, FenetreTrimestre $fenetre): array
    {
        $seuil = $this->parametres->valeurFlottante(self::CODE_SEUIL_DEPENSE, self::DEFAUT_SEUIL_DEPENSE);
        $plancher = max(0, $this->parametres->valeurEntiere(self::CODE_RESTE_MINIMUM, self::DEFAUT_RESTE_MINIMUM));
        $finDeTrimestre = $this->dernierPalier($fenetre);

        $alertes = [];
        foreach ($unites as $unite) {
            $dotation = (int) $unite['dotationTrimestre'];
            $depense = (int) $unite['depenseTrimestre'];
            $reste = max(0, (int) $unite['engageCumul'] - (int) $unite['depenseCumul']);

            $motifs = [];
            // Sans dotation trimestrielle, rien à comparer : une ligne non
            // dotée n'est pas en retard, elle n'est pas budgétée.
            if ($dotation > 0 && ($depense / $dotation) - $fenetre->partEcoulee < $seuil) {
                $motifs[] = MotifAlerteTrimestre::DEPENSE_FAIBLE;
            }
            if ($finDeTrimestre && $reste >= $plancher && $plancher > 0) {
                $motifs[] = MotifAlerteTrimestre::ENGAGE_NON_DECAISSE;
            }

            if ([] === $motifs) {
                continue;
            }

            $alertes[] = new AlerteExecution(
                (string) $unite['activiteCode'],
                (string) $unite['libelle'],
                null !== $unite['structureId'] ? (int) $unite['structureId'] : null,
                null !== $unite['structureSigle'] ? (string) $unite['structureSigle'] : null,
                null !== $unite['structureLibelle'] ? (string) $unite['structureLibelle'] : null,
                $dotation,
                $depense,
                $reste,
                $fenetre->partEcoulee,
                $motifs,
            );
        }

        return $alertes;
    }

    /**
     * Regroupement par sectoriel : chaque responsable d'activités ne reçoit
     * que ses propres lignes. Les unités sans structure responsable sont
     * rassemblées sous la clé 0 — elles ne partent qu'au pilotage, personne
     * d'autre n'étant en mesure d'y répondre.
     *
     * @param list<AlerteExecution> $alertes
     *
     * @return array<int, list<AlerteExecution>>
     */
    public function parSectoriel(array $alertes): array
    {
        $groupes = [];
        foreach ($alertes as $alerte) {
            $groupes[$alerte->structureId ?? 0][] = $alerte;
        }

        return $groupes;
    }

    /** @return list<int> */
    private function paliers(): array
    {
        $paliers = [];
        foreach (explode(',', $this->parametres->valeurTexte(self::CODE_PALIERS, self::DEFAUT_PALIERS)) as $morceau) {
            $morceau = trim($morceau);
            if ('' !== $morceau && ctype_digit($morceau)) {
                $paliers[] = (int) $morceau;
            }
        }

        return array_values(array_unique($paliers));
    }
}
