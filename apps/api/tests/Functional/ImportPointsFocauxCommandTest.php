<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Activite;
use App\Entity\Composante;
use App\Entity\PointFocal;
use App\Entity\Projet;
use App\Entity\Role;
use App\Entity\SousActivite;
use App\Entity\SousComposante;
use App\Entity\Structure;
use App\Entity\Utilisateur;
use App\Enum\TypeStructure;
use App\Repository\PointFocalRepository;
use App\Repository\StructureRepository;
use App\Tests\Support\ConstructeurClasseur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Import des points focaux : il apporte au projet ce que le PTBA ne dit pas,
 * c'est-à-dire qui répond de quelle ligne.
 *
 * Les invariants sous test sont ceux qui coûteraient cher en production :
 * une personne citée sur plusieurs lignes ne doit pas devenir plusieurs
 * fiches, une structure absente doit être créée plutôt que de faire échouer
 * l'import, une ligne qui nomme une direction sans nommer personne doit
 * quand même porter sa structure, et un compte ouvert depuis le classeur ne
 * doit porter que le rôle de point focal, en portée sur sa structure.
 */
final class ImportPointsFocauxCommandTest extends KernelTestCase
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

    public function testCreeLesStructuresManquantesEtRattacheLesLignesDuPtba(): void
    {
        [$tester, $fixture] = $this->demarrer();

        try {
            $tester->execute(['fichier' => $this->fichier]);
            $tester->assertCommandIsSuccessful();
            $this->em->clear();

            $structures = static::getContainer()->get(StructureRepository::class);
            $pointsFocaux = static::getContainer()->get(PointFocalRepository::class);

            $dtest = $structures->findOneBy(['sigle' => 'DTEST']);
            self::assertNotNull($dtest, 'La direction absente de la base doit être créée depuis le classeur.');
            self::assertSame(TypeStructure::DIRECTION_ANSD, $dtest->getType(), 'Une direction sous tutelle ANSD est une direction de l\'ANSD.');

            $partenaire = $structures->findOneBy(['sigle' => 'DPART']);
            self::assertNotNull($partenaire);
            self::assertSame(TypeStructure::PARTENAIRE_NATIONAL, $partenaire->getType(), 'Hors ANSD, la structure est un partenaire national.');

            // Une personne citée deux fois n'a qu'une fiche.
            $fiches = $pointsFocaux->findBy(['structure' => $dtest]);
            self::assertCount(1, $fiches);
            self::assertSame('Awa Diouf', $fiches[0]->getNomComplet());
            self::assertSame('770000001', $fiches[0]->getTelephone());
            self::assertSame('awa.diouf@ansd.sn', $fiches[0]->getEmail());

            // Aucun compte n'est ouvert sans --comptes : l'import reste un
            // annuaire tant qu'on ne lui demande pas d'ouvrir des accès.
            self::assertNull($fiches[0]->getUtilisateur());
            self::assertNull($this->em->getRepository(Utilisateur::class)->findOneBy(['email' => 'awa.diouf@ansd.sn']));

            // Le titre entre parenthèses devient la fonction, pas le nom.
            $fichesPartenaire = $pointsFocaux->findBy(['structure' => $partenaire]);
            self::assertCount(1, $fichesPartenaire);
            self::assertSame('Modou Fall', $fichesPartenaire[0]->getNomComplet());
            self::assertSame('Chef de projet', $fichesPartenaire[0]->getFonction());

            // La sous-activité désignée porte désormais sa structure, et
            // l'activité quitte le responsable par défaut.
            $this->em->clear();
            $sousActivite = $this->em->getRepository(SousActivite::class)->findOneBy(['libelle' => 'Collecte principale']);
            self::assertNotNull($sousActivite);
            self::assertSame('DTEST', $sousActivite->getStructureResponsable()?->getSigle());

            $activite = $this->em->getRepository(Activite::class)->findOneBy(['code' => $fixture['codeActivite']]);
            self::assertNotNull($activite);
            self::assertSame('DTEST', $activite->getStructureResponsable()->getSigle());
        } finally {
            $this->rollback();
        }
    }

    public function testSignaleLesCodesAbsentsDuPtbaSansEchouer(): void
    {
        [$tester] = $this->demarrer(codeInconnu: true);

        try {
            $tester->execute(['fichier' => $this->fichier]);
            $tester->assertCommandIsSuccessful();

            $affichage = preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '';
            self::assertStringContainsString('sans correspondance dans le PTBA', $affichage);
            self::assertStringContainsString('8.4.9.1', $affichage, "Le code orphelin doit être nommé, pour qu'on sache lequel vérifier.");
        } finally {
            $this->rollback();
        }
    }

    /**
     * L'extrait du PTBA de décembre 2026 : l'arbre entier, la colonne
     * « Responsable », et des lignes qui nomment la direction sans nommer de
     * personne.
     */
    public function testChargeLExtraitDuPtbaEtOuvreLesComptesDemandes(): void
    {
        [$tester] = $this->demarrer(forme: 'ptba');

        try {
            $tester->execute(['fichier' => $this->fichier, '--comptes' => true]);
            $tester->assertCommandIsSuccessful();
            $this->em->clear();

            $structures = static::getContainer()->get(StructureRepository::class);
            $pointsFocaux = static::getContainer()->get(PointFocalRepository::class);

            // Une ligne qui ne nomme personne porte quand même sa structure :
            // c'est elle qui fait la portée et les alertes.
            $dautre = $structures->findOneBy(['sigle' => 'DAUTRE']);
            self::assertNotNull($dautre, 'Une ligne sans point focal doit créer sa direction.');
            $sansFocal = $this->em->getRepository(SousActivite::class)->findOneBy(['libelle' => 'Ligne sans point focal']);
            self::assertNotNull($sansFocal);
            self::assertSame('DAUTRE', $sansFocal->getStructureResponsable()?->getSigle());
            self::assertCount(0, $pointsFocaux->findBy(['structure' => $dautre]), 'Aucune fiche ne s\'invente sans personne nommée.');

            // « Awa Ndeye Diouf » puis « Awa Diouf » : la même personne.
            $dtest = $structures->findOneBy(['sigle' => 'DTEST']);
            self::assertNotNull($dtest);
            $fiches = $pointsFocaux->findBy(['structure' => $dtest]);
            self::assertCount(1, $fiches, 'Un nom contenu dans un autre, dans la même structure, est la même personne.');

            // Deux personnes dans la même cellule, séparées par « / ».
            $partenaire = $structures->findOneBy(['sigle' => 'DPART']);
            self::assertNotNull($partenaire);
            $noms = array_map(
                static fn (PointFocal $fiche) => $fiche->getNomComplet(),
                $pointsFocaux->findBy(['structure' => $partenaire]),
            );
            sort($noms);
            self::assertSame(['Mme Sow', 'Modou Fall'], $noms);

            // Le compte : prénoms d'abord, nom en dernier, portée sur la
            // structure, mot de passe à changer dès la première connexion.
            $compte = $this->em->getRepository(Utilisateur::class)->findOneBy(['email' => 'awa.diouf@ansd.sn']);
            self::assertNotNull($compte, 'Le point focal qui a une adresse doit recevoir un compte.');
            self::assertSame('Diouf', $compte->getNom());
            self::assertSame('Awa Ndeye', $compte->getPrenom());
            self::assertSame('DTEST', $compte->getStructure()?->getSigle());
            self::assertTrue($compte->doitChangerMdp());
            self::assertFalse($compte->estMembrePhasaoc(), 'Un sectoriel n\'est pas membre de l\'équipe du projet.');

            $attributions = $compte->getAttributionsRoles();
            self::assertCount(1, $attributions, 'Un import n\'attribue qu\'un rôle, celui de point focal.');
            self::assertSame('point_focal_structure', $attributions[0]->getRole()->getCode());
            self::assertSame('DTEST', $attributions[0]->getStructure()?->getSigle());

            self::assertSame($compte->getId(), $pointsFocaux->findBy(['structure' => $dtest])[0]->getUtilisateur()?->getId());

            // Sans adresse, pas de compte : une fiche suffit.
            $sow = $pointsFocaux->findOneBy(['nomComplet' => 'Mme Sow']);
            self::assertNotNull($sow);
            self::assertNull($sow->getUtilisateur());

            $affichage = preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '';
            self::assertStringContainsString('Mots de passe temporaires', $affichage, 'Le mot de passe temporaire doit être affiché une fois, pour être transmis.');
        } finally {
            $this->rollback();
        }
    }

    public function testRefuseDeNotifierSansOuvrirDeComptes(): void
    {
        [$tester] = $this->demarrer(forme: 'ptba');

        try {
            $code = $tester->execute(['fichier' => $this->fichier, '--notifier' => true]);
            self::assertSame(Command::INVALID, $code);
            self::assertStringContainsString('--notifier', $tester->getDisplay());
        } finally {
            $this->rollback();
        }
    }

    /**
     * @return array{0: CommandTester, 1: array<string, string>}
     */
    private function demarrer(bool $codeInconnu = false, string $forme = 'annuaire'): array
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        // Responsable par défaut posé par l'import du PTBA : c'est lui que
        // l'import des contacts doit remplacer.
        $ansd = $this->em->getRepository(Structure::class)->findOneBy(['sigle' => 'ANSD'])
            ?? new Structure('ANSD', 'Agence Nationale de la Statistique et de la Démographie', TypeStructure::CHEF_DE_FILE);
        $this->em->persist($ansd);

        // Le rôle que l'import attribue aux comptes qu'il ouvre : présent
        // dans les deux scénarios, pour que « aucun compte sans --comptes »
        // dise bien que l'import s'abstient, et non qu'il a échoué.
        $this->em->persist(
            $this->em->getRepository(Role::class)->findOneBy(['code' => 'point_focal_structure'])
                ?? new Role('point_focal_structure', 'Point focal de structure', true),
        );

        $projet = new Projet('TESTPF', 'Projet points focaux', 'Bailleur', new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2028-12-31'));
        $this->em->persist($projet);
        $composante = new Composante($projet, '8', 'Composante points focaux');
        $this->em->persist($composante);
        $sousComposante = new SousComposante($composante, '8.4', 'Sous-composante points focaux');
        $this->em->persist($sousComposante);
        $activite = new Activite($sousComposante, '8.4.1', 'Activité points focaux', $ansd);
        $this->em->persist($activite);
        foreach (['Collecte principale', 'Ligne partenaire', 'Ligne sans point focal'] as $libelle) {
            $this->em->persist(new SousActivite($activite, $libelle));
        }
        $this->em->flush();

        $codeSuivi = $codeInconnu ? '8.4.9.1' : '8.4.1.1';

        $feuille = 'ptba' === $forme
            ? [
                ['C' => 'Points focaux par structure et direction'],
                ['A' => 'N°', 'B' => 'Intitulé du projet', 'C' => 'Structure / Direction', 'D' => 'Responsable', 'E' => 'Téléphone', 'F' => 'E-mail'],
                ['A' => '8.4.', 'B' => 'Sous-composante points focaux'],
                ['A' => $codeSuivi, 'B' => 'Collecte principale', 'C' => 'ANSD / DTEST', 'D' => 'Awa Ndeye Diouf', 'E' => '770000001', 'F' => 'awa.diouf@ansd.sn'],
                ['A' => '8.4.1.2', 'B' => 'Autre ligne confiée à la même personne', 'C' => 'ANSD / DTEST', 'D' => 'Awa Diouf'],
                ['A' => '8.4.1.3', 'B' => 'Ligne partenaire', 'C' => 'Ministère de test / DPART', 'D' => 'Modou Fall (Chef de projet) / Mme Sow', 'E' => '770000002', 'F' => 'modou.fall@test.sn'],
                ['A' => '8.4.1.4', 'B' => 'Ligne sans point focal', 'C' => 'ANSD / DAUTRE'],
            ]
            : [
                ['B' => 'Information des Points Focaux'],
                ['A' => '1. Section de test'],
                ['A' => 'Activités retenues dans le PTBA 2026', 'C' => 'Prénoms & Nom', 'D' => 'Structure / Direction', 'E' => 'Téléphone', 'F' => 'E-mail'],
                ['A' => $codeSuivi, 'B' => 'Collecte principale', 'C' => 'Awa Diouf', 'D' => 'ANSD / DTEST', 'E' => '770000001', 'F' => 'awa.diouf@ansd.sn'],
                ['A' => '8.4.1.2', 'B' => 'Autre ligne confiée à la même personne', 'C' => 'Awa Diouf', 'D' => 'ANSD / DTEST', 'E' => '770000001', 'F' => 'awa.diouf@ansd.sn'],
                ['A' => '8.4.1.3', 'B' => 'Ligne partenaire', 'C' => 'Modou Fall (Chef de projet)', 'D' => 'Ministère de test / DPART', 'E' => '770000002', 'F' => 'modou.fall@test.sn'],
            ];

        $this->fichier = (new ConstructeurClasseur())
            ->ajouterFeuille('PHASAOC', $feuille)
            ->ecrire();

        $application = new Application(self::$kernel);

        return [new CommandTester($application->find('app:points-focaux:importer')), ['codeActivite' => '8.4.1']];
    }

    private function rollback(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
    }
}
