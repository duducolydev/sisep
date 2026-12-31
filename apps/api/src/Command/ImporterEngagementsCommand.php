<?php

declare(strict_types=1);

namespace App\Command;

use App\Budget\EngagementValidationService;
use App\Entity\Activite;
use App\Entity\Dotation;
use App\Entity\Exercice;
use App\Entity\SousActivite;
use App\Entity\Utilisateur;
use App\Enum\ActionAjustement;
use App\Import\AjustementsImport;
use App\Import\AnnulationsComptables;
use App\Import\ImportInvalideException;
use App\Import\LecteurFichierImport;
use App\Import\LigneImport;
use App\Import\RattachementComptable;
use App\Import\ReferentielsImport;
use App\Import\ServiceImport;
use App\Repository\DotationRepository;
use App\Repository\ExerciceRepository;
use App\Repository\ProjetRepository;
use App\Repository\UtilisateurRepository;
use App\ValueObject\Montant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Charge l'historique des engagements du PHASAOC depuis l'extrait de la
 * comptabilité de l'ANSD (« SISEP - Engagements de jan. 2024 à oct. 2026 »).
 *
 * La commande ne double pas l'import de l'écran Budget : elle l'exécute. Les
 * lignes passent par `ImportEngagements`, donc par les mêmes contrôles —
 * rapprochement du code comptable, appariement des annulations, plafond sous
 * verrou, journal. Ce que la commande ajoute, c'est ce qu'un import par
 * navigateur ne peut pas faire sur un historique de trois ans :
 *
 *  1. ouvrir les exercices antérieurs absents de SISEP (--creer-exercices) ;
 *  2. reconstituer, pour un exercice qui n'a aucune dotation en base, une
 *     dotation par ligne égale au total net engagé du fichier
 *     (--dotations-reconstituees, décision de l'UGP du 01/12/2026). Sans
 *     dotation, un engagement ne se valide pas et ne compte nulle part ; or
 *     le PTBA 2024 et le PTBA 2025 n'ont jamais été chargés. La dotation
 *     ainsi posée n'est pas un budget notifié : son commentaire de révision
 *     le dit, et elle se corrige par une révision motivée dès que le PTBA de
 *     l'année est connu. Un exercice qui porte déjà des dotations (2026,
 *     chargé depuis son PTBA) n'est jamais touché.
 *
 * Relancer est sans risque : une ligne déjà importée est reconnue par sa
 * référence, ou à défaut par son empreinte et son rang parmi les lignes
 * identiques.
 */
#[AsCommand(
    name: 'app:budget:importer-engagements',
    description: "Importe un extrait d'engagements de la comptabilité (.xlsx), exercices antérieurs compris",
)]
final class ImporterEngagementsCommand extends Command
{
    public function __construct(
        private readonly ServiceImport $service,
        private readonly LecteurFichierImport $lecteur,
        private readonly RattachementComptable $rattachement,
        private readonly AjustementsImport $ajustements,
        private readonly ProjetRepository $projets,
        private readonly ExerciceRepository $exercices,
        private readonly DotationRepository $dotations,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly EngagementValidationService $validation,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly EntityManagerInterface $em,
        #[Autowire('%env(ADMIN_EMAIL)%')] private readonly string $emailAdministrateur = '',
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('fichier', InputArgument::REQUIRED, "Classeur .xlsx de l'extrait d'engagements")
            ->addOption('auteur', null, InputOption::VALUE_REQUIRED, 'Adresse du compte au nom duquel les écritures sont saisies (défaut : ADMIN_EMAIL). Un compte détenant budget.validation_directe valide ses imports.')
            ->addOption('creer-exercices', null, InputOption::VALUE_NONE, 'Ouvre les exercices des années présentes dans le fichier qui manquent à SISEP')
            ->addOption('dotations-reconstituees', null, InputOption::VALUE_OPTIONAL, 'Pose une dotation par ligne, égale au total net engagé du fichier, sur les exercices sans aucune dotation — ou sur les seules années listées (ex. 2024,2025)', false)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Rejoue tout l\'import puis annule la transaction : le bilan est celui d\'un import réel, rien n\'est écrit');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $simulation = (bool) $input->getOption('dry-run');

        /** @var string $chemin */
        $chemin = $input->getArgument('fichier');
        if (!is_file($chemin)) {
            $io->error(\sprintf('Fichier introuvable : %s', $chemin));

            return Command::FAILURE;
        }

        $adresse = \is_string($input->getOption('auteur')) && '' !== $input->getOption('auteur')
            ? (string) $input->getOption('auteur')
            : $this->emailAdministrateur;
        if ('' === $adresse) {
            $io->error('Aucun compte pour signer les écritures : préciser --auteur=adresse ou renseigner ADMIN_EMAIL.');

            return Command::FAILURE;
        }

        $auteur = $this->utilisateurs->findOneBy(['email' => $adresse]);
        if (null === $auteur) {
            // Une adresse qui ne désigne personne n'est pas la même erreur
            // qu'une adresse absente : sur un serveur, la seconde vient de
            // .env et la première d'une faute de frappe. On dit laquelle, et
            // on montre les comptes existants plutôt que de laisser chercher.
            $io->error(\sprintf('Aucun compte SISEP à l\'adresse « %s ».', $adresse));
            $this->afficherComptesPossibles($io);

            return Command::FAILURE;
        }

        // L'import s'appuie sur la sécurité (permissions, portée par
        // structure, validation directe) : en console il n'y a pas de
        // session, on en pose une au nom de l'auteur.
        $this->tokenStorage->setToken(new UsernamePasswordToken($auteur, 'main', $auteur->getRoles()));

        $definition = $this->service->definition('engagements');
        if (null === $definition) {
            $io->error("L'import « engagements » n'est pas enregistré.");

            return Command::FAILURE;
        }

        try {
            $lecture = $this->lecteur->lire($this->fichier($chemin), $definition->colonnes());
        } catch (ImportInvalideException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->section(\sprintf('%d lignes lues dans %s', \count($lecture['lignes']), basename($chemin)));
        $io->text(\sprintf('Écritures au nom de %s%s', $auteur->getEmail(), $simulation ? ' — simulation : tout est rejoué puis annulé' : ''));
        // Le statut d'arrivée dépend entièrement de ce compte : le dire
        // avant d'importer, pas après, parce que deux mille brouillons
        // inattendus se défont écran par écran.
        $io->text($this->validation->valideDirectement($auteur)
            ? 'Ce compte détient budget.validation_directe : les écritures seront validées dès l\'import, sous le verrou de la dotation.'
            : 'Ce compte ne détient pas budget.validation_directe (réservé au RSE) : les écritures arriveront EN BROUILLON, à valider en lot depuis « Écritures à valider ».');
        if ([] !== $lecture['colonnesIgnorees']) {
            $io->text('Colonnes ignorées : '.implode(', ', $lecture['colonnesIgnorees']));
        }

        // La simulation écrit pour de bon, dans une transaction annulée à la
        // fin : c'est le seul moyen d'annoncer le vrai bilan, puisque les
        // exercices ouverts et les dotations reconstituées changent le sort
        // des lignes qui suivent.
        $connexion = $this->em->getConnection();
        if ($simulation) {
            $connexion->beginTransaction();
        }

        try {
            if ((bool) $input->getOption('creer-exercices')) {
                $this->ouvrirExercices($lecture['lignes'], $io);
            }
            $annees = $this->anneesAReconstituer($input->getOption('dotations-reconstituees'));
            if (null !== $annees) {
                $this->reconstituerDotations($lecture['lignes'], $annees, $auteur, $io);
            }

            $rapport = $this->service->importer($definition, $this->fichier($chemin), false, true);
            $this->afficherBilan($rapport, $io);
            $this->afficherEtatDesEcritures($io);
        } finally {
            if ($simulation && $connexion->isTransactionActive()) {
                $connexion->rollBack();
                $this->em->clear();
            }
        }

        return Command::SUCCESS;
    }

    /**
     * null : ne rien reconstituer. [] : tous les exercices qui n'ont aucune
     * dotation. Sinon, les seules années nommées.
     *
     * @return list<int>|null
     */
    private function anneesAReconstituer(mixed $option): ?array
    {
        if (false === $option) {
            return null;
        }
        if (null === $option || '' === $option) {
            return [];
        }

        return array_values(array_map('intval', array_filter(array_map('trim', explode(',', (string) $option)))));
    }

    /**
     * Années du fichier absentes de SISEP. Un exercice se cale sur l'année
     * civile, comme ceux qu'ouvre l'import du PTBA.
     *
     * @param array<int, array<string, string|float|int|null>> $lignes
     */
    private function ouvrirExercices(array $lignes, SymfonyStyle $io): void
    {
        $projet = $this->projets->findOneBy([]);
        if (null === $projet) {
            $io->warning('Aucun projet en base : les exercices ne peuvent pas être ouverts.');

            return;
        }

        $ouverts = [];
        foreach ($this->annees($lignes) as $annee) {
            if (null !== $this->exercices->trouverParAnnee($projet, $annee)) {
                continue;
            }
            $exercice = new Exercice($projet, $annee, new \DateTimeImmutable("{$annee}-01-01"), new \DateTimeImmutable("{$annee}-12-31"));
            $this->em->persist($exercice);
            $ouverts[] = $annee;
        }

        if ([] === $ouverts) {
            return;
        }
        $this->em->flush();
        $io->text(\sprintf('Exercices ouverts : %s', implode(', ', $ouverts)));
    }

    /**
     * Dotations reconstituées, pour les seuls exercices qui n'en portent
     * aucune : le montant retenu est le total **net** du fichier sur la
     * ligne (annulations déduites), c'est-à-dire exactement ce que la
     * comptabilité a engagé cette année-là. Ni plus — une dotation plus
     * large laisserait croire à une marge qui n'a jamais été notifiée — ni
     * moins, sans quoi les écritures resteraient en brouillon.
     *
     * @param array<int, array<string, string|float|int|null>> $lignes
     * @param list<int>                                        $annees exercices visés ; vide = ceux qui n'ont aucune dotation
     */
    private function reconstituerDotations(array $lignes, array $annees, Utilisateur $auteur, SymfonyStyle $io): void
    {
        $projet = $this->projets->findOneBy([]);
        if (null === $projet) {
            return;
        }

        // Mêmes lignes retenues que l'import : les annulations appariées
        // n'entrent pas, donc elles ne comptent pas dans la dotation. Sans
        // cela, un négatif orphelin rabaisserait la dotation sous ce qui est
        // réellement importé, et les dernières lignes de la ligne
        // budgétaire resteraient en brouillon.
        // Un négatif que le RSE a déduit d'un engagement compte, lui : cet
        // engagement est importé au montant réduit.
        $extrait = $this->ajustements->preparer($lignes);
        $neutralisees = AnnulationsComptables::decrire($extrait->paires);

        /** @var array<string, array{0: Activite|SousActivite, 1: Exercice, 2: int}> $totaux */
        $totaux = [];
        $inconnus = [];
        foreach ($extrait->lignes as $numero => $v) {
            $code = LecteurFichierImport::texte($v['code'] ?? null);
            $libelleLigne = LecteurFichierImport::texte($v['ligne'] ?? null);
            $montant = AnnulationsComptables::montantSigne($v['montant'] ?? null);
            $annee = $this->annee($v);
            $decision = $extrait->ajustements[$numero] ?? null;
            $deduit = ActionAjustement::DEDUIRE === $decision?->getAction();
            if (null === $montant || ($montant <= 0 && !$deduit) || null === $annee || isset($neutralisees[$numero])) {
                continue;
            }

            if (null !== $code && null === $decision?->getCible() && !$this->rattachement->connait($code, $libelleLigne)) {
                $inconnus[$code] = true;

                continue;
            }
            $erreurs = [];
            $cible = $this->ajustements->cible($extrait, $numero, $erreurs);
            $exercice = $this->exercices->trouverParAnnee($projet, $annee);
            if (null === $cible || null === $exercice) {
                continue;
            }

            $cle = ($cible instanceof Activite ? 'a' : 'l').$cible->getId().'|'.$exercice->getId();
            $totaux[$cle] ??= [$cible, $exercice, 0];
            $totaux[$cle][2] += $montant;
        }

        $posees = 0;
        $montantPose = 0;
        foreach ($totaux as [$cible, $exercice, $total]) {
            if ($total <= 0 || null !== $this->dotations->trouverPourCibleExercice($cible, $exercice)) {
                continue;
            }
            // Hors années nommées, un exercice déjà doté fait foi : c'est
            // son PTBA qui dit le plafond, pas un extrait de la
            // comptabilité.
            $vise = [] === $annees ? !$this->exerciceDejaDote($exercice) : \in_array($exercice->getAnnee(), $annees, true);
            if (!$vise) {
                continue;
            }

            $dotation = new Dotation($cible, $exercice, Montant::fromFcfa($total), $auteur);
            $dotation->setCommentaireRevision(\sprintf(
                'Dotation reconstituée depuis l\'extrait de la comptabilité : total net engagé en %d, faute de PTBA chargé pour cet exercice. À réviser dès que le PTBA %d est connu.',
                $exercice->getAnnee(),
                $exercice->getAnnee(),
            ));
            $this->em->persist($dotation);
            ++$posees;
            $montantPose += $total;
        }

        if ($posees > 0) {
            $this->em->flush();
        }
        $io->text(\sprintf('Dotations reconstituées : %d pour %s', $posees, Montant::fromFcfa($montantPose)->formater()));
        if ([] !== $inconnus) {
            $io->text(\sprintf('Codes comptables sans ligne au PTBA, ignorés ici : %s', implode(', ', array_keys($inconnus))));
        }
    }

    /**
     * État des engagements après l'import, par exercice : combien sont
     * validés et comptent dans l'exécution, combien attendent encore une
     * dotation ou un valideur.
     */
    private function afficherEtatDesEcritures(SymfonyStyle $io): void
    {
        /** @var list<array{annee: int, statut: string, lignes: int, total: string}> $etat */
        $etat = $this->em->getConnection()->fetchAllAssociative(
            'SELECT x.annee, e.statut, COUNT(*) AS lignes, SUM(e.montant) AS total
             FROM engagements e JOIN exercices x ON x.id = e.exercice_id
             WHERE e.supprime_le IS NULL
             GROUP BY x.annee, e.statut ORDER BY x.annee, e.statut',
        );
        if ([] === $etat) {
            return;
        }

        $io->section('Engagements en base, par exercice');
        $io->table(
            ['Exercice', 'Statut', 'Lignes', 'Montant'],
            array_map(static fn (array $l) => [
                (string) $l['annee'],
                (string) $l['statut'],
                (string) $l['lignes'],
                Montant::fromFcfa((int) $l['total'])->formater(),
            ], $etat),
        );

        // Depuis que l'extrait porte les paiements, le bilan serait trompeur
        // sans eux : un import peut créer zéro engagement et des centaines de
        // dépenses, quand il ne fait qu'enrichir un historique déjà chargé.
        /** @var list<array{annee: int, statut: string, lignes: int, total: string}> $decaisse */
        $decaisse = $this->em->getConnection()->fetchAllAssociative(
            'SELECT x.annee, d.statut, COUNT(*) AS lignes, SUM(d.montant) AS total
             FROM depenses d
             JOIN engagements e ON e.id = d.engagement_id
             JOIN exercices x ON x.id = e.exercice_id
             WHERE d.supprime_le IS NULL
             GROUP BY x.annee, d.statut ORDER BY x.annee, d.statut',
        );
        if ([] === $decaisse) {
            return;
        }

        $io->section('Dépenses en base, par exercice de leur engagement');
        $io->table(
            ['Exercice', 'Statut', 'Lignes', 'Montant'],
            array_map(static fn (array $l) => [
                (string) $l['annee'],
                (string) $l['statut'],
                (string) $l['lignes'],
                Montant::fromFcfa((int) $l['total'])->formater(),
            ], $decaisse),
        );
    }

    private function exerciceDejaDote(Exercice $exercice): bool
    {
        return null !== $this->dotations->findOneBy(['exercice' => $exercice]);
    }

    /** @param array<string, mixed> $rapport */
    private function afficherBilan(array $rapport, SymfonyStyle $io): void
    {
        /** @var array<string, int> $resume */
        $resume = $rapport['resume'];
        $io->definitionList(
            ['Lignes' => (string) $resume['lignes']],
            ['Créées' => (string) $resume['creations']],
            ['Mises à jour (dépense rattachée)' => (string) $resume['misesAJour']],
            ['Déjà présentes' => (string) $resume['existantes']],
            ['Doublons' => (string) $resume['doublons']],
            ['Neutralisées (annulations appariées)' => (string) $resume['neutralisees']],
            ['Écartées à l\'import' => (string) $resume['ecartees']],
            ['Erreurs' => (string) $resume['erreurs']],
        );

        /** @var list<array{ligne: int, libelle: string, statut: string, messages: list<string>}> $lignes */
        $lignes = $rapport['lignes'];
        $erreurs = array_filter($lignes, static fn (array $l) => LigneImport::ERREUR === $l['statut']);
        if ([] === $erreurs) {
            return;
        }

        // Regroupées par message : sur un historique, la même cause revient
        // des dizaines de fois et la liste ligne à ligne est illisible.
        $parMessage = [];
        foreach ($erreurs as $ligne) {
            foreach ($ligne['messages'] as $message) {
                $parMessage[$message][] = $ligne['ligne'];
            }
        }
        arsort($parMessage);
        $io->section('Lignes refusées');
        foreach ($parMessage as $message => $numeros) {
            $io->text(\sprintf('%d × %s', \count($numeros), $message));
            $io->text(\sprintf('    lignes %s%s', implode(', ', \array_slice($numeros, 0, 15)), \count($numeros) > 15 ? '…' : ''));
        }
    }

    /**
     * @param array<int, array<string, string|float|int|null>> $lignes
     *
     * @return list<int>
     */
    private function annees(array $lignes): array
    {
        $annees = [];
        foreach ($lignes as $v) {
            $annee = $this->annee($v);
            if (null !== $annee) {
                $annees[$annee] = true;
            }
        }
        $liste = array_keys($annees);
        sort($liste);

        return $liste;
    }

    /** @param array<string, string|float|int|null> $valeurs */
    private function annee(array $valeurs): ?int
    {
        $erreurs = [];
        $annee = ReferentielsImport::entier($valeurs['exercice'] ?? null, 'Exercice', $erreurs, 2000, 2100);
        if (null !== $annee) {
            return $annee;
        }
        $date = ReferentielsImport::date($valeurs['date'] ?? null, 'Date', $erreurs)
            ?? ReferentielsImport::date($valeurs['dateOperation'] ?? null, 'Date', $erreurs);

        return null !== $date ? (int) $date->format('Y') : null;
    }

    /** Le lecteur d'import attend un fichier déposé : en console on le lui présente tel quel. */
    private function fichier(string $chemin): UploadedFile
    {
        return new UploadedFile($chemin, basename($chemin), null, null, true);
    }

    /**
     * Les comptes qui peuvent signer un import, le RSE d'abord : c'est lui
     * qui valide ses propres écritures, et sur un historique entier la
     * différence se compte en milliers de brouillons.
     */
    private function afficherComptesPossibles(SymfonyStyle $io): void
    {
        $comptes = [];
        foreach ($this->utilisateurs->findBy(['supprimeLe' => null], ['email' => 'ASC']) as $utilisateur) {
            $comptes[] = [
                $utilisateur->getEmail(),
                $this->validation->valideDirectement($utilisateur) ? 'valide ses imports' : 'imports en brouillon',
            ];
        }
        if ([] === $comptes) {
            return;
        }

        $io->text('Comptes existants :');
        $io->table(['Adresse', 'Statut des écritures importées'], $comptes);
    }
}
