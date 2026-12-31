<?php

declare(strict_types=1);

namespace App\Import;

use App\Budget\ControleDateExercice;
use App\Budget\EngagementValidationService;
use App\Classeur\Normalisation;
use App\Entity\Activite;
use App\Entity\AjustementImport;
use App\Entity\Depense;
use App\Entity\Dotation;
use App\Entity\Engagement;
use App\Entity\Exercice;
use App\Entity\SousActivite;
use App\Entity\Utilisateur;
use App\Enum\ActionAjustement;
use App\Enum\NatureEngagement;
use App\Enum\StatutEcriture;
use App\Repository\DepenseRepository;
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
 * refusé plutôt que deviné : c'est au RSE de dire, depuis la fenêtre d'import,
 * de quel engagement il se déduit (`AjustementsImport`, 31/12/2026).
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
 * Depuis le 30/12/2026, une ligne porte aussi **la dépense qui l'a soldée** :
 * montant, date de paiement et référence. Une seule dépense par ligne, ce qui
 * est la forme de l'extrait — un engagement payé en plusieurs fois revient sur
 * plusieurs lignes, et le cumul est contrôlé. L'extrait porte aussi des
 * décaissements sans engagement préalable (cotisations sociales : la colonne
 * engagement est à 0) : SISEP ne sait pas porter une dépense sans engagement,
 * un engagement de **régularisation** du montant exactement payé est donc créé,
 * et il le dit (décision de l'UGP du 30/12/2026).
 *
 * Un engagement déjà présent n'est pas modifié par un nouvel import — il se
 * corrige ou s'annule dans SISEP, où chaque changement est journalisé. En
 * revanche, la **dépense d'une ligne déjà importée est rattachée** à
 * l'engagement en place : c'est ce qui permet de recharger un extrait enrichi
 * des paiements sans tout ressaisir.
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

    /**
     * Relevés une fois par analyse, et non à chaque ligne : un extrait en
     * porte deux mille. Ne servent qu'à annoncer ; la validation relit tout
     * sous verrou.
     *
     * @var array<int, int> engagement_id => dépenses déjà validées, en FCFA
     */
    private array $depensesValidees = [];

    /** @var array<string, Exercice|null> */
    private array $exercicesLus = [];

    public function __construct(
        private readonly ReferentielsImport $referentiels,
        private readonly RattachementComptable $rattachement,
        private readonly AjustementsImport $ajustements,
        private readonly ExerciceRepository $exercices,
        private readonly DotationRepository $dotations,
        private readonly EngagementRepository $engagements,
        private readonly DepenseRepository $depenses,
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
        return 'SISEP - Engagements et dépenses de jan. 2024 à oct. 2026.xlsx (extrait de la comptabilité de l\'ANSD)';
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
            new ColonneImport('montant', 'Montant (FCFA)', true, 'Montant en FCFA, sans décimales. Un montant négatif efface la ligne positive de même code, même exercice et même montant (la plus proche par son objet s\'il y en a plusieurs) : les deux sont alors écartées.', '12500000', ['Montant', 'Montant engagé'], largeur: 16),
            new ColonneImport('date', 'Date d\'engagement', true, 'JJ/MM/AAAA.', '15/03/2026', ['Date', 'Date engagement'], date: true, largeur: 14),
            // La dépense qui solde l'engagement, sur la même ligne. Les
            // trois colonnes vont ensemble : un montant sans date, ou une
            // date sans montant, est une ligne à corriger, pas à deviner.
            new ColonneImport('depenseMontant', 'Dépense : Montant (FCFA)', false, 'Montant payé sur cet engagement, en FCFA entiers. Laissez vide tant que rien n\'est décaissé. Si la colonne « Montant (FCFA) » est à 0, ce montant devient aussi celui de l\'engagement de régularisation.', '12500000', ['Montant de la dépense', 'Montant payé', 'Dépense'], largeur: 18),
            new ColonneImport('depenseDate', 'Date de dépense', false, 'JJ/MM/AAAA. Requise dès qu\'un montant de dépense est saisi.', '20/03/2026', ['Date de paiement', 'Date du paiement'], date: true, largeur: 14),
            new ColonneImport('depenseReference', 'Référence de paiement (optionnel)', false, 'N° de chèque, d\'ordre de virement ou de bordereau. Un même paiement peut solder plusieurs engagements : la référence n\'a pas à être unique.', 'CHQ N°0000427 / BQ10072', ['Référence paiement', 'Référence du paiement'], largeur: 30),
            // Absente de l'extrait de la comptabilité, et placée en dernier
            // pour cela : un extrait collé sous la ligne de titres reste
            // aligné, et un fichier qui porte des références de marché
            // continue de les importer.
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
        $this->exercicesLus = [];
        $this->depensesValidees = $this->depenses->sommesValidees();

        $utilisateur = $this->security->getUser();
        if (!$utilisateur instanceof Utilisateur) {
            throw new AccessDeniedException();
        }
        $validationDirecte = $this->validation->valideDirectement($utilisateur);

        $extrait = $this->ajustements->preparer($lignes);
        [$existantsParReference, $existantsParEmpreinte, $depensesExistantes] = $this->indexerExistants($extrait->deductions);
        $neutralisees = AnnulationsComptables::decrire($extrait->paires);

        $vuesReference = [];
        $vuesEmpreinte = [];
        $vuesDepense = [];
        /** @var array<string, int> $cumuls montant des lignes du fichier, par cible et exercice */
        $cumuls = [];
        /** @var array<int, int> $cumulsDepenses montant payé du fichier, par engagement déjà en base */
        $cumulsDepenses = [];
        $verdicts = [];
        /** @var array<int, array{exercice: ?int, montant: ?int, code: ?string, libelleComptable: ?string, objet: ?string}> $contextes */
        $contextes = [];

        foreach ($extrait->lignes as $numero => $v) {
            $erreurs = [];
            $cause = LigneImport::CAUSE_AUTRE;
            $reference = LecteurFichierImport::texte($v['reference'] ?? null);
            $libelleLigne = LecteurFichierImport::texte($v['ligne'] ?? null);
            $code = LecteurFichierImport::texte($v['code'] ?? null);
            $montantBrut = AnnulationsComptables::montantSigne($v['montant'] ?? null);
            $libelle = $this->libelleLigne($numero, $reference, $libelleLigne, $montantBrut);
            $contextes[$numero] = [
                'exercice' => self::anneeLisible($v['exercice'] ?? null, $v['date'] ?? $v['dateOperation'] ?? null),
                'montant' => $montantBrut,
                'code' => $this->rattachement->codeAssociable($code),
                'libelleComptable' => $libelleLigne,
                'objet' => LecteurFichierImport::texte($v['observations'] ?? null),
            ];

            if (isset($neutralisees[$numero])) {
                $verdicts[] = new LigneImport($numero, $libelle, LigneImport::NEUTRALISEE, [$neutralisees[$numero]]);

                continue;
            }
            $decision = ($extrait->ajustements[$numero] ?? null)?->getAction();
            if (ActionAjustement::ECARTER === $decision || ActionAjustement::DEDUIRE === $decision) {
                // Le détail suit, avec l'auteur de la décision (completer).
                $verdicts[] = new LigneImport($numero, $libelle, ActionAjustement::ECARTER === $decision ? LigneImport::ECARTEE : LigneImport::EXISTANTE);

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
                $cause = LigneImport::CAUSE_NEGATIF_ISOLE;
                $erreurs[] = 'Montant négatif sans ligne positive correspondante (même code, même exercice, même montant) : il se déduit de l\'engagement concerné, il ne s\'importe pas.';
            } else {
                $montant = $this->montantOuZero($v['montant'] ?? null, 'Montant', $erreurs);
            }

            // La dépense qui solde la ligne, s'il y en a une.
            $avertissementsDepense = [];
            $depenseMontant = null;
            $depenseDate = null;
            $depenseReference = LecteurFichierImport::texte($v['depenseReference'] ?? null);
            $montantDepenseBrut = LecteurFichierImport::texte($v['depenseMontant'] ?? null);
            $dateDepenseBrute = LecteurFichierImport::texte($v['depenseDate'] ?? null);
            if (null !== $montantDepenseBrut || null !== $dateDepenseBrute) {
                $depenseMontant = ReferentielsImport::montant($v['depenseMontant'] ?? null, 'Montant de la dépense', $erreurs);
                $depenseDate = ReferentielsImport::date($v['depenseDate'] ?? null, 'Date de dépense', $erreurs);
                if (null === $montantDepenseBrut) {
                    $erreurs[] = 'Date de dépense sans montant : complétez la colonne « Dépense : Montant (FCFA) », ou videz la date.';
                } elseif (null === $dateDepenseBrute) {
                    $erreurs[] = 'Montant de dépense sans date : complétez la colonne « Date de dépense ».';
                }
                if (null !== $depenseReference && mb_strlen($depenseReference) > 80) {
                    $erreurs[] = 'La référence de paiement tient en 80 caractères au plus.';
                }
                if (null === $depenseMontant || null === $depenseDate) {
                    $depenseMontant = null;
                    $depenseDate = null;
                }
            }

            // Décaissement sans engagement préalable : la comptabilité laisse
            // la colonne à 0 (cotisations sociales, prestations familiales).
            // SISEP ne sait pas porter une dépense sans engagement — on en
            // crée un, du montant exactement payé, et la ligne le dit
            // (décision de l'UGP du 30/12/2026).
            $regularisation = false;
            if (0 === $montant) {
                if (null !== $depenseMontant) {
                    $montant = $depenseMontant;
                    $regularisation = true;
                } else {
                    $montant = null;
                    $cause = LigneImport::CAUSE_MONTANT_NUL;
                    $erreurs[] = 'Engagement à 0 FCFA sans dépense : il n\'y a rien à enregistrer sur cette ligne.';
                }
            }

            $cible = $this->ajustements->cible($extrait, $numero, $erreurs);
            if (null === $cible && null !== $code) {
                // Avant les autres : sans ligne budgétaire, corriger le reste ne sert à rien.
                $cause = LigneImport::CAUSE_CODE_INCONNU;
            }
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
                $verdicts[] = LigneImport::erreur($numero, $libelle, $erreurs, $cause);

                continue;
            }

            $observations = LecteurFichierImport::texte($v['observations'] ?? null);

            /** @var Engagement|null $existant engagement déjà en base que cette ligne désigne */
            $existant = null;
            if (null !== $reference) {
                $cle = $this->cleReference($exercice, $reference);
                if (isset($vuesReference[$cle])) {
                    $verdicts[] = new LigneImport($numero, $libelle, LigneImport::DOUBLON, [\sprintf('Même référence qu\'à la ligne %d pour l\'exercice %d : ligne ignorée.', $vuesReference[$cle], $exercice->getAnnee())]);

                    continue;
                }
                $vuesReference[$cle] = $numero;
                $existant = $existantsParReference[$cle] ?? null;
            } else {
                // Sans référence, l'identité est l'empreinte de la ligne, et
                // son rang parmi les lignes identiques : un extrait porte de
                // vrais doublons (trois droits de timbre de 200 FCFA le même
                // jour), qui sont trois engagements et non un.
                $cle = $this->cleEmpreinte($cible, $exercice, $date, $nature, $montant, $observations);
                $rang = $vuesEmpreinte[$cle] = ($vuesEmpreinte[$cle] ?? 0) + 1;
                $existant = $existantsParEmpreinte[$cle][$rang - 1] ?? null;
            }

            // --- L'engagement est-il déjà là ? ---------------------------
            if (null !== $existant) {
                if ($extrait->deductions->estSolde($existant)) {
                    $verdicts[] = new LigneImport($numero, $libelle, LigneImport::EXISTANTE, ['Engagement annulé en totalité par une déduction faite à l\'import : ligne ignorée.']);

                    continue;
                }
                if (null === $depenseMontant) {
                    $verdicts[] = new LigneImport($numero, $libelle, LigneImport::EXISTANTE, [\sprintf(
                        'Engagement déjà enregistré (%s, %s) : ligne ignorée. Il se corrige ou s\'annule dans SISEP.',
                        $existant->getStatut()->value,
                        $existant->getMontant()->formater(),
                    )]);

                    continue;
                }

                $cleDepense = $this->cleDepense($existant, $depenseDate, $depenseMontant, $depenseReference);
                if (isset($depensesExistantes[$cleDepense]) || isset($vuesDepense[$cleDepense])) {
                    $verdicts[] = new LigneImport($numero, $libelle, LigneImport::EXISTANTE, [
                        'Engagement et dépense déjà enregistrés : ligne ignorée.',
                    ]);

                    continue;
                }
                $vuesDepense[$cleDepense] = true;

                $messages = ['Engagement déjà enregistré : seule la dépense est ajoutée.'];
                $this->annoncerDepense($existant, $depenseMontant, $depenseDate, $cumulsDepenses, $messages);
                $application = function () use ($existant, $depenseMontant, $depenseDate, $depenseReference, $utilisateur, $validationDirecte): void {
                    $this->creerDepense($existant, $depenseMontant, $depenseDate, $depenseReference, $utilisateur, false, $validationDirecte);
                };
                $verdicts[] = new LigneImport($numero, $libelle, LigneImport::MISE_A_JOUR, $messages, $application);

                continue;
            }

            // --- Création de l'engagement, et de sa dépense s'il y en a ----
            $messages = [];
            if ($regularisation) {
                $messages[] = 'Engagement de régularisation : la colonne « Montant (FCFA) » était à 0, le montant payé en tient lieu.';
            }
            $validable = $this->annoncerPlafond($cible, $exercice, $montant, $cumuls, $messages);
            $valider = $validationDirecte && $validable;
            $messages = [
                $valider
                    ? 'Créé et validé : vous validez vos propres écritures (budget.validation_directe).'
                    : 'Créé en brouillon : à valider dans « Écritures à valider » (page Budget).',
                ...$messages,
            ];
            if (null !== $depenseMontant) {
                $messages[] = \sprintf(
                    'Dépense de %s au %s rattachée%s.',
                    Montant::fromFcfa($depenseMontant)->formater(),
                    $depenseDate->format('d/m/Y'),
                    $valider ? ' et validée' : ' (brouillon, comme son engagement)',
                );
                $messages = [...$messages, ...$avertissementsDepense];
            }

            $application = function () use (
                $cible, $exercice, $nature, $montant, $date, $reference, $observations, $utilisateur,
                $validationDirecte, $depenseMontant, $depenseDate, $depenseReference
            ): void {
                $engagement = new Engagement($cible, $exercice, $nature, Montant::fromFcfa($montant), $date, $utilisateur);
                $engagement->setReferenceMarche($reference);
                $engagement->setObservations($observations);
                $this->em->persist($engagement);

                if ($validationDirecte) {
                    $this->validerSousVerrou($engagement, $utilisateur);
                }
                if (null !== $depenseMontant) {
                    $this->creerDepense($engagement, $depenseMontant, $depenseDate, $depenseReference, $utilisateur, true, $validationDirecte);
                }
            };
            $verdicts[] = new LigneImport($numero, $libelle, LigneImport::CREATION, $messages, $application);
        }

        $encoreEnBase = $this->neutraliseesEnBase($extrait, $existantsParReference, $existantsParEmpreinte, $vuesReference, $vuesEmpreinte);

        return array_map(fn (LigneImport $l): LigneImport => $l->situer(...$contextes[$l->ligne])->completer(
            [
                ...(isset($extrait->ajustements[$l->ligne]) ? [self::decisionLisible($extrait->ajustements[$l->ligne])] : []),
                ...(isset($encoreEnBase[$l->ligne]) ? ['Attention : l\'engagement de cette ligne est déjà enregistré dans SISEP, où il compte toujours. Annulez-le depuis sa ligne budgétaire.'] : []),
            ],
            $this->ajustementsPossibles($extrait, $l),
        ), $verdicts);
    }

    private static function decisionLisible(AjustementImport $ajustement): string
    {
        return \sprintf('%s (%s, le %s)', $ajustement->getResume(), $ajustement->getAjustePar()->getNomComplet(), $ajustement->getModifieLe()->format('d/m/Y'));
    }

    /**
     * Ce que la fenêtre d'import peut décider pour une ligne. Une paire se
     * règle depuis ses deux lignes, mais la décision porte toujours sur la
     * négative : c'est elle qui en efface une autre. Une ligne déjà
     * enregistrée ne s'ajuste plus ici, elle se corrige dans SISEP.
     *
     * @return array<string, mixed>|null
     */
    private function ajustementsPossibles(LignesAjustees $extrait, LigneImport $verdict): ?array
    {
        $numero = $verdict->ligne;
        $avec = null;
        foreach (LigneImport::NEUTRALISEE === $verdict->statut ? $extrait->paires : [] as $paire) {
            if (\in_array($numero, [$paire['negatif'], $paire['positif']], true)) {
                $numero = $paire['negatif'];
                $avec = $paire['positif'];
            }
        }

        $candidates = array_values(array_diff($extrait->candidates[$numero] ?? [], [$avec]));
        $actions = match (true) {
            LigneImport::NEUTRALISEE === $verdict->statut => [ActionAjustement::SEPARER],
            LigneImport::CAUSE_NEGATIF_ISOLE === $verdict->cause => [ActionAjustement::DEDUIRE],
            LigneImport::CAUSE_MONTANT_NUL === $verdict->cause => [ActionAjustement::ECARTER],
            // Un code qui s'associe se règle pour toutes ses lignes à la fois.
            LigneImport::CAUSE_AUTRE === $verdict->cause,
            LigneImport::CAUSE_CODE_INCONNU === $verdict->cause && null === $verdict->code => [ActionAjustement::MODIFIER],
            default => [],
        };
        if ([] !== $candidates && [] !== array_intersect([ActionAjustement::SEPARER->value, ActionAjustement::DEDUIRE->value], array_column($actions, 'value'))) {
            $actions[] = ActionAjustement::APPARIER;
        }
        $decision = ($extrait->ajustements[$numero] ?? null)?->getAction();
        if (null !== $decision && ActionAjustement::DEDUIRE !== $decision && !\in_array($verdict->statut, [LigneImport::EXISTANTE, LigneImport::MISE_A_JOUR], true)) {
            if (ActionAjustement::MODIFIER === $decision && !\in_array(ActionAjustement::MODIFIER, $actions, true)) {
                $actions[] = ActionAjustement::MODIFIER;
            }
            $actions[] = ActionAjustement::RETIRE;
        }
        if ([] === $actions) {
            return null;
        }

        $identifier = static fn (int $n): array => ['ligne' => $n, 'identite' => $extrait->identites[$n]->champs, 'rang' => $extrait->identites[$n]->rang];

        $corrections = null;
        if (ActionAjustement::MODIFIER === $decision) {
            $ligneChoisie = $extrait->ajustements[$numero]->getCible();
            $corrections = [...$extrait->ajustements[$numero]->getValeurs(), 'ligne' => $ligneChoisie?->getUuid()->toRfc4122()];
        }

        return [
            ...$identifier($numero),
            'corrections' => $corrections,
            'actions' => array_column($actions, 'value'),
            'candidates' => \in_array(ActionAjustement::APPARIER, $actions, true) ? array_map($identifier, $candidates) : [],
        ];
    }

    /**
     * Les lignes neutralisées dont l'engagement est pourtant en base : un
     * rapprochement a changé depuis un premier import. Elles ne s'annulent pas
     * d'elles-mêmes, il faut le dire. Une ligne identique et retenue peut
     * partager leur empreinte : seul l'excédent compte.
     *
     * @param array<string, Engagement>       $parReference
     * @param array<string, list<Engagement>> $parEmpreinte
     * @param array<string, int>              $vuesReference
     * @param array<string, int>              $vuesEmpreinte
     *
     * @return array<int, true>
     */
    private function neutraliseesEnBase(LignesAjustees $extrait, array $parReference, array $parEmpreinte, array $vuesReference, array $vuesEmpreinte): array
    {
        $trouvees = [];
        foreach ($extrait->paires as ['positif' => $numero]) {
            $v = $extrait->lignes[$numero];
            $ignorees = [];
            $cible = $this->ajustements->cible($extrait, $numero, $ignorees);
            $annee = $extrait->identites[$numero]->annee();
            $exercice = null !== $cible && null !== $annee ? $this->exercice($cible, $annee, $ignorees) : null;
            if (null === $cible || null === $exercice) {
                continue;
            }

            $reference = LecteurFichierImport::texte($v['reference'] ?? null);
            if (null !== $reference) {
                $cle = $this->cleReference($exercice, $reference);
                $engagement = isset($vuesReference[$cle]) ? null : ($parReference[$cle] ?? null);
            } else {
                $nature = ReferentielsImport::natureEngagement(LecteurFichierImport::texte($v['nature'] ?? null), $ignorees);
                $date = ReferentielsImport::date($v['date'] ?? null, 'Date', $ignorees) ?? ReferentielsImport::date($v['dateOperation'] ?? null, 'Date', $ignorees);
                $montant = $extrait->identites[$numero]->montant();
                if (null === $nature || null === $date || null === $montant) {
                    continue;
                }
                $cle = $this->cleEmpreinte($cible, $exercice, $date, $nature, $montant, LecteurFichierImport::texte($v['observations'] ?? null));
                $rang = $vuesEmpreinte[$cle] = ($vuesEmpreinte[$cle] ?? 0) + 1;
                $engagement = $parEmpreinte[$cle][$rang - 1] ?? null;
            }
            if (null !== $engagement && !$extrait->deductions->estSolde($engagement)) {
                $trouvees[$numero] = true;
            }
        }

        return $trouvees;
    }

    /**
     * Crée la dépense d'un engagement, et la valide si son engagement l'est.
     *
     * Une dépense ne se valide que sur un engagement validé et sous son
     * plafond (§ 5.1). Sur un engagement tout juste créé dans cette même
     * transaction, il n'y a personne d'autre pour le modifier : le verrou
     * n'aurait rien à protéger, et il porterait sur une ligne qui n'existe
     * pas encore en base.
     */
    private function creerDepense(
        Engagement $engagement,
        int $montant,
        \DateTimeImmutable $date,
        ?string $reference,
        Utilisateur $auteur,
        bool $engagementNeuf,
        bool $validationDirecte,
    ): void {
        $depense = new Depense($engagement, Montant::fromFcfa($montant), $date, $auteur);
        $depense->setReferencePaiement($reference);
        $this->em->persist($depense);

        if (!$validationDirecte || StatutEcriture::VALIDE !== $engagement->getStatut()) {
            return;
        }

        if ($engagementNeuf) {
            if (!$depense->getMontant()->estSuperieurA($engagement->getMontant())) {
                $depense->valider($auteur);
            }

            return;
        }

        $this->em->lock($engagement, LockMode::PESSIMISTIC_WRITE);
        $total = $this->depenses->sommeValidee($engagement)->ajouter($depense->getMontant());
        if (!$total->estSuperieurA($engagement->getMontant())) {
            $depense->valider($auteur);
        }
    }

    /**
     * Ce que la validation dira de la dépense, annoncé à l'aperçu. Le cumul
     * du fichier compte : deux paiements partiels sur le même engagement
     * tiennent chacun sous son montant, mais pas forcément ensemble.
     *
     * @param array<int, int> $cumuls
     * @param list<string>    $messages
     */
    private function annoncerDepense(Engagement $engagement, int $montant, \DateTimeImmutable $date, array &$cumuls, array &$messages): void
    {
        $motifDate = ControleDateExercice::motif($engagement->getExercice(), $date, 'La date de dépense');
        if (null !== $motifDate) {
            $messages[] = 'Attention : '.lcfirst($motifDate)
                .' Le paiement est rattaché quand même (décision du 30/12/2026), mais il ne figurera pas dans le décaissement mois par mois de cet exercice.';
        }

        $cle = (int) $engagement->getId();
        $cumuls[$cle] = ($cumuls[$cle] ?? 0) + $montant;
        $total = Montant::fromFcfa($this->depensesValidees[$cle] ?? 0)->ajouter(Montant::fromFcfa($cumuls[$cle]));
        if ($total->estSuperieurA($engagement->getMontant())) {
            $messages[] = \sprintf(
                'Attention : le décaissement atteindrait %s pour un engagement de %s — au-delà, la dépense reste en brouillon.',
                $total->formater(),
                $engagement->getMontant()->formater(),
            );
        }
    }

    /**
     * Engagements déjà en base, indexés par référence et par empreinte. Un
     * engagement annulé libère sa place : corriger une écriture, c'est
     * l'annuler puis la saisir ou l'importer de nouveau.
     *
     * Exception : l'engagement annulé par une déduction. La ligne du fichier
     * porte toujours son ancien montant ; elle désigne donc celui qui l'a
     * remplacé, ou l'engagement annulé lui-même s'il l'a été en totalité.
     *
     * @return array{0: array<string, Engagement>, 1: array<string, list<Engagement>>, 2: array<string, true>}
     */
    private function indexerExistants(ChaineDeductions $deductions): array
    {
        $parReference = [];
        $parEmpreinte = [];
        foreach ($this->engagements->findBy(['supprimeLe' => null], ['id' => 'ASC']) as $engagement) {
            if ($deductions->estRemplacant($engagement)) {
                continue;
            }
            $solde = $deductions->estSolde($engagement);
            $actuel = $solde ? $engagement : $deductions->enVigueur($engagement);
            if (null === $actuel) {
                continue;
            }
            if (null !== $engagement->getReferenceMarche()) {
                $cle = $this->cleReference($engagement->getExercice(), $engagement->getReferenceMarche());
                // Une référence reprise après une annulation totale désigne l'engagement en vigueur.
                if (!$solde || !isset($parReference[$cle])) {
                    $parReference[$cle] = $actuel;
                }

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
            $parEmpreinte[$cle][] = $actuel;
        }

        // Les dépenses déjà rattachées : recharger un extrait enrichi des
        // paiements ne doit pas en créer un double.
        $depenses = [];
        foreach ($this->depenses->findBy(['supprimeLe' => null]) as $depense) {
            if (StatutEcriture::ANNULE === $depense->getStatut()) {
                continue;
            }
            $depenses[$this->cleDepense(
                $depense->getEngagement(),
                $depense->getDateDepense(),
                $depense->getMontant()->versFcfa(),
                $depense->getReferencePaiement(),
            )] = true;
        }
        foreach ($deductions->paiementsRepris() as $p) {
            $depenses[$this->cleDepense($p['engagement'], $p['date'], $p['montant'], $p['reference'])] = true;
        }

        return [$parReference, $parEmpreinte, $depenses];
    }

    /** Exercice de la ligne pour l'aperçu, refusée comprise : celui de la colonne, sinon l'année de la date. */
    private static function anneeLisible(string|float|int|null $exercice, string|float|int|null $date): ?int
    {
        $ignorees = [];

        return ReferentielsImport::entier($exercice, 'Exercice', $ignorees, 2000, 2100)
            ?? (($lue = ReferentielsImport::date($date, 'Date', $ignorees)) ? (int) $lue->format('Y') : null);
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
        $projet = $activite->getSousComposante()->getComposante()->getProjet();
        $cle = $projet->getId().'|'.$annee;
        if (!\array_key_exists($cle, $this->exercicesLus)) {
            $this->exercicesLus[$cle] = $this->exercices->trouverParAnnee($projet, $annee);
        }
        $exercice = $this->exercicesLus[$cle];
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

        return trim(mb_substr($debut, 0, 80).(null !== $montant ? ' — '.($montant < 0 ? '−' : '').Montant::fromFcfa(abs($montant))->formater() : ''));
    }

    private function cleReference(Exercice $exercice, string $reference): string
    {
        return $exercice->getId().'|'.Normalisation::cle($reference);
    }

    /**
     * Montant en FCFA entiers, le zéro admis : la colonne « Montant » de
     * l'extrait vaut 0 sur un décaissement sans engagement préalable, et
     * ReferentielsImport::montant() refuse le zéro à juste titre partout
     * ailleurs.
     *
     * @param list<string> $erreurs
     */
    private function montantOuZero(string|float|int|null $valeur, string $champ, array &$erreurs): ?int
    {
        $texte = LecteurFichierImport::texte($valeur);
        if (null !== $texte) {
            $nettoye = (string) preg_replace('/[\s\x{00A0}\x{202F}.]|FCFA|F CFA/iu', '', $texte);
            $nettoye = (string) preg_replace('/,0+$/', '', $nettoye);
            if (1 === preg_match('/^0+$/', $nettoye)) {
                return 0;
            }
        }

        return ReferentielsImport::montant($valeur, $champ, $erreurs);
    }

    private function cleDepense(Engagement $engagement, \DateTimeImmutable $date, int $montant, ?string $reference): string
    {
        return implode('|', [
            $engagement->getId(),
            $date->format('Y-m-d'),
            $montant,
            Normalisation::cle($reference ?? ''),
        ]);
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
