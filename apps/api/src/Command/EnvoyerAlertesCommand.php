<?php

declare(strict_types=1);

namespace App\Command;

use App\Alerte\AlerteExecution;
use App\Alerte\ExecutionTrimestrielleReader;
use App\Alerte\FenetreTrimestre;
use App\Alerte\RetardsTrimestriels;
use App\Courriel\ServiceCourriel;
use App\Entity\RapportPeriodique;
use App\Enum\StatutRapport;
use App\Rapport\DestinatairesRelanceResolver;
use App\Repository\ContratRepository;
use App\Repository\ExerciceRepository;
use App\Repository\ParametreRepository;
use App\Repository\ProjetRepository;
use App\Repository\RapportPeriodiqueRepository;
use App\Repository\StructureRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Alertes planifiées (§ 10 et § 13 du CR du 22/09/2026) : relance des
 * rapports périodiques en retard, échéances de contrat du personnel
 * technique, et retards d'exécution budgétaire du trimestre. Point
 * d'exécution unique, à brancher sur le cron du serveur de production
 * (documenté en exploitation).
 *
 * Idempotence, parce qu'un cron quotidien passe tous les jours sur les mêmes
 * données :
 *  - une relance de rapport n'est renvoyée qu'après un délai minimal,
 *    mesuré sur `derniere_relance_le`, le même horodatage que la relance
 *    manuelle de l'écran de pilotage ;
 *  - une échéance de contrat n'alerte qu'aux paliers configurés (30, 15, 7
 *    et 0 jours restants par défaut), donc quatre fois au plus sur la vie
 *    d'un contrat, sans colonne supplémentaire à maintenir ;
 *  - l'exécution du trimestre suit la même mécanique de paliers (30, 7 et 0
 *    jours avant la fin du trimestre par défaut), donc trois courriels au
 *    plus par trimestre et par sectoriel.
 *
 * Une échéance part à deux endroits depuis le 30/12/2026 : un rappel nominatif
 * à l'agent concerné, s'il a une adresse en fiche, et le récapitulatif à ceux
 * qui préparent les renouvellements — coordonnateur, responsable
 * suivi-évaluation et responsable administratif et financier.
 *
 * L'exécution du trimestre part de même à deux cercles depuis le 31/12/2026 :
 * à chaque sectoriel ses propres lignes, et l'ensemble au pilotage.
 *
 * Les trois familles d'alertes sont indépendantes : un échec d'envoi n'arrête
 * pas la commande, ServiceCourriel journalisant et renvoyant false. Le code
 * de retour reste SUCCESS — un cron qui échoue sur une panne SMTP ne dit
 * rien d'utile, et le bilan affiché distingue déjà ce qui est parti de ce
 * qui n'a pas pu partir.
 */
#[AsCommand(
    name: 'app:alertes:envoyer',
    description: "Envoie les alertes planifiées : relances de reporting, échéances de contrat et retards d'exécution budgétaire",
)]
final class EnvoyerAlertesCommand extends Command
{
    private const CODE_DESTINATAIRES = 'alertes.destinataires';
    private const CODE_CONTRAT_JOURS = 'alertes.contrat_jours';
    private const CODE_INTERVALLE_RELANCE = 'alertes.relance_intervalle_jours';

    private const DEFAUT_CONTRAT_JOURS = '30,15,7,0';
    private const DEFAUT_INTERVALLE_RELANCE = 7;

    /**
     * Rôles destinataires à défaut d'adresses configurées : ceux qui pilotent
     * le projet, et depuis le 30/12/2026 le responsable administratif et
     * financier — c'est lui qui prépare les renouvellements, il n'avait pas
     * de raison d'apprendre les échéances par quelqu'un d'autre.
     */
    private const ROLES_PILOTAGE = ['coordonnateur', 'responsable_suivi_evaluation', 'gestionnaire_budgetaire'];

    public function __construct(
        private readonly RapportPeriodiqueRepository $rapports,
        private readonly ContratRepository $contrats,
        private readonly ParametreRepository $parametres,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly DestinatairesRelanceResolver $destinatairesRelance,
        private readonly ProjetRepository $projets,
        private readonly ExerciceRepository $exercices,
        private readonly StructureRepository $structures,
        private readonly ExecutionTrimestrielleReader $executionTrimestrielle,
        private readonly RetardsTrimestriels $retards,
        private readonly ServiceCourriel $courriels,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche ce qui serait envoyé sans envoyer de courriel ni horodater de relance');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $simulation = (bool) $input->getOption('dry-run');
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $io->section('Relances de reporting');
        [$relances, $courrielsRelance, $sansDestinataire] = $this->relancerRapports($io, $maintenant, $simulation);

        $io->section('Échéances de contrat');
        $courrielsEcheances = $this->alerterEcheances($io, $maintenant, $simulation);

        $io->section('Exécution budgétaire du trimestre');
        $courrielsExecution = $this->alerterExecutionTrimestrielle($io, $maintenant, $simulation);

        if (!$simulation) {
            $this->em->flush();
        }

        $io->definitionList(
            ['Rapports relancés' => (string) $relances],
            ['Courriels de relance' => (string) $courrielsRelance],
            ['Structures sans adresse' => (string) $sansDestinataire],
            ['Courriels d\'échéance' => (string) $courrielsEcheances],
            ['Courriels d\'exécution' => (string) $courrielsExecution],
        );

        if ($simulation) {
            $io->note('Simulation (--dry-run) : aucun courriel envoyé, aucune relance horodatée.');
        }

        return Command::SUCCESS;
    }

    /** @return array{0: int, 1: int, 2: int} relances, courriels, structures sans adresse */
    private function relancerRapports(SymfonyStyle $io, \DateTimeImmutable $maintenant, bool $simulation): array
    {
        $intervalle = max(1, $this->parametres->valeurEntiere(self::CODE_INTERVALLE_RELANCE, self::DEFAUT_INTERVALLE_RELANCE));
        $relances = 0;
        $courriels = 0;
        $sansDestinataire = 0;

        foreach ($this->rapports->findBy(['statut' => StatutRapport::ATTENDU]) as $rapport) {
            if (!$rapport->estEnRetard($maintenant) || !$this->relanceDue($rapport, $maintenant, $intervalle)) {
                continue;
            }

            $structure = $rapport->getStructure();
            $adresses = $this->destinatairesRelance->pour($structure);
            $io->text(\sprintf(
                '  %s — %s %d, échéance %s%s',
                $structure->getSigle(),
                $rapport->getPeriode()->value,
                $rapport->getExercice()->getAnnee(),
                $rapport->getDateEcheance()->format('Y-m-d'),
                [] === $adresses ? ' (aucune adresse)' : ' → '.implode(', ', $adresses),
            ));

            ++$relances;
            if ([] === $adresses) {
                ++$sansDestinataire;

                continue;
            }

            if ($simulation) {
                continue;
            }

            // Horodatée même si aucun courriel ne part : sans cela, une
            // panne SMTP ferait réessayer chaque jour sur les mêmes lignes.
            $rapport->relancer($maintenant);
            foreach ($adresses as $adresse) {
                if ($this->courriels->relanceRapport($rapport, $adresse, $maintenant)) {
                    ++$courriels;
                }
            }
        }

        if (0 === $relances) {
            $io->text('  Aucun rapport à relancer.');
        }

        return [$relances, $courriels, $sansDestinataire];
    }

    private function alerterEcheances(SymfonyStyle $io, \DateTimeImmutable $maintenant, bool $simulation): int
    {
        $paliers = $this->paliers();
        if ([] === $paliers) {
            $io->text('  Aucun palier configuré — rien à signaler.');

            return 0;
        }

        // Une seule lecture, bornée au palier le plus lointain, puis filtrage
        // sur les paliers exacts : le dépôt n'a pas besoin d'une requête par
        // palier. Les contrats déjà échus (jours négatifs) ne sont pas
        // rappelés indéfiniment — seul le palier 0 les signale, le jour même.
        $limite = $maintenant->modify(\sprintf('+%d days', max($paliers)));
        $lignes = [];
        foreach ($this->contrats->echeantsAvant($limite) as $contrat) {
            $personnel = $contrat->getPersonnel();
            if ($personnel->estSupprime()) {
                continue;
            }
            $jours = $contrat->joursAvantEcheance($maintenant);
            if (null === $jours || !\in_array($jours, $paliers, true)) {
                continue;
            }

            $lignes[] = [
                'nomComplet' => $personnel->getNomComplet(),
                'fonction' => $personnel->getFonction(),
                'dateFin' => $contrat->getDateFin()?->format('Y-m-d') ?? '',
                'jours' => $jours,
                'email' => $personnel->getEmail(),
            ];
        }

        if ([] === $lignes) {
            $io->text('  Aucune échéance aux paliers configurés.');

            return 0;
        }

        $destinataires = $this->destinatairesAlertes();
        foreach ($lignes as $ligne) {
            $io->text(\sprintf('  %s (%s) — fin %s, J%+d', $ligne['nomComplet'], $ligne['fonction'], $ligne['dateFin'], $ligne['jours']));
        }

        if ([] === $destinataires) {
            $io->warning(\sprintf(
                '%d échéance(s) détectée(s) mais aucun destinataire : renseigner le paramètre « %s » ou attribuer un rôle de pilotage à un compte.',
                \count($lignes),
                self::CODE_DESTINATAIRES,
            ));

            return 0;
        }

        $io->text('  Destinataires : '.implode(', ', $destinataires));

        // L'intéressé d'abord : c'est lui que la fin de contrat concerne, et
        // jusqu'au 30/12/2026 il était le seul à ne pas être prévenu. Sans
        // adresse en fiche, personne ne peut l'avertir — on le dit, plutôt
        // que de le taire.
        $avecAdresse = array_filter($lignes, static fn (array $l) => null !== $l['email'] && false !== filter_var($l['email'], \FILTER_VALIDATE_EMAIL));
        $sansAdresse = \count($lignes) - \count($avecAdresse);
        if ($sansAdresse > 0) {
            $io->text(\sprintf('  %d agent(s) sans adresse en fiche : seul le récapitulatif partira.', $sansAdresse));
        }

        if ($simulation) {
            return 0;
        }

        $courriels = 0;
        foreach ($avecAdresse as $ligne) {
            if ($this->courriels->echeanceContratAgent(
                (string) $ligne['email'],
                $ligne['nomComplet'],
                $ligne['fonction'],
                $ligne['dateFin'],
                $ligne['jours'],
            )) {
                ++$courriels;
            }
        }

        foreach ($destinataires as $destinataire) {
            if ($this->courriels->echeancesContrats($destinataire, $lignes)) {
                ++$courriels;
            }
        }

        return $courriels;
    }

    /**
     * Retards d'exécution budgétaire du trimestre (demande de l'UGP du
     * 31/12/2026) : dépense très faible au regard de la dotation du trimestre,
     * et, au dernier palier, trimestre qui se termine sur des engagements non
     * payés.
     *
     * Deux cercles de destinataires, comme pour les échéances de contrat :
     * chaque sectoriel reçoit ses propres lignes — ses points focaux, l'adresse
     * générique de la structure à défaut, exactement les destinataires des
     * relances de reporting — et le pilotage reçoit l'ensemble. Un sectoriel
     * sans adresse est compté, pas tu : le pilotage doit savoir qui n'a pas
     * été prévenu.
     *
     * Hors palier, la méthode ne lit même pas la base : le cron passe tous les
     * jours, l'alerte ne part que trois fois par trimestre.
     */
    private function alerterExecutionTrimestrielle(SymfonyStyle $io, \DateTimeImmutable $maintenant, bool $simulation): int
    {
        $courriels = 0;
        foreach ($this->projets->findAll() as $projet) {
            $annee = (int) $maintenant->format('Y');
            $fenetre = $this->retards->trimestreCourant($maintenant, $annee);
            if (null === $fenetre) {
                continue;
            }
            $exercice = $this->exercices->trouverParAnnee($projet, $annee);
            if (null === $exercice) {
                $io->text(\sprintf('  %s — aucun exercice %d, rien à mesurer.', $projet->getCode(), $annee));

                continue;
            }
            if (!$this->retards->estPalier($fenetre)) {
                $io->text(\sprintf(
                    '  %s — %s, %d jour(s) restants : hors des paliers configurés (« %s »).',
                    $projet->getCode(),
                    $fenetre->libelle(),
                    $fenetre->joursRestants,
                    RetardsTrimestriels::CODE_PALIERS,
                ));

                continue;
            }

            $unites = $this->executionTrimestrielle->lire(
                (int) $projet->getId(),
                (int) $exercice->getId(),
                $fenetre->numero,
                $fenetre->debut,
                $fenetre->fin,
            );
            $alertes = $this->retards->detecter($unites, $fenetre);
            if ([] === $alertes) {
                $io->text(\sprintf('  %s — %s : aucune ligne en retard.', $projet->getCode(), $fenetre->libelle()));

                continue;
            }

            $courriels += $this->diffuserRetards($io, $projet->getCode(), $fenetre, $alertes, $simulation);
        }

        return $courriels;
    }

    /**
     * @param list<AlerteExecution> $alertes
     */
    private function diffuserRetards(SymfonyStyle $io, string $codeProjet, FenetreTrimestre $fenetre, array $alertes, bool $simulation): int
    {
        $groupes = $this->retards->parSectoriel($alertes);
        $io->text(\sprintf(
            '  %s — %s, %d jour(s) restants : %d ligne(s) en retard sur %d sectoriel(s).',
            $codeProjet,
            $fenetre->libelle(),
            $fenetre->joursRestants,
            \count($alertes),
            \count($groupes),
        ));

        $courriels = 0;
        $parSigle = [];
        $sansAdresse = 0;
        foreach ($groupes as $structureId => $lignes) {
            $structure = 0 === $structureId ? null : $this->structures->find($structureId);
            $sigle = $structure?->getSigle() ?? 'Sans sectoriel responsable';
            $parSigle[$sigle] = $lignes;

            // Les lignes sans structure responsable ne partent qu'au pilotage :
            // il n'y a personne à qui les adresser.
            $adresses = null === $structure ? [] : $this->destinatairesRelance->pour($structure);
            $io->text(\sprintf(
                '    %-12s %d ligne(s)%s',
                $sigle,
                \count($lignes),
                [] === $adresses ? ' (aucune adresse)' : ' → '.implode(', ', $adresses),
            ));
            if ([] === $adresses) {
                ++$sansAdresse;

                continue;
            }
            if ($simulation) {
                continue;
            }
            foreach ($adresses as $adresse) {
                if ($this->courriels->executionTrimestrielleSectoriel($adresse, $sigle, $fenetre, $lignes)) {
                    ++$courriels;
                }
            }
        }

        if ($sansAdresse > 0) {
            $io->text(\sprintf('    %d sectoriel(s) sans adresse : seul le récapitulatif du pilotage les portera.', $sansAdresse));
        }

        $pilotage = $this->destinatairesAlertes();
        if ([] === $pilotage) {
            $io->warning(\sprintf(
                'Aucun destinataire de pilotage : renseigner le paramètre « %s » ou attribuer un rôle de pilotage à un compte.',
                self::CODE_DESTINATAIRES,
            ));

            return $courriels;
        }

        $io->text('    Pilotage : '.implode(', ', $pilotage));
        if ($simulation) {
            return $courriels;
        }
        foreach ($pilotage as $destinataire) {
            if ($this->courriels->executionTrimestriellePilotage($destinataire, $fenetre, $parSigle)) {
                ++$courriels;
            }
        }

        return $courriels;
    }

    private function relanceDue(RapportPeriodique $rapport, \DateTimeImmutable $maintenant, int $intervalleJours): bool
    {
        $derniere = $rapport->getDerniereRelanceLe();
        if (null === $derniere) {
            return true;
        }

        return $derniere->modify(\sprintf('+%d days', $intervalleJours)) <= $maintenant;
    }

    /** @return list<int> */
    private function paliers(): array
    {
        $brut = $this->parametres->valeurTexte(self::CODE_CONTRAT_JOURS, self::DEFAUT_CONTRAT_JOURS);
        $paliers = [];
        foreach (explode(',', $brut) as $morceau) {
            $morceau = trim($morceau);
            if ('' !== $morceau && ctype_digit($morceau)) {
                $paliers[] = (int) $morceau;
            }
        }

        return array_values(array_unique($paliers));
    }

    /**
     * Adresses configurées si le paramètre est renseigné, sinon les comptes
     * qui pilotent le projet : une alerte sans destinataire ne sert à rien,
     * et la configuration ne doit pas être un préalable au fonctionnement.
     *
     * @return list<string>
     */
    private function destinatairesAlertes(): array
    {
        $configurees = [];
        foreach (explode(',', $this->parametres->valeurTexte(self::CODE_DESTINATAIRES)) as $adresse) {
            $adresse = trim($adresse);
            if ('' !== $adresse && false !== filter_var($adresse, \FILTER_VALIDATE_EMAIL)) {
                $configurees[] = $adresse;
            }
        }
        if ([] !== $configurees) {
            return array_values(array_unique($configurees));
        }

        $adresses = [];
        foreach (self::ROLES_PILOTAGE as $code) {
            foreach ($this->utilisateurs->listerParRole($code) as $utilisateur) {
                $adresses[] = $utilisateur->getEmail();
            }
        }

        return array_values(array_unique($adresses));
    }
}
