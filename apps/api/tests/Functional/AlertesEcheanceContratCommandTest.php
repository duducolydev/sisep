<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Amorcage\ReferentielApplicatif;
use App\Entity\Contrat;
use App\Entity\Personnel;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurRole;
use App\Enum\Sexe;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/**
 * Alertes d'échéance de contrat, étendues le 30/12/2026.
 *
 * Deux changements, deux raisons. Le responsable administratif et financier
 * prépare les renouvellements : il n'avait pas à apprendre les échéances par
 * quelqu'un d'autre. Et l'intéressé lui-même n'était prévenu par personne —
 * il découvrait la fin de son contrat le jour où elle tombait.
 */
final class AlertesEcheanceContratCommandTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    private EntityManagerInterface $em;

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
        parent::tearDown();
    }

    public function testLAgentEtLeRafSontPrevenusDeLEcheance(): void
    {
        $tester = $this->demarrer();

        try {
            $tester->execute([]);
            $tester->assertCommandIsSuccessful();

            $destinataires = [];
            foreach (self::getMailerMessages() as $message) {
                // getMailerMessages() est typé RawMessage ; ServiceCourriel
                // n'envoie que des Email, seuls porteurs d'un destinataire et
                // d'un sujet lisibles.
                self::assertInstanceOf(Email::class, $message);
                foreach ($message->getTo() as $adresse) {
                    $destinataires[$adresse->getAddress()] = (string) $message->getSubject();
                }
            }

            // L'intéressé, nommément.
            self::assertArrayHasKey('awa.ndiaye@example.test', $destinataires);
            self::assertStringContainsString('Votre contrat PHASAOC', $destinataires['awa.ndiaye@example.test']);

            // Et les trois rôles qui suivent les renouvellements.
            foreach (['raf@example.test', 'coord@example.test', 'rse@example.test'] as $adresse) {
                self::assertArrayHasKey($adresse, $destinataires, "Le récapitulatif doit partir à {$adresse}.");
                self::assertStringContainsString('arrivent à échéance', $destinataires[$adresse]);
            }

            // L'agent sans adresse en fiche ne reçoit rien, et ne fait pas
            // échouer l'envoi des autres.
            self::assertCount(4, $destinataires);
            self::assertStringContainsString('1 agent(s) sans adresse en fiche', $tester->getDisplay());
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
        foreach ([
            'raf' => 'gestionnaire_budgetaire',
            'coord' => 'coordonnateur',
            'rse' => 'responsable_suivi_evaluation',
        ] as $nom => $code) {
            $compte = new Utilisateur($nom.'@example.test', 'temp', 'Test', $nom);
            $compte->setMotDePasseHash('indifferent');
            $this->em->persist($compte);
            $this->em->persist(new UtilisateurRole($compte, $roles[$code], null));
        }

        // Le palier de 30 jours fait partie des valeurs par défaut.
        $echeance = new \DateTimeImmutable('today +30 days');

        $avecAdresse = new Personnel('Ndiaye', 'Awa', Sexe::FEMININ, 'Chargée d\'études');
        $avecAdresse->setEmail('awa.ndiaye@example.test');
        $sansAdresse = new Personnel('Sow', 'Moussa', Sexe::MASCULIN, 'Archiviste');
        foreach ([$avecAdresse, $sansAdresse] as $personnel) {
            $this->em->persist($personnel);
            $contrat = new Contrat($personnel, new \DateTimeImmutable('today -300 days'));
            $contrat->setDateFin($echeance);
            $this->em->persist($contrat);
        }
        $this->em->flush();

        return new CommandTester((new Application(self::$kernel))->find('app:alertes:envoyer'));
    }

    private function rollback(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
    }
}
