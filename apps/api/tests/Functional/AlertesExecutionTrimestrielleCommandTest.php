<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Alerte\RetardsTrimestriels;
use App\Amorcage\ReferentielApplicatif;
use App\Entity\Activite;
use App\Entity\Composante;
use App\Entity\Depense;
use App\Entity\Dotation;
use App\Entity\Engagement;
use App\Entity\Exercice;
use App\Entity\Parametre;
use App\Entity\Projet;
use App\Entity\SousActivite;
use App\Entity\SousComposante;
use App\Entity\Structure;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurRole;
use App\Enum\NatureEngagement;
use App\Enum\TypeStructure;
use App\ValueObject\Montant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/**
 * Alertes d'exécution budgétaire par trimestre (demande de l'UGP du
 * 31/12/2026) : dépense très faible au regard de la dotation du trimestre, et
 * trimestre qui se termine sur des engagements non payés.
 *
 * Deux cercles de destinataires, et c'est le point : le sectoriel responsable
 * reçoit ses propres lignes, le pilotage reçoit l'ensemble. Jusqu'ici, aucun
 * des deux n'était prévenu.
 *
 * Le test ne dépend pas de la date du jour. Il lit le trimestre en cours comme
 * le fait la commande, puis règle le palier sur le nombre de jours qui restent
 * réellement : la tâche est quotidienne, elle doit se taire les autres jours,
 * et un test calé sur « le 30 du mois » ne vaudrait qu'une fois par trimestre.
 */
final class AlertesExecutionTrimestrielleCommandTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    private EntityManagerInterface $em;

    protected function tearDown(): void
    {
        $this->rollback();
        parent::tearDown();
    }

    public function testLeSectorielEtLePilotageSontPrevenusDuRetard(): void
    {
        $tester = $this->demarrer(palierDuJour: true);

        try {
            $tester->execute([]);
            $tester->assertCommandIsSuccessful();

            $sujets = [];
            $corps = [];
            foreach (self::getMailerMessages() as $message) {
                self::assertInstanceOf(Email::class, $message);
                foreach ($message->getTo() as $adresse) {
                    $sujets[$adresse->getAddress()] = (string) $message->getSubject();
                    $corps[$adresse->getAddress()] = (string) $message->getHtmlBody();
                }
            }

            // Le sectoriel, sur son adresse de structure, avec son sigle au sujet.
            self::assertArrayHasKey('dsds@example.test', $sujets);
            self::assertStringContainsString('à rattraper (DSDS)', $sujets['dsds@example.test']);
            self::assertStringContainsString('RNOCB', $corps['dsds@example.test']);
            self::assertStringContainsString('Dépense faible', $corps['dsds@example.test']);
            // En fin de trimestre, le reliquat d'engagements non payés aussi.
            self::assertStringContainsString('Engagé non décaissé', $corps['dsds@example.test']);
            self::assertStringContainsString('3 500 000 FCFA', $corps['dsds@example.test']);
            // Et jamais les lignes d'un autre sectoriel.
            self::assertStringNotContainsString('ENES', $corps['dsds@example.test']);

            // Les trois rôles qui pilotent le projet, avec le récapitulatif.
            foreach (['coord@example.test', 'rse@example.test', 'raf@example.test'] as $adresse) {
                self::assertArrayHasKey($adresse, $sujets, "Le récapitulatif doit partir à {$adresse}.");
                self::assertStringContainsString('en retard sur', $sujets[$adresse]);
                self::assertStringContainsString('DSDS', $corps[$adresse]);
                // Le pilotage voit les deux sectoriels, dont celui sans adresse.
                self::assertStringContainsString('DAEM', $corps[$adresse]);
            }

            $affichage = $tester->getDisplay();
            self::assertStringContainsString('2 ligne(s) en retard sur 2 sectoriel(s)', $affichage);
            self::assertStringContainsString('1 sectoriel(s) sans adresse', $affichage);
        } finally {
            $this->rollback();
        }
    }

    /**
     * Hors palier, la commande ne dit rien : c'est ce qui rend une tâche
     * quotidienne supportable. Sans cette garantie, chaque sectoriel
     * recevrait quatre-vingt-dix courriels par trimestre.
     */
    public function testHorsPalierAucunCourrielNePart(): void
    {
        $tester = $this->demarrer(palierDuJour: false);

        try {
            $tester->execute([]);
            $tester->assertCommandIsSuccessful();

            self::assertSame([], self::getMailerMessages());
            self::assertStringContainsString('hors des paliers configurés', $tester->getDisplay());
        } finally {
            $this->rollback();
        }
    }

    /**
     * La simulation affiche le constat sans rien envoyer — le réglage des
     * seuils se vérifie sur les données réelles, pas sur la boîte des
     * directions.
     */
    public function testLaSimulationNEnvoieRien(): void
    {
        $tester = $this->demarrer(palierDuJour: true);

        try {
            $tester->execute(['--dry-run' => true]);
            $tester->assertCommandIsSuccessful();

            self::assertSame([], self::getMailerMessages());
            self::assertStringContainsString('2 ligne(s) en retard sur 2 sectoriel(s)', $tester->getDisplay());
        } finally {
            $this->rollback();
        }
    }

    private function demarrer(bool $palierDuJour): CommandTester
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        $referentiel = $container->get(ReferentielApplicatif::class);
        $roles = $referentiel->semerRoles($referentiel->semerPermissions());
        $auteur = null;
        foreach ([
            'coord' => 'coordonnateur',
            'rse' => 'responsable_suivi_evaluation',
            'raf' => 'gestionnaire_budgetaire',
        ] as $nom => $code) {
            $compte = new Utilisateur($nom.'@example.test', 'temp', 'Test', $nom);
            $compte->setMotDePasseHash('indifferent');
            $this->em->persist($compte);
            $this->em->persist(new UtilisateurRole($compte, $roles[$code], null));
            $auteur ??= $compte;
        }

        $maintenant = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $annee = (int) $maintenant->format('Y');
        $trimestre = (int) ceil(((int) $maintenant->format('n')) / 3);
        $debutTrimestre = new \DateTimeImmutable(\sprintf('%d-%02d-01', $annee, ($trimestre - 1) * 3 + 1));
        $finTrimestre = $debutTrimestre->modify('+3 months -1 day');
        $joursRestants = (int) $maintenant->diff($finTrimestre)->format('%r%a');

        // Le palier porte sur les jours restants : calé dessus, l'alerte part
        // aujourd'hui ; décalé d'un jour, elle se tait.
        $this->em->persist(new Parametre(
            RetardsTrimestriels::CODE_PALIERS,
            (string) ($palierDuJour ? $joursRestants : $joursRestants + 1),
        ));

        $dsds = new Structure('DSDS', 'Direction des statistiques démographiques', TypeStructure::DIRECTION_ANSD);
        $dsds->setEmail('dsds@example.test');
        $this->em->persist($dsds);
        // Sans adresse : ses lignes ne partent qu'au pilotage.
        $daem = new Structure('DAEM', 'Direction des études économiques', TypeStructure::DIRECTION_ANSD);
        $this->em->persist($daem);

        $projet = new Projet('TESTTRIM', 'Projet alertes', 'Bailleur test', new \DateTimeImmutable('2024-01-01'), new \DateTimeImmutable('2030-12-31'));
        $this->em->persist($projet);
        $exercice = new Exercice($projet, $annee, new \DateTimeImmutable($annee.'-01-01'), new \DateTimeImmutable($annee.'-12-31'));
        $this->em->persist($exercice);
        $composante = new Composante($projet, 'CT', 'Composante trimestre');
        $this->em->persist($composante);
        $sousComposante = new SousComposante($composante, 'CT.1', 'Sous-composante trimestre');
        $this->em->persist($sousComposante);
        $activite = new Activite($sousComposante, 'CT.1.1', 'Enquêtes', $dsds);
        $this->em->persist($activite);

        $rnocb = new SousActivite($activite, 'RNOCB');
        $rnocb->setOrdre(1);
        $this->em->persist($rnocb);
        // Confiée à une autre direction que son activité : elle doit être
        // comptée chez elle, pas chez DSDS.
        $enes = new SousActivite($activite, 'ENES');
        $enes->setOrdre(2);
        $enes->setStructureResponsable($daem);
        $this->em->persist($enes);

        // 10 000 000 sur le trimestre, 500 000 dépensés : 5 % de consommation,
        // loin sous la part écoulée, quel que soit le jour du trimestre.
        foreach ([$rnocb, $enes] as $ligne) {
            $dotation = new Dotation($ligne, $exercice, Montant::fromFcfa(40_000_000), $auteur);
            $setter = 'setQ'.$trimestre;
            $dotation->{$setter}(Montant::fromFcfa(10_000_000));
            $this->em->persist($dotation);

            $engagement = new Engagement($ligne, $exercice, NatureEngagement::SERVICE_CONSULTATION, Montant::fromFcfa(4_000_000), $debutTrimestre, $auteur);
            $engagement->valider($auteur);
            $this->em->persist($engagement);
            $depense = new Depense($engagement, Montant::fromFcfa(500_000), $debutTrimestre, $auteur);
            $depense->valider($auteur);
            $this->em->persist($depense);
        }

        $this->em->flush();

        return new CommandTester((new Application(self::$kernel))->find('app:alertes:envoyer'));
    }

    private function rollback(): void
    {
        if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
    }
}
