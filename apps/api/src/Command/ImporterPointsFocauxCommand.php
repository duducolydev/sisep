<?php

declare(strict_types=1);

namespace App\Command;

use App\Classeur\Normalisation;
use App\Courriel\ServiceCourriel;
use App\Entity\PointFocal;
use App\Entity\Role;
use App\Entity\Structure;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurRole;
use App\Enum\TypeStructure;
use App\PointsFocaux\LecteurContacts;
use App\PointsFocaux\LigneContact;
use App\Repository\ActiviteRepository;
use App\Repository\PointFocalRepository;
use App\Repository\RoleRepository;
use App\Repository\SousActiviteRepository;
use App\Repository\StructureRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\String\ByteString;

/**
 * Charge les points focaux du PHASAOC depuis le classeur de contacts, et
 * rattache chaque ligne du PTBA à la structure qui en répond.
 *
 * À lancer après `app:ptba:importer` : le classeur désigne des structures et
 * des personnes pour des codes d'activité, qui doivent déjà exister. Les
 * codes inconnus sont signalés, jamais créés — une activité ne s'invente pas
 * depuis un annuaire.
 *
 * Trois écritures par ligne du classeur :
 *  - la structure responsable de la ligne concernée, que le PTBA seul ne
 *    donne pas. C'est elle qui porte la portée par structure, l'axe
 *    « sectoriel » de l'écran Exécution et le cercle des alertes
 *    trimestrielles : elle se charge même quand aucune personne n'est encore
 *    désignée, ce qui est le cas d'un quart des lignes ;
 *  - la fiche de point focal, rapprochée par (structure, nom), mise à jour
 *    plutôt que dupliquée quand la même personne répond de plusieurs lignes
 *    du PTBA (c'est fréquent) ;
 *  - avec `--comptes`, le compte de connexion de cette personne, rôle
 *    « Point focal de structure » en portée sur sa structure.
 *
 * Les structures absentes sont créées : le classeur fait entrer dans le
 * projet des directions sectorielles que le PTBA ne nomme pas. Leur type
 * est déduit de la tutelle — direction de l'ANSD, ou partenaire national —
 * et jamais réécrit sur une structure déjà connue, dont la classification a
 * pu être affinée à la main.
 */
#[AsCommand(
    name: 'app:points-focaux:importer',
    description: 'Importe les points focaux, la structure responsable de chaque ligne du PTBA, et au besoin leurs comptes',
)]
final class ImporterPointsFocauxCommand extends Command
{
    private const SIGLE_ANSD = 'ANSD';

    /** Unité de gestion du projet : ses points focaux sont l'équipe du PHASAOC elle-même. */
    private const SIGLE_UGP = 'UGP';

    private const ROLE_POINT_FOCAL = 'point_focal_structure';

    /** Longueur maximale du sigle en base. */
    private const LONGUEUR_SIGLE = 20;

    /** Longueurs des colonnes du compte, à ne pas dépasser. */
    private const LONGUEUR_NOM = 100;
    private const LONGUEUR_FONCTION = 120;

    /** Mots trop courants pour entrer dans un acronyme construit. */
    private const MOTS_VIDES = ['des', 'les', 'une', 'aux', 'pour', 'sur', 'par', 'avec'];

    /**
     * Objets créés pendant l'exécution, indexés pour être retrouvés sans
     * repasser par la base : tant que le flush n'a pas eu lieu, un
     * findOneBy() ne voit rien de ce que cette exécution vient de créer. Sans
     * ce cache, la même structure se recréerait à chaque ligne qui la cite —
     * et le classeur en cite certaines quinze fois.
     *
     * @var array<string, Structure>
     */
    private array $structuresVues = [];

    /** @var list<string> sigles des structures que cette exécution fait entrer dans le projet */
    private array $structuresCreees = [];

    /** @var array<string, array<string, PointFocal>> sigle de structure => clé du nom => fiche */
    private array $focauxVus = [];

    /** @var array<string, Utilisateur> adresse => compte */
    private array $comptesVus = [];

    /** @var array<string, int> */
    private array $bilan = [
        'focauxCrees' => 0,
        'focauxMaj' => 0,
        'comptesCrees' => 0,
        'comptesExistants' => 0,
        'fichesRattachees' => 0,
    ];

    /**
     * Codes déjà rattachés, pour que le bilan compte des lignes du PTBA et
     * non des désignations : une ligne confiée à trois personnes ne s'est pas
     * rattachée trois fois.
     *
     * @var array<string, true>
     */
    private array $lignesRattachees = [];

    /** @var array<string, true> */
    private array $activitesRattachees = [];

    /** @var array<string, true> empreinte déjà traitée */
    private array $rattachementsFaits = [];

    /** @var list<array{0: string, 1: string, 2: string, 3: string}> nom, adresse, mot de passe, courriel */
    private array $identifiants = [];

    /** @var array<string, string> empreinte => « code — libellé » de ligne non retrouvée dans le PTBA */
    private array $lignesNonRetrouvees = [];

    /** @var array<string, string> empreinte => « code — libellé » sans activité correspondante */
    private array $codesInconnus = [];

    /** @var list<string> adresses écartées parce qu'elles ne sont pas des adresses */
    private array $adressesInvalides = [];

    public function __construct(
        private readonly LecteurContacts $lecteur,
        private readonly StructureRepository $structures,
        private readonly PointFocalRepository $pointsFocaux,
        private readonly ActiviteRepository $activites,
        private readonly SousActiviteRepository $sousActivites,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly RoleRepository $roles,
        private readonly UserPasswordHasherInterface $hacheur,
        private readonly ServiceCourriel $courriels,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('fichier', InputArgument::REQUIRED, 'Classeur .xlsx des contacts des points focaux')
            ->addOption('feuille', null, InputOption::VALUE_REQUIRED, 'Onglet à lire (défaut : le premier)')
            ->addOption('comptes', null, InputOption::VALUE_NONE, 'Ouvre un compte de connexion aux points focaux qui ont une adresse et n\'en ont pas encore')
            ->addOption('notifier', null, InputOption::VALUE_NONE, 'Envoie à chaque compte créé son mot de passe temporaire par courriel (exige --comptes)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Analyse le classeur et affiche le bilan sans rien écrire');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $simulation = (bool) $input->getOption('dry-run');
        $comptes = (bool) $input->getOption('comptes');
        $notifier = (bool) $input->getOption('notifier');

        if ($notifier && !$comptes) {
            $io->error('--notifier n\'a de sens qu\'avec --comptes : sans ouverture de compte, il n\'y a pas de mot de passe à envoyer.');

            return Command::INVALID;
        }

        $rolePointFocal = null;
        if ($comptes) {
            $rolePointFocal = $this->roles->findOneBy(['code' => self::ROLE_POINT_FOCAL]);
            if (null === $rolePointFocal) {
                $io->error(\sprintf('Rôle « %s » introuvable : charger le référentiel applicatif avant d\'ouvrir des comptes.', self::ROLE_POINT_FOCAL));

                return Command::FAILURE;
            }
        }

        /** @var string $fichier */
        $fichier = $input->getArgument('fichier');
        $feuille = $input->getOption('feuille');

        try {
            $contacts = $this->lecteur->lire($fichier, \is_string($feuille) && '' !== $feuille ? $feuille : null);
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $personnes = \count(array_filter($contacts, static fn (LigneContact $c) => null !== $c->nomComplet));
        $io->section(\sprintf(
            '%d ligne(s) du PTBA lues dans %s, dont %d désignant une personne',
            \count($contacts),
            basename($fichier),
            $personnes,
        ));

        foreach ($contacts as $contact) {
            $structure = $this->structure($contact->structure, $simulation);

            if (null !== $contact->nomComplet) {
                $focal = $this->pointFocal($contact, $structure, $simulation);
                if (null !== $rolePointFocal) {
                    $this->compte($focal, $contact, $structure, $rolePointFocal, $notifier, $simulation);
                }
            }

            $this->rattacher($contact, $structure);
        }

        if (!$simulation) {
            $this->em->flush();
        }

        $lignesDefinition = [
            ['Structures créées' => (string) \count($this->structuresCreees)],
            ['Points focaux créés' => (string) $this->bilan['focauxCrees']],
            ['Points focaux mis à jour' => (string) $this->bilan['focauxMaj']],
            ['Lignes du PTBA rattachées' => (string) \count($this->lignesRattachees)],
            ['Activités rattachées' => (string) \count($this->activitesRattachees)],
        ];
        if ($comptes) {
            $lignesDefinition[] = ['Comptes ouverts' => (string) $this->bilan['comptesCrees']];
            $lignesDefinition[] = ['Comptes déjà ouverts' => (string) $this->bilan['comptesExistants']];
            $lignesDefinition[] = ['Fiches reliées à un compte' => (string) $this->bilan['fichesRattachees']];
        }
        $io->definitionList(...$lignesDefinition);

        if ([] !== $this->structuresCreees) {
            // Nommées, et pas seulement comptées : le sigle est déduit de
            // l'intitulé du classeur, et une coquille à la source (« Minsitère
            // Tourisme ») devient un sigle qu'il faut corriger à l'écran.
            $io->text(\sprintf('Structures entrées dans le projet : %s', implode(', ', $this->structuresCreees)));
            $io->newLine();
        }

        if ([] !== $this->identifiants) {
            // Même règle qu'à la création d'un compte depuis l'administration :
            // le mot de passe temporaire est affiché une seule fois, et reste
            // le seul recours si le courriel n'arrive pas (boîte pleine,
            // filtre anti-spam). Il n'est plus jamais consultable ensuite.
            $io->section('Mots de passe temporaires — à transmettre puis à oublier');
            $io->table(
                ['Point focal', 'Identifiant', 'Mot de passe temporaire', 'Courriel'],
                $this->identifiants,
            );
        }

        if ([] !== $this->adressesInvalides) {
            $io->warning(\sprintf(
                "%d adresse(s) du classeur ne sont pas des adresses électroniques — fiche créée, compte non ouvert :\n- %s",
                \count($this->adressesInvalides),
                implode("\n- ", $this->adressesInvalides),
            ));
        }

        if ([] !== $this->lignesNonRetrouvees) {
            $io->warning(\sprintf(
                "%d libellé(s) de ligne introuvables sous leur activité — la structure est posée sur l'activité, pas sur la ligne :\n- %s\n"
                .'Le classeur et le PTBA ne nomment pas ces lignes pareil : rapprocher les deux libellés, ou désigner la structure depuis l\'écran de l\'activité.',
                \count($this->lignesNonRetrouvees),
                implode("\n- ", $this->lignesNonRetrouvees),
            ));
        }

        if ([] !== $this->codesInconnus) {
            $io->warning(\sprintf(
                "%d code(s) du classeur sans correspondance dans le PTBA chargé — point focal créé, mais aucune ligne rattachée :\n- %s\n"
                .'Vérifier que le PTBA de la bonne année est importé.',
                \count($this->codesInconnus),
                implode("\n- ", $this->codesInconnus),
            ));
        }

        if ($simulation) {
            $io->note("Simulation (--dry-run) : aucune écriture n'a été faite.");

            return Command::SUCCESS;
        }

        if ($comptes) {
            $io->note('Les comptes ouverts ici ne portent que le rôle « Point focal de structure ». Tout autre rôle — coordination, suivi-évaluation, administration — s\'attribue depuis Administration › Utilisateurs.');
        }

        $io->success('Points focaux importés.');

        return Command::SUCCESS;
    }

    private function structure(string $intitule, bool $simulation): Structure
    {
        $sigle = $this->sigle($intitule);
        if (isset($this->structuresVues[$sigle])) {
            return $this->structuresVues[$sigle];
        }

        $structure = $this->structures->findOneBy(['sigle' => $sigle]);
        if (null === $structure) {
            $structure = new Structure($sigle, $intitule, $this->type($intitule));
            if (!$simulation) {
                $this->em->persist($structure);
            }
            $this->structuresCreees[] = $sigle;
        }

        return $this->structuresVues[$sigle] = $structure;
    }

    private function pointFocal(LigneContact $contact, Structure $structure, bool $simulation): PointFocal
    {
        $nomComplet = (string) $contact->nomComplet;
        $existant = $this->trouverFiche($structure, $nomComplet);

        if (null === $existant) {
            // Faute de titre dans le classeur, la fonction dit ce que la
            // personne fait pour le projet : elle est le point focal de sa
            // structure. Un titre explicite, quand le classeur en donne un,
            // l'emporte.
            $existant = new PointFocal($structure, $nomComplet, $contact->fonction ?? 'Point focal PHASAOC');
            if (!$simulation) {
                $this->em->persist($existant);
            }
            ++$this->bilan['focauxCrees'];
        } else {
            if (null !== $contact->fonction) {
                $existant->setFonction($contact->fonction);
            }
            ++$this->bilan['focauxMaj'];
        }

        $this->focauxVus[$structure->getSigle()][Normalisation::cle($nomComplet)] = $existant;

        // Le classeur fait foi sur les coordonnées : c'est sa raison d'être.
        if (null !== $contact->telephone) {
            $existant->setTelephone($contact->telephone);
        }
        if (null !== $contact->email) {
            $existant->setEmail($contact->email);
        }

        return $existant;
    }

    /**
     * Fiche de la même personne dans la même structure, déjà en base ou créée
     * plus tôt dans cette exécution.
     *
     * Le rapprochement est plus large qu'une égalité de nom : le classeur
     * écrit la même personne « Adjibou Oppa Barry » sur une ligne et « Oppa
     * BARRY » sur la suivante. Un nom entièrement contenu dans un autre, dans
     * la même structure, est la même personne — l'inverse (deux homonymes
     * partiels dans une même direction) ne s'est jamais vu, et une fiche
     * dupliquée se paie en coordonnées qui divergent.
     */
    private function trouverFiche(Structure $structure, string $nomComplet): ?PointFocal
    {
        foreach ($this->focauxVus[$structure->getSigle()] ?? [] as $candidat) {
            if ($this->memePersonne($candidat->getNomComplet(), $nomComplet)) {
                return $candidat;
            }
        }

        foreach ($this->pointsFocaux->findBy(['structure' => $structure]) as $candidat) {
            if ($this->memePersonne($candidat->getNomComplet(), $nomComplet)) {
                return $candidat;
            }
        }

        return null;
    }

    private function memePersonne(string $gauche, string $droite): bool
    {
        $cleGauche = Normalisation::cle($gauche);
        $cleDroite = Normalisation::cle($droite);
        if ($cleGauche === $cleDroite) {
            return true;
        }

        $motsGauche = array_filter(explode(' ', $cleGauche));
        $motsDroite = array_filter(explode(' ', $cleDroite));
        $communs = array_intersect($motsGauche, $motsDroite);
        if (\count($communs) < 2) {
            return false;
        }

        return \count($communs) === \count($motsGauche) || \count($communs) === \count($motsDroite);
    }

    /**
     * Ouvre, ou retrouve, le compte de connexion du point focal et le relie à
     * sa fiche.
     *
     * Un compte qui existe déjà n'est que relié : ses rôles ne sont pas
     * touchés. Un annuaire n'a pas à élargir les droits de quelqu'un — le
     * coordonnateur ou le RSE y figurent au titre de l'UGP, et se verraient
     * sinon ajouter une portée par structure que personne n'a décidée.
     */
    private function compte(
        PointFocal $focal,
        LigneContact $contact,
        Structure $structure,
        Role $role,
        bool $notifier,
        bool $simulation,
    ): void {
        $email = mb_strtolower(trim((string) $contact->email));
        if ('' === $email) {
            return;
        }
        if (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $this->adressesInvalides[] = \sprintf('%s — %s', $focal->getNomComplet(), $email);

            return;
        }

        $utilisateur = $this->comptesVus[$email] ?? $this->utilisateurs->findOneBy(['email' => $email]);

        if (null === $utilisateur) {
            [$nom, $prenom] = $this->separerNom($focal->getNomComplet());
            $utilisateur = new Utilisateur($email, '', $nom, $prenom);
            $utilisateur->setFonction(mb_substr($focal->getFonction(), 0, self::LONGUEUR_FONCTION));
            $utilisateur->setStructure($structure);
            $utilisateur->setMembrePhasaoc(self::SIGLE_UGP === $structure->getSigle());

            if (!$simulation) {
                $motDePasse = ByteString::fromRandom(20)->toString();
                $utilisateur->setMotDePasseHash($this->hacheur->hashPassword($utilisateur, $motDePasse));
                $this->em->persist($utilisateur);
                $this->em->persist(new UtilisateurRole($utilisateur, $role, $structure));

                $courriel = $notifier ? $this->courriels->compteCree($utilisateur, $motDePasse) : null;
                $this->identifiants[] = [
                    $utilisateur->getNomComplet(),
                    $email,
                    $motDePasse,
                    match ($courriel) {
                        true => 'envoyé',
                        false => 'échec',
                        null => 'non envoyé',
                    },
                ];
            }

            ++$this->bilan['comptesCrees'];
        } elseif (!isset($this->comptesVus[$email])) {
            ++$this->bilan['comptesExistants'];
        }

        $this->comptesVus[$email] = $utilisateur;

        if (null === $focal->getUtilisateur()) {
            $focal->setUtilisateur($utilisateur);
            ++$this->bilan['fichesRattachees'];
        }
    }

    /**
     * « Adjibou Oppa Barry » → nom « Barry », prénoms « Adjibou Oppa ».
     *
     * Le classeur écrit les prénoms d'abord, le nom en dernier — convention
     * tenue sur les 46 personnes qu'il nomme. Un nom d'un seul mot devient le
     * nom, sans prénom.
     *
     * @return array{0: string, 1: string} nom, prénom
     */
    private function separerNom(string $nomComplet): array
    {
        $mots = array_values(array_filter(preg_split('/\s+/u', trim($nomComplet)) ?: []));
        if (\count($mots) < 2) {
            return [mb_substr($nomComplet, 0, self::LONGUEUR_NOM), ''];
        }

        $nom = (string) array_pop($mots);

        return [
            mb_substr($nom, 0, self::LONGUEUR_NOM),
            mb_substr(implode(' ', $mots), 0, self::LONGUEUR_NOM),
        ];
    }

    /**
     * Rattache la structure à la ligne du PTBA désignée par le code.
     *
     * Le classeur désigne des lignes à quatre niveaux (« 1.2.2.1 »), qui sont
     * des sous-activités ; l'activité porteuse (« 1.2.2 ») reçoit la même
     * structure tant qu'elle porte encore celle posée par défaut à l'import
     * du PTBA — une activité dont plusieurs sous-activités relèvent de
     * directions différentes garde donc la première rencontrée, ce que le
     * bilan ne cache pas.
     *
     * Une ligne dont le libellé ne se retrouve pas sous son activité est
     * signalée : la structure arrive alors sur l'activité seule, et c'est à
     * vérifier plutôt qu'à deviner.
     */
    private function rattacher(LigneContact $contact, Structure $structure): void
    {
        // Empreinte de la désignation, et non du seul code : le classeur
        // range deux lignes du PTBA sous le même code (« 1.2.3.3 » porte l'EDS
        // continue et l'enquête MICS), et les deux doivent se rattacher. La
        // même désignation répétée — une ligne confiée à trois personnes —
        // ne se traite en revanche qu'une fois.
        $empreinte = $contact->code.'|'.$structure->getSigle().'|'.Normalisation::cle($contact->libelleActivite);
        if (isset($this->rattachementsFaits[$empreinte])) {
            return;
        }
        $this->rattachementsFaits[$empreinte] = true;
        $designation = \sprintf('%s — %s', $contact->code, $contact->libelleActivite);

        $activite = $this->activites->findOneBy(['code' => $contact->code]);
        if (null !== $activite) {
            $activite->setStructureResponsable($structure);
            $this->activitesRattachees[$empreinte] = true;

            return;
        }

        $position = strrpos($contact->code, '.');
        $codeParent = false === $position ? null : substr($contact->code, 0, $position);
        $parente = null !== $codeParent ? $this->activites->findOneBy(['code' => $codeParent]) : null;
        if (null === $parente) {
            $this->codesInconnus[$empreinte] = $designation;

            return;
        }

        $libelle = Normalisation::cle($contact->libelleActivite);
        $trouvee = false;
        foreach ($this->sousActivites->findBy(['activite' => $parente]) as $sousActivite) {
            if (Normalisation::cle($sousActivite->getLibelle()) === $libelle) {
                $sousActivite->setStructureResponsable($structure);
                $trouvee = true;
            }
        }

        if (self::SIGLE_ANSD === $parente->getStructureResponsable()->getSigle()) {
            $parente->setStructureResponsable($structure);
        }

        if ($trouvee) {
            $this->lignesRattachees[$empreinte] = true;
        } else {
            $this->lignesNonRetrouvees[$empreinte] = $designation;
        }
    }

    /**
     * Sigle d'une structure décrite « Tutelle / Direction » : la direction
     * quand elle tient en base, la tutelle sinon, et en dernier recours un
     * acronyme construit sur ses initiales.
     */
    private function sigle(string $intitule): string
    {
        $parties = array_map('trim', explode('/', $intitule));
        $tutelle = $parties[0];
        $direction = \count($parties) > 1 ? (string) end($parties) : '';

        // « DAGRH &Direction Général & ENSAE » : plusieurs services dans une
        // cellule, on retient le premier, seul rattachement sûr.
        $candidat = '' !== $direction ? trim(explode('&', $direction)[0]) : '';

        if ('' !== $candidat && mb_strlen($candidat) <= self::LONGUEUR_SIGLE) {
            return $candidat;
        }
        if (mb_strlen($tutelle) <= self::LONGUEUR_SIGLE) {
            return $tutelle;
        }

        return mb_substr($this->acronyme('' !== $candidat ? $candidat : $tutelle), 0, self::LONGUEUR_SIGLE);
    }

    private function acronyme(string $valeur): string
    {
        $mots = preg_split("/[\s'’\-,]+/u", Normalisation::cle($valeur)) ?: [];
        $initiales = '';
        foreach ($mots as $mot) {
            if (mb_strlen($mot) >= 3 && !\in_array(mb_strtolower($mot), self::MOTS_VIDES, true)) {
                $initiales .= mb_substr($mot, 0, 1);
            }
        }

        return '' !== $initiales ? $initiales : mb_substr(Normalisation::cle($valeur), 0, self::LONGUEUR_SIGLE);
    }

    private function type(string $intitule): TypeStructure
    {
        // L'unité de gestion du projet est une cellule, pas une direction :
        // elle n'existe que le temps du PHASAOC. Le classeur l'écrit tantôt
        // « UGP », tantôt « ANSD / UGP ».
        if (self::SIGLE_UGP === $this->sigle($intitule)) {
            return TypeStructure::CELLULE_ANSD;
        }

        $tutelle = Normalisation::cle(explode('/', $intitule)[0]);

        return self::SIGLE_ANSD === $tutelle ? TypeStructure::DIRECTION_ANSD : TypeStructure::PARTENAIRE_NATIONAL;
    }
}
