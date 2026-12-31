<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Amorcage\ReferentielApplicatif;
use App\Entity\Activite;
use App\Entity\AjustementImport;
use App\Entity\Composante;
use App\Entity\CorrespondanceComptable;
use App\Entity\Dotation;
use App\Entity\Engagement;
use App\Entity\Exercice;
use App\Entity\Projet;
use App\Entity\SousActivite;
use App\Entity\SousComposante;
use App\Entity\Structure;
use App\Entity\Utilisateur;
use App\Enum\ActionAjustement;
use App\Enum\StatutEcriture;
use App\Enum\TypeStructure;
use App\Import\IdentiteLigneImport;
use App\Repository\DotationRepository;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Chargement de l'historique des engagements depuis l'extrait de la
 * comptabilité de l'ANSD : trois exercices, des codes à cinq chiffres au
 * lieu des codes du PTBA, aucune référence de marché, des annulations en
 * négatif, et deux années sans PTBA chargé.
 *
 * Ce que le test verrouille : l'exercice manquant s'ouvre, la dotation
 * reconstituée couvre exactement ce qui est importé, le RSE valide ses
 * imports sous le plafond, et relancer la commande ne duplique rien.
 */
final class ImportEngagementsCommandTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private string $fichier = '';

    protected function tearDown(): void
    {
        if ('' !== $this->fichier && is_file($this->fichier)) {
            unlink($this->fichier);
        }
        if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
        parent::tearDown();
    }

    public function testChargeLHistoriqueEnOuvrantLExerciceEtEnReconstituantLaDotation(): void
    {
        $tester = $this->demarrer();

        try {
            $tester->execute([
                'fichier' => $this->fichier,
                '--auteur' => 'rse.extrait@example.test',
                '--creer-exercices' => true,
                '--dotations-reconstituees' => '2024',
            ]);
            $tester->assertCommandIsSuccessful();
            $this->em->clear();

            // 2024 n'existait pas : la commande l'ouvre sur l'année civile.
            $exercice2024 = $this->em->getRepository(Exercice::class)->findOneBy(['annee' => 2024]);
            self::assertNotNull($exercice2024, "L'exercice antérieur absent de SISEP est ouvert.");

            // La dotation reconstituée vaut le net importé : 900 000 de
            // charges, moins les 100 000 annulés en cours de route.
            $activite = $this->em->getRepository(Activite::class)->findOneBy(['code' => '4.1.1']);
            self::assertNotNull($activite);
            $dotation = static::getContainer()->get(DotationRepository::class)->trouverPourCibleExercice($activite, $exercice2024);
            self::assertNotNull($dotation, 'Un exercice sans PTBA reçoit une dotation reconstituée.');
            self::assertSame(900_000, $dotation->getMontant()->versFcfa());
            self::assertStringContainsString('reconstituée', (string) $dotation->getCommentaireRevision(), 'La dotation dit d\'où elle vient.');

            $engagements = $this->em->getRepository(Engagement::class)->findBy(['exercice' => $exercice2024]);
            self::assertCount(3, $engagements, "L'annulation et la charge qu'elle efface n'entrent ni l'une ni l'autre.");
            foreach ($engagements as $engagement) {
                self::assertSame(StatutEcriture::VALIDE, $engagement->getStatut(), 'Le RSE valide ses propres imports.');
                self::assertNull($engagement->getReferenceMarche(), "L'extrait de la comptabilité n'en porte aucune.");
            }
            self::assertSame(900_000, array_sum(array_map(static fn (Engagement $e) => $e->getMontant()->versFcfa(), $engagements)));

            // Deux lignes rigoureusement identiques sont deux engagements.
            $timbres = array_filter($engagements, static fn (Engagement $e) => 200 === $e->getMontant()->versFcfa());
            self::assertCount(2, $timbres);

            $sortie = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
            self::assertStringContainsString('Neutralisées (annulations appariées) 2', $sortie);
            self::assertStringContainsString('sans ligne budgétaire connue', $sortie, 'Un code hors table est listé, jamais rattaché au plus ressemblant.');

            // Relancée sur le même fichier, la commande ne crée rien.
            $tester->execute([
                'fichier' => $this->fichier,
                '--auteur' => 'rse.extrait@example.test',
                '--creer-exercices' => true,
                '--dotations-reconstituees' => '2024',
            ]);
            $tester->assertCommandIsSuccessful();
            $this->em->clear();
            self::assertCount(3, $this->em->getRepository(Engagement::class)->findBy(['exercice' => $exercice2024]));
            self::assertStringContainsString('Déjà présentes 3', (string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
        } finally {
            $this->rollback();
        }
    }

    /**
     * Un code associé à l'écran par le RSE vaut aussi pour la commande : la
     * dotation reconstituée doit couvrir ce que l'import retient, sans quoi
     * ces lignes resteraient en brouillon.
     */
    public function testUnCodeAssocieALEcranCompteDansLaDotationReconstituee(): void
    {
        $tester = $this->demarrer();

        try {
            $activite = $this->em->getRepository(Activite::class)->findOneBy(['code' => '4.1.1']);
            $auteur = $this->em->getRepository(Utilisateur::class)->findOneBy(['email' => 'rse.extrait@example.test']);
            self::assertNotNull($activite);
            self::assertNotNull($auteur);
            $this->em->persist(new CorrespondanceComptable('12221', $activite, 'Analyse approfondie', $auteur));
            $this->em->flush();

            $tester->execute([
                'fichier' => $this->fichier,
                '--auteur' => 'rse.extrait@example.test',
                '--creer-exercices' => true,
                '--dotations-reconstituees' => '2024',
            ]);
            $tester->assertCommandIsSuccessful();
            $this->em->clear();

            $exercice = $this->em->getRepository(Exercice::class)->findOneBy(['annee' => 2024]);
            $engagements = $this->em->getRepository(Engagement::class)->findBy(['exercice' => $exercice]);
            self::assertCount(4, $engagements, 'La ligne du code associé entre avec les trois autres.');
            $total = array_sum(array_map(static fn (Engagement $e) => $e->getMontant()->versFcfa(), $engagements));
            $dotation = $this->em->getRepository(Dotation::class)->findOneBy(['exercice' => $exercice]);
            self::assertNotNull($dotation);
            self::assertSame($total, $dotation->getMontant()->versFcfa());
            foreach ($engagements as $engagement) {
                self::assertSame(StatutEcriture::VALIDE, $engagement->getStatut());
            }
        } finally {
            $this->rollback();
        }
    }

    /**
     * Les décisions prises ligne par ligne à l'écran valent aussi ici : la
     * paire séparée rend sa ligne positive, et la dotation la couvre.
     */
    public function testUnePaireSepareeALEcranCompteDansLaDotationReconstituee(): void
    {
        $tester = $this->demarrer();

        try {
            $auteur = $this->em->getRepository(Utilisateur::class)->findOneBy(['email' => 'rse.extrait@example.test']);
            self::assertNotNull($auteur);
            $annulation = IdentiteLigneImport::numeroter([[
                'code' => '41116', 'ligne' => 'Gestion programme', 'exercice' => '2024', 'date' => '28/02/2024',
                'nature' => 'Atelier', 'montant' => '-100000', 'observations' => 'ANNULATION CHARGE ATELIER',
            ]])[0];
            $this->em->persist(new AjustementImport($annulation, ActionAjustement::SEPARER, 'Séparée.', $auteur));
            $this->em->flush();

            $tester->execute([
                'fichier' => $this->fichier,
                '--auteur' => 'rse.extrait@example.test',
                '--creer-exercices' => true,
                '--dotations-reconstituees' => '2024',
            ]);
            $tester->assertCommandIsSuccessful();
            $this->em->clear();

            $dotation = $this->em->getRepository(Dotation::class)->findOneBy([]);
            self::assertSame(1_000_000, $dotation?->getMontant()->versFcfa());
            $atelier = $this->em->getRepository(Engagement::class)->findOneBy(['observations' => 'ATELIER ANNULE']);
            self::assertSame(StatutEcriture::VALIDE, $atelier?->getStatut());
        } finally {
            $this->rollback();
        }
    }

    public function testLaSimulationNEcritRien(): void
    {
        $tester = $this->demarrer();

        try {
            $tester->execute([
                'fichier' => $this->fichier,
                '--auteur' => 'rse.extrait@example.test',
                '--creer-exercices' => true,
                '--dotations-reconstituees' => '2024',
                '--dry-run' => true,
            ]);
            $tester->assertCommandIsSuccessful();
            $this->em->clear();

            // Le bilan est celui d'un import réel — exercice ouvert et
            // dotation posée comprises — mais la transaction est annulée.
            $sortie = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
            self::assertStringContainsString('Créées 3', $sortie);
            self::assertStringContainsString('Dotations reconstituées : 1', $sortie);
            self::assertNull($this->em->getRepository(Exercice::class)->findOneBy(['annee' => 2024]));
            self::assertCount(0, $this->em->getRepository(Engagement::class)->findAll());
        } finally {
            $this->rollback();
        }
    }

    private function demarrer(): CommandTester
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        $referentiel = $container->get(ReferentielApplicatif::class);
        $roles = $referentiel->semerRoles($referentiel->semerPermissions());

        $auteur = new Utilisateur('rse.extrait@example.test', 'temp', 'Extrait', 'RSE');
        $auteur->setMotDePasseHash('indifferent');
        $this->em->persist($auteur);
        $this->em->persist(new \App\Entity\UtilisateurRole($auteur, $roles['responsable_suivi_evaluation'], null));

        $structure = new Structure('CMD-T', 'Structure extrait', TypeStructure::DIRECTION_ANSD);
        $this->em->persist($structure);

        $projet = new Projet('TESTCMD', 'Projet extrait', 'Banque mondiale', new \DateTimeImmutable('2024-01-01'), new \DateTimeImmutable('2028-12-31'));
        $this->em->persist($projet);

        // La hiérarchie réelle visée par les codes comptables : 41111 et
        // consorts tombent sur l'activité 4.1.1, qui ne porte aucune ligne.
        $composante = new Composante($projet, '4', 'Gestion de projet et suivi-évaluation');
        $this->em->persist($composante);
        $sousComposante = new SousComposante($composante, '4.1', 'ONS pour la gestion du programme');
        $this->em->persist($sousComposante);
        $this->em->persist(new Activite($sousComposante, '4.1.1', 'Gestion programme', $structure));

        // Et une activité à lignes, pour vérifier qu'un code départage bien
        // la ligne visée.
        $composante2 = new Composante($projet, '1', "Soutenir l'harmonisation");
        $this->em->persist($composante2);
        $sousComposante2 = new SousComposante($composante2, '1.2', 'Statistiques démographiques');
        $this->em->persist($sousComposante2);
        $activite = new Activite($sousComposante2, '1.2.3', "Système d'enquête sur la population active", $structure);
        $this->em->persist($activite);
        $this->em->persist(new SousActivite($activite, 'ENES'));
        $this->em->persist(new SousActivite($activite, 'Enquête MICS'));

        $this->em->flush();

        $this->fichier = $this->classeur([
            ['Composante', 'Sous-composante', 'Activité', 'Code', 'Ligne', 'Oppération', "Date de l'oppération", 'Exercice', 'Nature', 'Montant (FCFA)', "Date d'engagement", 'Engagement : Référence marché (optionnel)'],
            ['4 - Gestion', '41 - ONS', '411 - Gestion du programme', '41111', 'Gestion programme', 'SALAIRES JANVIER', '15/01/2024', '2024', 'Salaires', '899600', '15/01/2024', ''],
            ['4 - Gestion', '41 - ONS', '411 - Gestion du programme', '41115', 'Gestion programme', "DROITS D'ENREGISTREMENT-TIMBRE", '20/01/2024', '2024', 'Fournitures / services ', '200', '20/01/2024', ''],
            ['4 - Gestion', '41 - ONS', '411 - Gestion du programme', '41115', 'Gestion programme', "DROITS D'ENREGISTREMENT-TIMBRE", '20/01/2024', '2024', 'Fournitures / services ', '200', '20/01/2024', ''],
            ['4 - Gestion', '41 - ONS', '411 - Gestion du programme', '41116', 'Gestion programme', 'ATELIER ANNULE', '05/02/2024', '2024', 'Atelier', '100000', '05/02/2024', ''],
            ['4 - Gestion', '41 - ONS', '411 - Gestion du programme', '41116', 'Gestion programme', 'ANNULATION CHARGE ATELIER', '28/02/2024', '2024', 'Atelier', '-100000', '28/02/2024', ''],
            // Code absent de la table : refusé, jamais rattaché d'office.
            ['1 - Harmonisation', '12 - Démographie', '122 - Ménages', '12221', "Analyse approfondie de l'enquête harmonisée", 'ETUDE', '10/03/2024', '2024', 'Frais de mission', '50000', '10/03/2024', ''],
        ]);

        $application = new Application(self::$kernel);

        return new CommandTester($application->find('app:budget:importer-engagements'));
    }

    /** @param list<list<string>> $lignes */
    private function classeur(array $lignes): string
    {
        $classeur = new Spreadsheet();
        $classeur->getActiveSheet()->setTitle('Données');
        $classeur->getActiveSheet()->fromArray($lignes, null, 'A1', true);
        $chemin = (string) tempnam(sys_get_temp_dir(), 'sisep_engagements_');
        rename($chemin, $chemin .= '.xlsx');
        (new Xlsx($classeur))->save($chemin);

        return $chemin;
    }

    private function rollback(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
    }
}
