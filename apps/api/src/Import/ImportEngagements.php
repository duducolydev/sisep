<?php

declare(strict_types=1);

namespace App\Import;

use App\Budget\ControleDateExercice;
use App\Budget\EngagementValidationService;
use App\Classeur\Normalisation;
use App\Entity\Activite;
use App\Entity\Dotation;
use App\Entity\Engagement;
use App\Entity\Exercice;
use App\Entity\SousActivite;
use App\Entity\Utilisateur;
use App\Enum\NatureEngagement;
use App\Enum\StatutEcriture;
use App\Repository\DotationRepository;
use App\Repository\EngagementRepository;
use App\Repository\ExerciceRepository;
use App\ValueObject\Montant;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Import des engagements depuis un extrait de la comptabilité ou un
 * tableau de suivi (demande de l'UGP, octobre 2026).
 *
 * Le modèle suit l'extrait réel de la comptabilité de l'ANSD
 * (« Engagements de jan. 2024 à oct. 2026 ») : la ligne budgétaire se
 * désigne par son **code comptable à cinq chiffres** (colonne « Code »),
 * rapproché du PTBA par `CodesComptables` ; à défaut de code, par la valeur
 * « code de l'activité — libellé de la ligne » de la liste déroulante. Un
 * code absent de la table est refusé et listé : rien ne tombe sur une ligne
 * approchante.
 *
 * La référence de marché est **facultative** — l'extrait de la comptabilité
 * n'en porte aucune. Sans elle, une ligne est identifiée par son empreinte
 * (ligne budgétaire, exercice, date, nature, montant, libellé de
 * l'opération) et par son rang parmi les lignes identiques : réimporter le
 * même fichier n'ajoute rien, et trois « droits d'enregistrement » de 200
 * FCFA le même jour restent trois engagements.
 *
 * Les montants négatifs de l'extrait (annulations de charge, régularisations,
 * pénalités) ne peuvent pas être des engagements : un montant FCFA n'est pas
 * signé. Ils sont **appariés** à la ligne positive qu'ils effacent (même
 * ligne budgétaire, même exercice, même montant) et les deux sont écartées —
 * c'est la lecture comptable du fichier. Un négatif sans contrepartie est
 * refusé plutôt que deviné.
 *
 * Statut à l'arrivée : brouillon, au nom de la personne qui importe, à
 * valider ensuite (§ 7.2) — **sauf** pour qui détient
 * `budget.validation_directe` (le RSE, décision du 28/10/2026) : ses
 * engagements sont validés dès l'import, plafond contrôlé sous le verrou de
 * la dotation, comme à la saisie. Au-delà du plafond, ou sans dotation
 * notifiée, la ligne reste en brouillon avec un avertissement : l'import ne
 * crée jamais d'engagement validé au-delà de sa dotation, et ne refuse pas
 * pour autant une écriture que la comptabilité a bel et bien passée.
 *
 * Un engagement déjà présent n'est pas modifié par un nouvel import — il se
 * corrige ou s'annule dans SISEP, où chaque changement est journalisé.
 */
final class ImportEngagements implements DefinitionImport, ModeleFideleAuSource
{
    /**
     * Verrous posés sur les dotations pendant l'application d'un import, et
     * total validé courant sous chacun. Remis à zéro à chaque analyse.
     *
     * @var array<int, array{0: Dotation, 1: Montant}>
     */
    private array $verrous = [];

    public function __construct(
        private readonly ReferentielsImport $referentiels,
        private readonly ExerciceRepository $exercices,
        private readonly DotationRepository $dotations,
        private readonly EngagementRepository $engagements,
        private readonly EngagementValidationService $validation,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    public function type(): string
    {
        return 'engagements';
    }

    public function titre(): string
    {
        return 'Engagements';
    }

    public function permission(): string
    {
        return 'budget.engagement.saisir';
    }

    public function fichierSource(): string
    {
        return 'SISEP - Engagements de jan. 2024 à oct. 2026.xlsx (extrait de la comptabilité de l\'ANSD)';
    }

    public function colonnes(): array
    {
        return [
            // Les trois premières colonnes reprennent l'extrait de la
            // comptabilité tel quel, pour qu'il se colle dans le modèle sans
            // remaniement. Elles ne servent à rien d'autre : le code suffit à
            // situer la ligne, et le PTBA fait foi sur le rattachement.
            new ColonneImport('composante', 'Composante', false, 'Repris du classeur de la comptabilité, pour information : le rattachement se lit sur le code.', "1 - Soutenir l'harmonisation et la production de statistiques", largeur: 30),
            new ColonneImport('sousComposante', 'Sous-composante', false, 'Repris du classeur de la comptabilité, pour information.', '12 - Statistiques démographiques et socio-économiques', largeur: 30),
            new ColonneImport('activiteComptable', 'Activité', false, 'Reprise du classeur de la comptabilité, pour information.', '121 - Recensements de la population', ['Activité comptable'], largeur: 30),
            new ColonneImport('code', 'Code', false, 'Code comptable à cinq chiffres de la ligne (colonne « Code » de l\'extrait). Il suffit à rattacher l\'engagement : la colonne « Ligne » n\'est alors lue que pour départager deux lignes d\'un même code.', '41116', ['Code comptable', 'Code budgétaire', 'Code opération'], largeur: 10),
            new ColonneImport('ligne', 'Ligne', true, 'Sans code comptable : activité du PTBA et sa ligne, telles que dans la liste (code, puis libellé de la ligne). Le code seul suffit pour une activité sans ligne. Avec un code comptable : le libellé de la ligne tel que l\'écrit la comptabilité.', '3.1.2 — Ressources Numériques pour le SSN (RNSSN)', ['Ligne budgétaire', 'Ligne PTBA', 'Activité PTBA', 'Code activité'], 'lignesBudgetaires', largeur: 48),
            // « Oppération » : la coquille de l'extrait est reprise telle
            // quelle, pour que le modèle et la source se superposent sans
            // qu'on ait à les comparer colonne par colonne. L'orthographe
            // correcte reste reconnue à la lecture. Sans cette colonne,
            // l'objet de chaque écriture — la seule chose qui la décrit,
            // faute de référence de marché — serait perdu à l'import.
            new ColonneImport('observations', 'Oppération', false, 'Objet de l\'engagement, tel qu\'il figure au journal de la comptabilité.', 'Acquisition de 20 tablettes', ['Opération', 'Objet', 'Libellé', 'Commentaire', 'Observations'], largeur: 48),
            new ColonneImport('dateOperation', 'Date de l\'oppération', false, 'JJ/MM/AAAA. Utilisée comme date d\'engagement si celle-ci est vide.', '15/03/2026', ['Date de l\'opération'], date: true, largeur: 14),
            new ColonneImport('exercice', 'Exercice', false, 'Année budgétaire. À défaut, celle de la date d\'engagement.', '2026', ['Année'], largeur: 10),
            new ColonneImport('nature', 'Nature', true, 'Nature de l\'engagement, telle que dans la liste.', 'Fournitures', ['Nature de la dépense', 'Type'], 'natures', largeur: 30),
            new ColonneImport('montant', 'Montant (FCFA)', true, 'Montant en FCFA, sans décimales. Un montant négatif efface la ligne positive de même code, même exercice et même montant : les deux sont alors écartées.', '12500000', ['Montant', 'Montant engagé'], largeur: 16),
            new ColonneImport('date', 'Date d\'engagement', true, 'JJ/MM/AAAA.', '15/03/2026', ['Date', 'Date engagement'], date: true, largeur: 14),
            new ColonneImport('reference', 'Engagement : Référence marché (optionnel)', false, 'N° d\'engagement, de bon de commande ou de marché — unique dans l\'exercice, s\'il existe. Les dépenses s\'y rattachent par cette référence ; sans elle, elles se saisissent depuis l\'engagement.', 'BC-2026-014', ['Référence', 'Référence marché', 'N° engagement', 'Numéro', 'Référence engagement', 'N° marché'], largeur: 32),
        ];
    }

    public function listes(): array
    {
        return [
            'lignesBudgetaires' => $this->referentiels->lignesBudgetaires(),
            'natures' => ReferentielsImport::naturesEngagement(),
        ];
    }

    public function analyser(array $lignes, bool $miseAJour): array
    {
        $this->verrous = [];

        $utilisateur = $this->security->getUser();
        if (!$utilisateur instanceof Utilisateur) {
            throw new AccessDeniedException();
        }
        $validationDirecte = $this->validation->valideDirectement($utilisateur);

        [$existantsParReference, $existantsParEmpreinte] = $this->indexerExistants();
        $neutralisees = AnnulationsComptables::apparier($lignes);

        $vuesReference = [];
        $vuesEmpreinte = [];
        /** @var array<string, int> $cumuls montant des lignes du fichier, par cible et exercice */
        $cumuls = [];
        $verdicts = [];

        foreach ($lignes as $numero => $v) {
            $erreurs = [];
            $reference = LecteurFichierImport::texte($v['reference'] ?? null);
            $libelleLigne = LecteurFichierImport::texte($v['ligne'] ?? null);
            $code = LecteurFichierImport::texte($v['code'] ?? null);
            $montantBrut = AnnulationsComptables::montantSigne($v['montant'] ?? null);
            $libelle = $this->libelleLigne($numero, $reference, $libelleLigne, $montantBrut);

            if (isset($neutralisees[$numero])) {
                $verdicts[] = new LigneImport($numero, $libelle, LigneImport::NEUTRALISEE, [$neutralisees[$numero]]);

                continue;
            }

            if (null !== $reference && mb_strlen($reference) > 80) {
                $erreurs[] = 'La référence tient en 80 caractères au plus.';
            }
            if (null === ($v['montant'] ?? null) || '' === $v['montant']) {
                $erreurs[] = 'Le montant est requis.';
            }
            if (null !== $montantBrut && $montantBrut < 0) {
                // Appariée, la ligne n'arrive pas ici : celle-ci est un
                // négatif orphelin.
                $montant = null;
                $erreurs[] = 'Montant négatif sans ligne positive correspondante (même code, même exercice, même montant) : annulez l\'écriture concernée dans SISEP plutôt que d\'importer son contraire.';
            } else {
                $montant = ReferentielsImport::montant($v['montant'] ?? null, 'Montant', $erreurs);
            }

            $cible = $this->cible($code, $libelleLigne, $erreurs);
            $nature = ReferentielsImport::natureEngagement(LecteurFichierImport::texte($v['nature'] ?? null), $erreurs);
            if (null === LecteurFichierImport::texte($v['nature'] ?? null)) {
                $erreurs[] = 'La nature est requise.';
            }
            $date = ReferentielsImport::date($v['date'] ?? null, 'Date d\'engagement', $erreurs)
                ?? ReferentielsImport::date($v['dateOperation'] ?? null, 'Date de l\'opération', $erreurs);
            if (null === $date && [] === array_filter($erreurs, static fn (string $e) => str_starts_with($e, 'Date'))) {
                $erreurs[] = 'La date d\'engagement est requise.';
            }
            $annee = ReferentielsImport::entier($v['exercice'] ?? null, 'Exercice', $erreurs, 2000, 2100) ?? ($date ? (int) $date->format('Y') : null);

            $exercice = null;
            if (null !== $cible && null !== $annee) {
                $exercice = $this->exercice($cible, $annee, $erreurs);
            }
            if (null !== $exercice && null !== $date) {
                $motifDate = ControleDateExercice::motif($exercice, $date, 'La date d\'engagement');
                if (null !== $motifDate) {
                    $erreurs[] = $motifDate;
                }
            }
            if (null !== $cible && !$this->security->isGranted('budget.engagement.saisir', $cible)) {
                $erreurs[] = 'Cette ligne budgétaire est hors de votre périmètre de saisie.';
            }

            if ([] !== $erreurs || null === $cible || null === $exercice || null === $nature || null === $montant || null === $date) {
                $verdicts[] = LigneImport::erreur($numero, $libelle, $erreurs);

                continue;
            }

            $observations = LecteurFichierImport::texte($v['observations'] ?? null);

            if (null !== $reference) {
                $cle = $this->cleReference($exercice, $reference);
                if (isset($vuesReference[$cle])) {
                    $verdicts[] = new LigneImport($numero, $libelle, LigneImport::DOUBLON, [\sprintf('Même référence qu\'à la ligne %d pour l\'exercice %d : ligne ignorée.', $vuesReference[$cle], $exercice->getAnnee())]);

                    continue;
                }
                $vuesReference[$cle] = $numero;

                $existant = $existantsParReference[$cle] ?? null;
                if (null !== $existant) {
                    $verdicts[] = new LigneImport($numero, $libelle, LigneImport::EXISTANTE, [\sprintf(
                        'Engagement déjà enregistré (%s, %s) : ligne ignorée. Il se corrige ou s\'annule dans SISEP.',
                        $existant->getStatut()->value,
                        $existant->getMontant()->formater(),
                    )]);

                    continue;
                }
            } else {
                // Sans référence, l'identité est l'empreinte de la ligne, et
                // son rang parmi les lignes identiques : un extrait porte de
                // vrais doublons (trois droits de timbre de 200 FCFA le même
                // jour), qui sont trois engagements et non un.
                $cle = $this->cleEmpreinte($cible, $exercice, $date, $nature, $montant, $observations);
                $rang = $vuesEmpreinte[$cle] = ($vuesEmpreinte[$cle] ?? 0) + 1;
                $dejaEnBase = $existantsParEmpreinte[$cle] ?? 0;
                if ($rang <= $dejaEnBase) {
                    $verdicts[] = new LigneImport($numero, $libelle, LigneImport::EXISTANTE, [\sprintf(
                        'Engagement déjà enregistré (même ligne, date, nature, montant et objet%s) : ligne ignorée.',
                        $dejaEnBase > 1 ? \sprintf(', %d fois', $dejaEnBase) : '',
                    )]);

                    continue;
                }
            }

            $messages = [];
            $validable = $this->annoncerPlafond($cible, $exercice, $montant, $cumuls, $messages);
            $valider = $validationDirecte && $validable;
            $messages = [
                $valider
                    ? 'Créé et validé : vous validez vos propres écritures (budget.validation_directe).'
                    : 'Créé en brouillon : à valider dans « Écritures à valider » (page Budget).',
                ...$messages,
            ];

            $application = function () use ($cible, $exercice, $nature, $montant, $date, $reference, $observations, $utilisateur, $validationDirecte): void {
                $engagement = new Engagement($cible, $exercice, $nature, Montant::fromFcfa($montant), $date, $utilisateur);
                $engagement->setReferenceMarche($reference);
                $engagement->setObservations($observations);
                $this->em->persist($engagement);

                if ($validationDirecte) {
                    $this->validerSousVerrou($engagement, $utilisateur);
                }
            };
            $verdicts[] = new LigneImport($numero, $libelle, LigneImport::CREATION, $messages, $application);
        }

        return $verdicts;
    }

    /**
     * Engagements déjà en base, indexés par référence et par empreinte. Un
     * engagement annulé libère sa place : corriger une écriture, c'est
     * l'annuler puis la saisir ou l'importer de nouveau.
     *
     * @return array{0: array<string, Engagement>, 1: array<string, int>}
     */
    private function indexerExistants(): array
    {
        $parReference = [];
        $parEmpreinte = [];
        foreach ($this->engagements->findBy(['supprimeLe' => null]) as $engagement) {
            if (StatutEcriture::ANNULE === $engagement->getStatut()) {
                continue;
            }
            if (null !== $engagement->getReferenceMarche()) {
                $parReference[$this->cleReference($engagement->getExercice(), $engagement->getReferenceMarche())] = $engagement;

                continue;
            }
            $cle = $this->cleEmpreinte(
                $engagement->getCible(),
                $engagement->getExercice(),
                $engagement->getDateEngagement(),
                $engagement->getNature(),
                $engagement->getMontant()->versFcfa(),
                $engagement->getObservations(),
            );
            $parEmpreinte[$cle] = ($parEmpreinte[$cle] ?? 0) + 1;
        }

        return [$parReference, $parEmpreinte];
    }

    /**
     * La ligne budgétaire visée : par le code comptable quand il est donné,
     * sinon par la valeur « code — libellé » de la liste du modèle.
     *
     * @param list<string> $erreurs
     */
    private function cible(?string $code, ?string $libelleLigne, array &$erreurs): Activite|SousActivite|null
    {
        if (null !== $code) {
            $valeur = CodesComptables::ligneBudgetaire($code, $libelleLigne);
            if (null === $valeur) {
                $erreurs[] = \sprintf(
                    'Code comptable « %s »%s sans ligne budgétaire connue dans SISEP : complétez la table de correspondance, ou créez la ligne au PTBA.',
                    $code,
                    null !== $libelleLigne ? \sprintf(' (« %s »)', $libelleLigne) : '',
                );

                return null;
            }

            return $this->referentiels->cibleBudgetaire($valeur, $erreurs);
        }

        if (null === $libelleLigne) {
            $erreurs[] = 'La ligne budgétaire est requise : indiquez le code comptable, ou choisissez la ligne dans la liste.';

            return null;
        }

        return $this->referentiels->cibleBudgetaire($libelleLigne, $erreurs);
    }

    /**
     * Annonce, à l'aperçu, ce que la validation dira du plafond : la ligne
     * doit avoir une dotation sur l'exercice, et le total engagé ne doit pas
     * la dépasser. Renvoie faux quand l'engagement ne pourra pas être validé
     * — il entre quand même, en brouillon, pour que l'extrait de la
     * comptabilité ne soit pas amputé des lignes qui débordent. Le contrôle
     * qui compte reste celui de la validation, sous verrou.
     *
     * @param array<string, int> $cumuls
     * @param list<string>       $messages
     */
    private function annoncerPlafond(Activite|SousActivite $cible, Exercice $exercice, int $montant, array &$cumuls, array &$messages): bool
    {
        $dotation = $this->dotations->trouverPourCibleExercice($cible, $exercice);
        if (null === $dotation) {
            $messages[] = \sprintf('Attention : aucune dotation notifiée pour cette ligne en %d — l\'engagement restera en brouillon tant qu\'elle n\'est pas notifiée.', $exercice->getAnnee());

            return false;
        }

        $cleCible = ($cible instanceof Activite ? 'a' : 'l').$cible->getId().'|'.$exercice->getId();
        $cumuls[$cleCible] = ($cumuls[$cleCible] ?? 0) + $montant;
        $total = $this->engagements->sommeValidee($cible, $exercice)->ajouter(Montant::fromFcfa($cumuls[$cleCible]));
        if ($total->estSuperieurA($dotation->getMontant())) {
            $messages[] = \sprintf(
                'Attention : avec les engagements déjà validés et ceux du fichier, la ligne atteindrait %s pour une dotation de %s — au-delà, l\'engagement reste en brouillon.',
                $total->formater(),
                $dotation->getMontant()->formater(),
            );

            return false;
        }

        return true;
    }

    /**
     * Validation d'un engagement importé par qui valide ses propres
     * écritures. Le verrou sur la dotation est la première instruction qui
     * la touche dans la transaction de l'import (§ 5.1) ; le total validé y
     * est relevé une fois, puis tenu à jour ligne après ligne. Au-delà du
     * plafond, l'engagement reste en brouillon : lever une exception ici
     * annulerait le fichier entier.
     */
    private function validerSousVerrou(Engagement $engagement, Utilisateur $auteur): void
    {
        $dotation = $this->dotations->trouverPourCibleExercice($engagement->getCible(), $engagement->getExercice());
        if (null === $dotation) {
            return;
        }

        $cle = (int) $dotation->getId();
        if (!isset($this->verrous[$cle])) {
            $this->em->refresh($dotation, LockMode::PESSIMISTIC_WRITE);
            $this->verrous[$cle] = [$dotation, $this->engagements->sommeValidee($engagement->getCible(), $engagement->getExercice())];
        }

        [$verrouillee, $total] = $this->verrous[$cle];
        $nouveau = $total->ajouter($engagement->getMontant());
        if ($nouveau->estSuperieurA($verrouillee->getMontant())) {
            return;
        }

        $engagement->valider($auteur);
        $this->verrous[$cle] = [$verrouillee, $nouveau];
    }

    /** @param list<string> $erreurs */
    private function exercice(Activite|SousActivite $cible, int $annee, array &$erreurs): ?Exercice
    {
        $activite = $cible instanceof Activite ? $cible : $cible->getActivite();
        $exercice = $this->exercices->trouverParAnnee($activite->getSousComposante()->getComposante()->getProjet(), $annee);
        if (null === $exercice) {
            $erreurs[] = \sprintf('Exercice %d inconnu dans SISEP.', $annee);

            return null;
        }
        if (!$exercice->estOuvert()) {
            $erreurs[] = \sprintf('L\'exercice %d est clôturé : aucune écriture budgétaire n\'est plus acceptée.', $annee);

            return null;
        }

        return $exercice;
    }

    private function libelleLigne(int $numero, ?string $reference, ?string $ligne, ?int $montant): string
    {
        $debut = $reference ?? $ligne ?? \sprintf('Ligne %d', $numero);

        return trim(mb_substr($debut, 0, 80).(null !== $montant ? ' — '.Montant::fromFcfa(abs($montant))->formater() : ''));
    }

    private function cleReference(Exercice $exercice, string $reference): string
    {
        return $exercice->getId().'|'.Normalisation::cle($reference);
    }

    private function cleEmpreinte(Activite|SousActivite $cible, Exercice $exercice, \DateTimeImmutable $date, NatureEngagement $nature, int $montant, ?string $observations): string
    {
        return implode('|', [
            $cible instanceof Activite ? 'a'.$cible->getId() : 'l'.$cible->getId(),
            $exercice->getId(),
            $date->format('Y-m-d'),
            $nature->value,
            $montant,
            Normalisation::cle($observations ?? ''),
        ]);
    }
}
