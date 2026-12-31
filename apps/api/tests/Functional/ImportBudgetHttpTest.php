<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Amorcage\ReferentielApplicatif;
use App\Entity\Activite;
use App\Entity\Composante;
use App\Entity\CorrespondanceComptable;
use App\Entity\Depense;
use App\Entity\Dotation;
use App\Entity\Engagement;
use App\Entity\Exercice;
use App\Entity\Indicateur;
use App\Entity\IndicateurValeur;
use App\Entity\Projet;
use App\Entity\SousActivite;
use App\Entity\SousComposante;
use App\Entity\Structure;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurRole;
use App\Enum\FrequenceIndicateur;
use App\Enum\SensIndicateur;
use App\Enum\StatutEcriture;
use App\Enum\TypeIndicateur;
use App\Enum\TypeStructure;
use App\ValueObject\Montant;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Import des engagements et des dépenses depuis Excel, validation en lot et
 * classeur de la revue à mi-parcours (demande de l'UGP, octobre 2026), avec
 * le catalogue de rôles réel.
 *
 * Ce que les tests verrouillent : l'import ne contourne aucun contrôle
 * budgétaire. Les écritures arrivent en brouillon, le plafond est vérifié à
 * la validation, et personne ne valide ce qu'il a importé.
 */
final class ImportBudgetHttpTest extends WebTestCase
{
    private const MOT_DE_PASSE = 'MotDePasseValide123!';
    private const ENTETES_ENGAGEMENTS = ['Ligne budgétaire', 'Référence', 'Nature', 'Montant (FCFA)', 'Date d\'engagement', 'Exercice', 'Observations'];
    /** Le modèle du 30/12/2026 : l'engagement et la dépense qui le solde, sur la même ligne. */
    private const ENTETES_EXTRAIT = ['Ligne', 'Nature', 'Montant (FCFA)', 'Date d\'engagement', 'Oppération', 'Dépense : Montant (FCFA)', 'Date de dépense', 'Référence de paiement (optionnel)'];
    private const ENTETES_DEPENSES = ['Référence de l\'engagement', 'Montant (FCFA)', 'Date de paiement', 'Référence du paiement', 'Exercice de l\'engagement'];

    private EntityManagerInterface $em;

    /** @var list<string> */
    private array $temporaires = [];

    public function testImportDesEngagementsPuisValidationEnLot(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = (string) $f['annee'];
            $date = "15/03/{$annee}";
            $fichier = $this->classeur([
                self::ENTETES_ENGAGEMENTS,
                ['9.1.1', 'BC-1', 'Fournitures', '4000000', $date, '', 'Tablettes'],
                ['9.1.2 — Ligne dotée', 'BC-2', 'Travaux (construction, réaménagement…)', '6000000', $date, '', ''],
                ['9.1.2 — Ligne sans dotation', 'BC-3', 'Fournitures', '100000', $date, '', ''],
                ['9.1.2', 'BC-5', 'Fournitures', '100000', $date, '', ''],
                ['9.1.1 — Activité sans ligne', 'bc-1', 'Fournitures', '1000', $date, '', ''],
                ['9.1.1', 'BC-4', 'service_consultation', '1 250 000', $date, '', ''],
                ['9.1.1', 'BC-6', 'Cadeaux', '10,5', 'hier', '', ''],
            ]);

            // Le coordonnateur valide mais ne saisit pas : l'import lui est fermé.
            $this->connecter($client, 'coord@example.test');
            $client->request('POST', '/api/v1/imports/engagements', files: ['fichier' => $fichier]);
            self::assertResponseStatusCodeSame(403);

            $this->connecter($client, 'gestion@example.test');
            $client->request('GET', '/api/v1/imports/engagements/modele.xlsx');
            self::assertResponseIsSuccessful();

            $client->request('POST', '/api/v1/imports/engagements', files: ['fichier' => $this->copie($fichier)]);
            self::assertResponseIsSuccessful();
            $apercu = $this->corps($client);
            self::assertSame(['lignes' => 7, 'creations' => 4, 'misesAJour' => 0, 'existantes' => 0, 'doublons' => 1, 'neutralisees' => 0, 'ecartees' => 0, 'erreurs' => 2], $apercu['resume']);
            $statuts = array_column($apercu['lignes'], 'statut', 'ligne');
            self::assertSame(['creation', 'creation', 'creation', 'erreur', 'doublon', 'creation', 'erreur'], array_values($statuts));
            // Montant::formater() sépare les milliers par une espace insécable.
            $messages = (string) preg_replace('/\s/u', ' ', implode(' ', $apercu['lignes'][1]['messages']));
            self::assertStringContainsString('atteindrait 6 000 000 FCFA pour une dotation de 5 000 000 FCFA', $messages, 'Le plafond est annoncé dès l\'aperçu.');
            // Sans dotation, la ligne entre quand même, en brouillon : un
            // extrait de la comptabilité n'est pas amputé de ce que SISEP ne
            // sait pas encore plafonner (décision de l'UGP du 01/12/2026).
            self::assertStringContainsString('aucune dotation notifiée', $apercu['lignes'][2]['messages'][1]);
            self::assertStringContainsString('restera en brouillon', $apercu['lignes'][2]['messages'][1]);
            self::assertStringContainsString('précisez laquelle', $apercu['lignes'][3]['messages'][0]);
            self::assertCount(3, $apercu['lignes'][6]['messages'], 'Nature, montant et date : chaque problème est signalé.');

            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $this->copie($fichier)]);
            self::assertResponseStatusCodeSame(201);
            $importes = $this->em->getRepository(Engagement::class)->findBy(['exercice' => $f['exercice']], ['referenceMarche' => 'ASC']);
            self::assertSame(['BC-1', 'BC-2', 'BC-3', 'BC-4'], array_map(static fn (Engagement $e) => $e->getReferenceMarche(), $importes));
            foreach ($importes as $e) {
                self::assertSame(StatutEcriture::BROUILLON, $e->getStatut(), 'Le gestionnaire importe sans valider.');
                self::assertSame('gestion@example.test', $e->getCreePar()->getEmail());
            }
            self::assertSame(1_250_000, $importes[3]->getMontant()->versFcfa(), '« 1 250 000 » est lu comme un montant.');

            // Réimporter le même fichier n'ajoute rien.
            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $this->copie($fichier)]);
            self::assertSame(4, $this->corps($client)['resume']['existantes']);

            // Validation en lot : le gestionnaire n'a pas le droit de valider…
            $uuids = array_map(static fn (Engagement $e) => $e->getUuid()->toRfc4122(), $importes);
            $client->request('POST', '/api/v1/engagements/valider-lot', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['engagements' => $uuids], \JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(403);

            // … le coordonnateur, si : BC-2 dépasse la dotation de sa ligne, il est écarté.
            $this->connecter($client, 'coord@example.test');
            $client->request('GET', '/api/v1/budget/a-valider');
            self::assertResponseIsSuccessful();
            $aValider = $this->corps($client)['engagements'];
            self::assertCount(4, $aValider);

            // L'écran annonce d'avance ce que le lot dira, mot pour mot :
            // inutile d'essayer pour l'apprendre.
            $motifs = array_column($aValider, 'motifRefus', 'reference');
            self::assertNull($motifs['BC-1']);
            self::assertNull($motifs['BC-4']);
            self::assertStringContainsString('au-delà de la dotation', (string) $motifs['BC-2']);
            self::assertStringContainsString('Aucune dotation', (string) $motifs['BC-3']);

            $client->request('POST', '/api/v1/engagements/valider-lot', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['engagements' => $uuids], \JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $lot = $this->corps($client);
            self::assertSame(2, $lot['validees']);
            self::assertCount(2, $lot['refus']);
            $refus = array_column($lot['refus'], 'motif', 'reference');
            self::assertStringContainsString('au-delà de la dotation', $refus['BC-2']);
            self::assertStringContainsString('Aucune dotation', $refus['BC-3'], 'La ligne sans dotation attend sa dotation pour être validée.');
            self::assertSame($motifs['BC-2'], $refus['BC-2'], 'Le motif annoncé est celui du refus, pas une approximation.');
            self::assertSame($motifs['BC-3'], $refus['BC-3']);
        } finally {
            $this->rollback();
        }
    }

    public function testUneReferenceAnnuleeSeReimporteEtDesigneLeNouvelEngagement(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = $f['annee'];
            $this->connecter($client, 'rse@example.test');

            $importer = function (string $montant) use ($client, $annee): void {
                $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $this->classeur([
                    self::ENTETES_ENGAGEMENTS,
                    ['9.1.1', 'BC-REF', 'Fournitures', $montant, "15/03/{$annee}", '', ''],
                ])]);
                self::assertResponseStatusCodeSame(201);
            };

            // Importé — validé dès l'import, le RSE validant ses propres
            // écritures (budget.validation_directe) — puis annulé pour
            // correction.
            $importer('1000');
            $premier = $this->em->getRepository(Engagement::class)->findOneBy(['referenceMarche' => 'BC-REF']);
            self::assertNotNull($premier);
            self::assertSame(StatutEcriture::VALIDE, $premier->getStatut());
            $client->request('POST', "/api/v1/engagements/{$premier->getUuid()->toRfc4122()}/annuler-validee", server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['motif' => 'Mauvais montant'], \JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();

            // La référence est de nouveau libre.
            $importer('2000');
            self::assertSame(1, $this->corps($client)['resume']['creations'], 'Un engagement annulé libère sa référence.');

            // Et la dépense importée va au nouvel engagement, sans ambiguïté.
            $client->request('POST', '/api/v1/imports/depenses', files: ['fichier' => $this->classeur([
                self::ENTETES_DEPENSES,
                ['BC-REF', '10', "20/03/{$annee}", 'OP-REF', ''],
            ])]);
            self::assertResponseIsSuccessful();
            self::assertSame('creation', $this->corps($client)['lignes'][0]['statut']);
        } finally {
            $this->rollback();
        }
    }

    public function testUneDateHorsExerciceEstRefuseeALImport(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = $f['annee'];
            $this->connecter($client, 'gestion@example.test');

            $engagements = $this->classeur([
                self::ENTETES_ENGAGEMENTS,
                ['9.1.1', 'BC-OK', 'Fournitures', '1000', "15/03/{$annee}", (string) $annee, ''],
                ['9.1.1', 'BC-HORS', 'Fournitures', '1000', '15/03/'.($annee + 1), (string) $annee, ''],
            ]);
            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $engagements]);
            self::assertResponseStatusCodeSame(201);
            $apercu = $this->corps($client);
            self::assertSame(['creation', 'erreur'], array_column($apercu['lignes'], 'statut'));
            self::assertStringContainsString("exercice {$annee}", $apercu['lignes'][1]['messages'][0]);

            $depenses = $this->classeur([
                self::ENTETES_DEPENSES,
                ['BC-OK', '10', "20/03/{$annee}", 'OP-OK', ''],
                ['BC-OK', '10', '20/03/'.($annee + 1), 'OP-HORS', ''],
            ]);
            $client->request('POST', '/api/v1/imports/depenses', files: ['fichier' => $depenses]);
            self::assertResponseIsSuccessful();
            $apercu = $this->corps($client);
            self::assertSame(['creation', 'erreur'], array_column($apercu['lignes'], 'statut'));
            self::assertStringContainsString("exercice {$annee}", $apercu['lignes'][1]['messages'][0]);
        } finally {
            $this->rollback();
        }
    }

    public function testImportDesDepensesEtSeparationSaisieValidation(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = (string) $f['annee'];
            // Deux engagements de départ : BC-1 validé (4 M), BC-2 en brouillon.
            $engagements = $this->engagements($f);

            $fichier = $this->classeur([
                self::ENTETES_DEPENSES,
                ['BC-1', '3000000', "30/04/{$annee}", 'OP-1', ''],
                ['BC-1', '2000000', "30/05/{$annee}", 'OP-2', ''],
                ['BC-9', '1000', "30/05/{$annee}", 'OP-3', ''],
                ['bc-1', '3000000', "30/04/{$annee}", 'op-1', ''],
                ['BC-2', '100000', "30/05/{$annee}", 'OP-4', ''],
            ]);

            $this->connecter($client, 'gestion@example.test');
            $client->request('POST', '/api/v1/imports/depenses', files: ['fichier' => $fichier]);
            self::assertResponseIsSuccessful();
            $apercu = $this->corps($client);
            self::assertSame(['lignes' => 5, 'creations' => 3, 'misesAJour' => 0, 'existantes' => 0, 'doublons' => 1, 'neutralisees' => 0, 'ecartees' => 0, 'erreurs' => 1], $apercu['resume']);
            self::assertStringContainsString('atteindrait', implode(' ', $apercu['lignes'][1]['messages']), 'Le décaissé au-delà de l\'engagé est annoncé.');
            self::assertStringContainsString('Aucun engagement', $apercu['lignes'][2]['messages'][0]);
            self::assertStringContainsString('pas encore validé', implode(' ', $apercu['lignes'][4]['messages']));

            $client->request('POST', '/api/v1/imports/depenses', parameters: ['confirmer' => '1'], files: ['fichier' => $this->copie($fichier)]);
            self::assertResponseStatusCodeSame(201);

            // Le gestionnaire saisit sans valider : la validation en lot lui est fermée.
            $this->connecter($client, 'coord@example.test');
            $client->request('GET', '/api/v1/budget/a-valider');
            $depenses = $this->corps($client)['depenses'];
            self::assertCount(3, $depenses);
            $uuids = array_column($depenses, 'uuid');
            $this->connecter($client, 'gestion@example.test');
            $client->request('POST', '/api/v1/depenses/valider-lot', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['depenses' => $uuids], \JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(403);

            // Le coordonnateur valide OP-1 ; OP-2 dépasserait l'engagé, OP-4 attend son engagement.
            $this->connecter($client, 'coord@example.test');
            $client->request('POST', '/api/v1/depenses/valider-lot', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['depenses' => $uuids], \JSON_THROW_ON_ERROR));
            $lot = $this->corps($client);
            self::assertSame(1, $lot['validees']);
            $motifs = array_column($lot['refus'], 'motif', 'reference');
            self::assertStringContainsString('au-delà du montant engagé', $motifs['OP-2']);
            self::assertStringContainsString('doit être validé', $motifs['OP-4']);
            $op1 = $this->em->getRepository(Depense::class)->findOneBy(['referencePaiement' => 'OP-1']);
            self::assertNotNull($op1);
            self::assertSame(StatutEcriture::VALIDE, $op1->getStatut());
            self::assertSame($engagements['BC-1']->getId(), $op1->getEngagement()->getId());
        } finally {
            $this->rollback();
        }
    }

    /**
     * Décision du 28/10/2026 : le RSE valide, mais n'a pas besoin d'être
     * validé. Ses engagements et dépenses sont validés dès la saisie, plafond
     * compris ; ce qu'il importe, il le valide lui-même. Les autres profils
     * ne changent pas : le gestionnaire saisit en brouillon, l'administrateur
     * ne valide toujours pas ce qu'il a saisi.
     */
    public function testLeRseNAPasBesoinDEtreValide(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $activite = $f['activite']->getUuid()->toRfc4122();
            $annee = $f['annee'];
            $engagement = fn (int $montant, string $reference): string => json_encode([
                'activite' => $activite, 'exercice' => $annee, 'nature' => 'fournitures', 'montant' => $montant,
                'dateEngagement' => "{$annee}-03-15", 'referenceMarche' => $reference,
            ], \JSON_THROW_ON_ERROR);
            $json = ['CONTENT_TYPE' => 'application/json'];

            $this->connecter($client, 'rse@example.test');
            $client->request('POST', '/api/v1/engagements', server: $json, content: $engagement(4_000_000, 'RSE-1'));
            self::assertResponseStatusCodeSame(201);
            $saisi = $this->corps($client);
            self::assertSame('valide', $saisi['statut'], 'Validé dès la saisie.');

            // Au-delà de la dotation (10 M, dont 4 M déjà engagés), rien n'est créé.
            $client->request('POST', '/api/v1/engagements', server: $json, content: $engagement(7_000_000, 'RSE-2'));
            self::assertResponseStatusCodeSame(422);
            self::assertNull($this->em->getRepository(Engagement::class)->findOneBy(['referenceMarche' => 'RSE-2']), 'Refusé en entier, pas laissé en brouillon.');

            // Dépense sur son engagement validé : validée elle aussi.
            $client->request('POST', '/api/v1/depenses', server: $json, content: json_encode([
                'engagement' => $saisi['uuid'], 'montant' => 1_000_000, 'dateDepense' => "{$annee}-04-30", 'referencePaiement' => 'OP-RSE',
            ], \JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(201);
            self::assertSame('valide', $this->corps($client)['statut']);

            // Ce qu'il importe est validé dès l'import, sous le verrou de la
            // dotation — comme sa saisie (décision du 01/12/2026 : 2 000
            // écritures d'historique ne se valident pas une par une). Ce qui
            // dépasse le plafond reste en brouillon plutôt que de faire
            // échouer le fichier : 4 M + 1 M déjà engagés, la dotation est à
            // 10 M, donc RSE-3 passe et RSE-4 non.
            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $this->classeur([
                self::ENTETES_ENGAGEMENTS,
                ['9.1.1', 'RSE-3', 'Fournitures', '1000000', "15/03/{$annee}", '', ''],
                ['9.1.1', 'RSE-4', 'Fournitures', '9000000', "15/03/{$annee}", '', ''],
            ])]);
            self::assertResponseStatusCodeSame(201);
            $importe = $this->em->getRepository(Engagement::class)->findOneBy(['referenceMarche' => 'RSE-3']);
            self::assertNotNull($importe);
            self::assertSame(StatutEcriture::VALIDE, $importe->getStatut());
            self::assertSame('rse@example.test', $importe->getValidePar()?->getEmail());
            $debordant = $this->em->getRepository(Engagement::class)->findOneBy(['referenceMarche' => 'RSE-4']);
            self::assertNotNull($debordant);
            self::assertSame(StatutEcriture::BROUILLON, $debordant->getStatut(), 'Au-delà de la dotation, la ligne entre mais reste à valider.');

            // Le gestionnaire budgétaire : toujours en brouillon.
            $this->connecter($client, 'gestion@example.test');
            $client->request('POST', '/api/v1/engagements', server: $json, content: $engagement(100_000, 'GEST-1'));
            self::assertResponseStatusCodeSame(201);
            self::assertSame('brouillon', $this->corps($client)['statut']);

            // L'administrateur saisit et valide, mais jamais sa propre saisie.
            $this->connecter($client, 'admin@example.test');
            $client->request('POST', '/api/v1/engagements', server: $json, content: $engagement(100_000, 'ADM-1'));
            self::assertResponseStatusCodeSame(201);
            $admin = $this->corps($client);
            self::assertSame('brouillon', $admin['statut']);
            $client->request('POST', '/api/v1/engagements/'.$admin['uuid'].'/valider');
            self::assertResponseStatusCodeSame(422);
        } finally {
            $this->rollback();
        }
    }

    /**
     * L'extrait de la comptabilité de l'ANSD ne porte aucune référence de
     * marché, et ses annulations sont des montants négatifs. Ces deux
     * formes sont admises depuis le 01/12/2026 : sans référence, l'identité
     * est l'empreinte de la ligne et son rang parmi les lignes identiques ;
     * un négatif efface la ligne positive qu'il annule, et les deux sont
     * écartées.
     */
    public function testUnExtraitSansReferenceAvecSesAnnulations(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = $f['annee'];
            $date = "15/03/{$annee}";
            $this->connecter($client, 'gestion@example.test');

            $fichier = fn (): UploadedFile => $this->classeur([
                self::ENTETES_ENGAGEMENTS,
                // Trois droits de timbre identiques le même jour : trois
                // engagements, pas un doublon à écarter.
                ['9.1.1', '', 'Fournitures', '200', $date, '', "DROITS D'ENREGISTREMENT-TIMBRE"],
                ['9.1.1', '', 'Fournitures', '200', $date, '', "DROITS D'ENREGISTREMENT-TIMBRE"],
                ['9.1.1', '', 'Fournitures', '200', $date, '', "DROITS D'ENREGISTREMENT-TIMBRE"],
                // Une charge et son annulation : elles s'effacent.
                ['9.1.1', '', 'Travaux (construction, réaménagement…)', '300000', $date, '', 'TRAVAUX CLOISONNEMENT'],
                ['9.1.1', '', 'Travaux (construction, réaménagement…)', '-300000', $date, '', 'ANNULATION CHARGE TRAVAUX CLOISONNEMENT'],
                // Un négatif orphelin : refusé, jamais deviné.
                ['9.1.1', '', 'Fournitures', '-7000', $date, '', 'REGUL TROP PERCU'],
            ]);

            $client->request('POST', '/api/v1/imports/engagements', files: ['fichier' => $fichier()]);
            self::assertResponseIsSuccessful();
            $apercu = $this->corps($client);
            self::assertSame(
                ['lignes' => 6, 'creations' => 3, 'misesAJour' => 0, 'existantes' => 0, 'doublons' => 0, 'neutralisees' => 2, 'ecartees' => 0, 'erreurs' => 1],
                $apercu['resume'],
            );
            self::assertSame(['creation', 'creation', 'creation', 'neutralisee', 'neutralisee', 'erreur'], array_column($apercu['lignes'], 'statut'));
            self::assertStringContainsString('Effacée par le montant négatif de la ligne 6', $apercu['lignes'][3]['messages'][0]);
            self::assertStringContainsString('sans ligne positive correspondante', $apercu['lignes'][5]['messages'][0]);

            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $fichier()]);
            self::assertResponseStatusCodeSame(201);
            $timbres = $this->em->getRepository(Engagement::class)->findBy(['exercice' => $f['exercice'], 'montant' => Montant::fromFcfa(200)]);
            self::assertCount(3, $timbres, 'Trois lignes identiques sont trois engagements.');
            self::assertCount(0, $this->em->getRepository(Engagement::class)->findBy(['montant' => Montant::fromFcfa(300_000)]), 'La charge annulée n\'entre pas.');

            // Réimporté, le même fichier ne crée rien : l'empreinte et le
            // rang suffisent à reconnaître une ligne sans référence.
            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $fichier()]);
            self::assertResponseStatusCodeSame(201);
            self::assertSame(
                ['lignes' => 6, 'creations' => 0, 'misesAJour' => 0, 'existantes' => 3, 'doublons' => 0, 'neutralisees' => 2, 'ecartees' => 0, 'erreurs' => 1],
                $this->corps($client)['resume'],
            );
        } finally {
            $this->rollback();
        }
    }

    /**
     * L'extrait de la comptabilité porte depuis le 30/12/2026 la dépense qui
     * solde chaque engagement, sur la même ligne — et des décaissements sans
     * engagement préalable, colonne « Montant » à 0.
     */
    public function testUnExtraitQuiPorteLesDepenses(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = $f['annee'];
            $date = "15/03/{$annee}";
            $this->connecter($client, 'rse@example.test');

            $fichier = fn (): UploadedFile => $this->classeur([
                self::ENTETES_EXTRAIT,
                // Engagement soldé en totalité.
                ['9.1.1', 'Fournitures', '400000', $date, 'TABLETTES', '400000', "20/03/{$annee}", 'CHQ-1'],
                // Engagement payé en partie : le reste à payer subsiste.
                ['9.1.1', 'Fournitures', '600000', $date, 'MOBILIER', '250000', "22/03/{$annee}", 'CHQ-2'],
                // Engagement sans paiement : rien à rattacher.
                ['9.1.1', 'Fournitures', '100000', $date, 'FOURNITURES DE BUREAU', '', '', ''],
                // Décaissement sans engagement préalable : régularisation.
                ['9.1.1', 'Salaire', '0', $date, 'CSS/PRESTATIONS FAMILIALES', '17640', "25/03/{$annee}", 'BQ-9'],
                // Montant de dépense sans date : la ligne est à corriger.
                ['9.1.1', 'Atelier', '50000', $date, 'ATELIER', '50000', '', ''],
                // Engagement à 0 sans dépense : rien à enregistrer.
                ['9.1.1', 'Atelier', '0', $date, 'LIGNE VIDE', '', '', ''],
            ]);

            $client->request('POST', '/api/v1/imports/engagements', files: ['fichier' => $fichier()]);
            self::assertResponseIsSuccessful();
            $apercu = $this->corps($client);
            self::assertSame(
                ['creation', 'creation', 'creation', 'creation', 'erreur', 'erreur'],
                array_column($apercu['lignes'], 'statut'),
            );
            $messages = static fn (int $i): string => implode(' | ', $apercu['lignes'][$i]['messages']);
            self::assertStringContainsString('Dépense de', $messages(0));
            self::assertStringContainsString('régularisation', $messages(3), 'Un engagement à 0 payé devient un engagement du montant payé.');
            self::assertStringContainsString('sans date', $messages(4));
            self::assertStringContainsString('rien à enregistrer', $messages(5));

            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $fichier()]);
            self::assertResponseStatusCodeSame(201);
            $this->em->clear();

            $depenses = $this->em->getRepository(Depense::class)->findAll();
            self::assertCount(3, $depenses, 'Une dépense par ligne qui en porte une.');
            foreach ($depenses as $depense) {
                self::assertSame(StatutEcriture::VALIDE, $depense->getStatut(), 'Le RSE valide ses propres écritures.');
                self::assertSame(StatutEcriture::VALIDE, $depense->getEngagement()->getStatut());
            }

            $regularisation = $this->em->getRepository(Engagement::class)->findOneBy(['observations' => 'CSS/PRESTATIONS FAMILIALES']);
            self::assertNotNull($regularisation);
            self::assertSame(17_640, $regularisation->getMontant()->versFcfa(), "L'engagement vaut exactement ce qui a été payé.");

            // Réimporté, le même fichier ne recrée ni engagement ni dépense.
            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $fichier()]);
            self::assertResponseStatusCodeSame(201);
            self::assertSame(0, $this->corps($client)['resume']['creations']);
            self::assertSame(4, $this->corps($client)['resume']['existantes']);
            $this->em->clear();
            self::assertCount(3, $this->em->getRepository(Depense::class)->findAll());
        } finally {
            $this->rollback();
        }
    }

    /**
     * Le cas qui a motivé le nouveau modèle : l'historique des engagements
     * est déjà chargé, et le fichier n'apporte que les paiements. Sans
     * rattachement à l'engagement en place, ces dépenses n'entreraient
     * jamais.
     */
    public function testLesDepensesSeRattachentAUnEngagementDejaImporte(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = $f['annee'];
            $date = "15/03/{$annee}";
            $this->connecter($client, 'rse@example.test');

            $sansDepense = fn (): UploadedFile => $this->classeur([
                self::ENTETES_EXTRAIT,
                ['9.1.1', 'Fournitures', '400000', $date, 'TABLETTES', '', '', ''],
            ]);
            $avecDepense = fn (): UploadedFile => $this->classeur([
                self::ENTETES_EXTRAIT,
                ['9.1.1', 'Fournitures', '400000', $date, 'TABLETTES', '400000', "20/03/{$annee}", 'CHQ-1'],
            ]);

            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $sansDepense()]);
            self::assertResponseStatusCodeSame(201);
            $this->em->clear();
            self::assertCount(0, $this->em->getRepository(Depense::class)->findAll());

            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $avecDepense()]);
            self::assertResponseStatusCodeSame(201);
            $resume = $this->corps($client)['resume'];
            self::assertSame(0, $resume['creations']);
            self::assertSame(1, $resume['misesAJour'], "L'engagement est déjà là : seule la dépense est ajoutée.");
            $this->em->clear();
            self::assertCount(1, $this->em->getRepository(Depense::class)->findAll());
            self::assertCount(1, $this->em->getRepository(Engagement::class)->findAll(), "L'engagement n'est pas dupliqué.");
        } finally {
            $this->rollback();
        }
    }

    /**
     * Décision du 31/12/2026 : un code comptable hors table s'associe à une
     * ligne du PTBA depuis la fenêtre d'import, une fois par code. Le RSE
     * seul en décide, et le choix est journalisé.
     */
    public function testUnCodeInconnuSAssocieUneFoisPourToutes(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = $f['annee'];
            $json = ['CONTENT_TYPE' => 'application/json'];
            $fichier = fn (): UploadedFile => $this->classeur([
                ['Code', 'Ligne', 'Nature', 'Montant (FCFA)', 'Date d\'engagement', 'Oppération'],
                ['12211', 'Enquête de Suivi (ESA)', 'Fournitures', '100000', "15/03/{$annee}", 'CARBURANT'],
                ['12211', 'Enquête de Suivi (ESA)', 'Fournitures', '200000', "16/03/{$annee}", 'PAPIER'],
                ['12211', 'Enquête de Suivi (ESA)', 'Fournitures', '-7000', "16/03/{$annee}", 'REGUL'],
                ['99', 'Code tronqué', 'Fournitures', '5000', "16/03/{$annee}", 'DIVERS'],
            ]);

            $this->connecter($client, 'gestion@example.test');
            $client->request('POST', '/api/v1/imports/engagements', files: ['fichier' => $fichier()]);
            self::assertResponseIsSuccessful();
            $apercu = $this->corps($client);
            self::assertSame(4, $apercu['resume']['erreurs']);
            self::assertSame('code_inconnu', $apercu['lignes'][0]['cause']);
            self::assertSame('12211', $apercu['lignes'][0]['code']);
            self::assertSame('Enquête de Suivi (ESA)', $apercu['lignes'][0]['libelleComptable']);
            self::assertSame(100_000, $apercu['lignes'][0]['montant']);
            self::assertSame($annee, $apercu['lignes'][0]['exercice']);
            self::assertNull($apercu['lignes'][3]['code'], 'Un code qui n\'a pas cinq chiffres ne s\'associe pas.');

            $client->request('GET', '/api/v1/codes-comptables');
            self::assertResponseIsSuccessful();
            $liste = $this->corps($client);
            self::assertSame([], $liste['donnees']);
            $parLibelle = array_column($liste['lignes'], null, 'libelle');
            self::assertArrayHasKey('9.1.1 — Activité sans ligne', $parLibelle);
            self::assertArrayNotHasKey('9.1.2 — Activité à lignes', $parLibelle, 'Une activité à lignes ne porte pas d\'engagement.');
            $dotee = json_encode(['sousActivite' => $parLibelle['9.1.2 — Ligne dotée']['uuid'], 'libelleComptable' => 'Enquête de Suivi (ESA)'], \JSON_THROW_ON_ERROR);

            // Ni le gestionnaire, ni le coordonnateur, ni l'administrateur.
            foreach (['gestion', 'coord', 'admin', 'focal'] as $compte) {
                $this->connecter($client, $compte.'@example.test');
                $client->request('PUT', '/api/v1/codes-comptables/12211', server: $json, content: $dotee);
                self::assertResponseStatusCodeSame(403, $compte);
            }

            $this->connecter($client, 'rse@example.test');
            $client->request('PUT', '/api/v1/codes-comptables/12211', server: $json, content: $dotee);
            self::assertResponseIsSuccessful();
            self::assertSame('9.1.2 — Ligne dotée', $this->corps($client)['ligne']['libelle']);

            // Un code tenu par la table livrée, et une activité qui a des lignes : refusés.
            $client->request('PUT', '/api/v1/codes-comptables/41111', server: $json, content: $dotee);
            self::assertResponseStatusCodeSame(422);
            $aLignes = $this->em->getRepository(Activite::class)->findOneBy(['code' => '9.1.2']);
            self::assertNotNull($aLignes);
            $client->request('PUT', '/api/v1/codes-comptables/12221', server: $json, content: json_encode(['activite' => $aLignes->getUuid()->toRfc4122()], \JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(422);

            // Le même fichier : les lignes du code passent toutes, sans rien
            // d'autre à faire. Le négatif isolé reste une erreur, d'une autre cause.
            $client->request('POST', '/api/v1/imports/engagements', files: ['fichier' => $fichier()]);
            $apercu = $this->corps($client);
            self::assertSame(['creation', 'creation', 'erreur', 'erreur'], array_column($apercu['lignes'], 'statut'));
            self::assertSame('negatif_isole', $apercu['lignes'][2]['cause']);
            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $fichier()]);
            self::assertResponseStatusCodeSame(201);
            $engagement = $this->em->getRepository(Engagement::class)->findOneBy(['observations' => 'CARBURANT']);
            self::assertNotNull($engagement);
            self::assertSame('Ligne dotée', $engagement->getCible()->getLibelle());

            // Changer d'avis remplace l'association, et le journal du budget garde les deux états.
            $client->request('PUT', '/api/v1/codes-comptables/12211', server: $json, content: json_encode(['activite' => $f['activite']->getUuid()->toRfc4122()], \JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            self::assertSame('Enquête de Suivi (ESA)', $this->corps($client)['libelleComptable'], 'Le libellé connu est conservé.');
            $client->request('GET', '/api/v1/codes-comptables');
            self::assertCount(1, $this->corps($client)['donnees']);

            $client->request('GET', '/api/v1/journal/budget?type=correspondance_comptable');
            self::assertResponseIsSuccessful();
            $journal = $this->corps($client)['donnees'];
            self::assertEqualsCanonicalizing(['creation', 'modification'], array_column($journal, 'action'));
            self::assertSame('12211 → Activité sans ligne', $journal[0]['reference']['libelle']);
            self::assertNull($journal[0]['reference']['montant']);
            $changement = array_column($journal, null, 'action')['modification'];
            self::assertSame('9.1.2 — Ligne dotée', $changement['avant']['lignePtba']);
            self::assertSame('9.1.1 — Activité sans ligne', $changement['apres']['lignePtba']);
        } finally {
            $this->rollback();
        }
    }

    /** La ligne associée a quitté le PTBA depuis : refus explicite, pas d'écriture sur une ligne retirée. */
    public function testUnCodeAssocieAUneLigneRetireeEstRefuse(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $rse = $this->em->getRepository(Utilisateur::class)->findOneBy(['email' => 'rse@example.test']);
            $ligne = $this->em->getRepository(SousActivite::class)->findOneBy(['libelle' => 'Ligne sans dotation']);
            self::assertNotNull($rse);
            self::assertNotNull($ligne);
            $this->em->persist(new CorrespondanceComptable('12211', $ligne, 'ESA', $rse));
            $ligne->supprimer();
            $this->em->flush();

            $this->connecter($client, 'rse@example.test');
            $client->request('POST', '/api/v1/imports/engagements', files: ['fichier' => $this->classeur([
                ['Code', 'Ligne', 'Nature', 'Montant (FCFA)', 'Date d\'engagement'],
                ['12211', 'ESA', 'Fournitures', '100000', "15/03/{$f['annee']}"],
            ])]);
            self::assertResponseIsSuccessful();
            $refusee = $this->corps($client)['lignes'][0];
            self::assertSame('code_inconnu', $refusee['cause']);
            self::assertStringContainsString('associez-le de nouveau', $refusee['messages'][0]);
        } finally {
            $this->rollback();
        }
    }

    /** Les lignes refusées, et elles seules, repartent vers la comptabilité avec leur motif. */
    public function testLesLignesEnErreurSExportent(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = $f['annee'];
            $serie = (string) \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new \DateTimeImmutable("{$annee}-03-15"));
            $fichier = fn (): UploadedFile => $this->classeur([
                self::ENTETES_ENGAGEMENTS,
                ['9.1.1', 'OK-1', 'Fournitures', '1000', "15/03/{$annee}", '', ''],
                ['9.1.1', '', 'Fournitures', '-7000', $serie, '', '=REGUL'],
                ['9.1.1', '', 'Fournitures', '0', "15/03/{$annee}", '', 'IPRES'],
            ]);

            $this->connecter($client, 'focal@example.test');
            $client->request('POST', '/api/v1/imports/engagements/erreurs.xlsx', files: ['fichier' => $fichier()]);
            self::assertResponseStatusCodeSame(403);

            $this->connecter($client, 'gestion@example.test');
            $client->request('POST', '/api/v1/imports/engagements', files: ['fichier' => $fichier()]);
            self::assertSame([null, 'negatif_isole', 'montant_nul'], array_column($this->corps($client)['lignes'], 'cause'));

            $client->request('POST', '/api/v1/imports/engagements/erreurs.xlsx', files: ['fichier' => $fichier()]);
            self::assertResponseIsSuccessful();
            $feuille = IOFactory::load($this->temporaire((string) $client->getInternalResponse()->getContent()))->getActiveSheet();
            $lignes = \array_slice($feuille->toArray(null, false, false), 3);
            self::assertCount(3, $lignes, 'L\'en-tête et les deux lignes refusées.');
            self::assertSame(['Ligne du fichier', 'Motif'], \array_slice($lignes[0], 0, 2));
            $parColonne = array_combine($lignes[0], $lignes[1]);
            self::assertSame(3, $parColonne['Ligne du fichier']);
            self::assertStringContainsString('sans ligne positive correspondante', $parColonne['Motif']);
            self::assertSame('-7000', $parColonne['Montant (FCFA)']);
            self::assertSame("15/03/{$annee}", $parColonne['Date d\'engagement'], 'Une date Excel redevient lisible.');
            self::assertSame('=REGUL', $parColonne['Oppération'], 'Du texte, jamais une formule.');
        } finally {
            $this->rollback();
        }
    }

    /**
     * Décision du 31/12/2026 : les lignes s'ajustent une à une, et l'ajustement
     * se retient sur la ligne d'origine — le même fichier, renvoyé tel quel par
     * la comptabilité, le retrouve.
     */
    public function testLesLignesSAjustentUneAUne(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = $f['annee'];
            $date = "15/03/{$annee}";
            $fichier = fn (string ...$enTete): UploadedFile => $this->classeur([
                self::ENTETES_ENGAGEMENTS,
                ...array_map(static fn (string $objet): array => ['9.1.1', '', 'Fournitures', '1000', $date, '', $objet], $enTete),
                ['9.1.1', '', 'Fournitures', '300000', $date, '', 'LOYER JANVIER'],
                ['9.1.1', '', 'Fournitures', '300000', $date, '', 'GARDIENNAGE'],
                ['9.1.1', '', 'Fournitures', '-300000', $date, '', 'ANNULATION CHARGE LOYER JANVIER'],
                ['9.1.1', '', 'Fournitures', '0', $date, '', 'REGUL IPRES'],
                ['9.1.1', '', 'Cadeaux', '5000', $date, '', 'DIVERS'],
            ]);
            $statuts = static fn (array $rapport): array => array_column($rapport['lignes'], 'statut');

            $this->connecter($client, 'gestion@example.test');
            $apercu = $this->apercu($client, $fichier());
            self::assertSame(['neutralisee', 'creation', 'neutralisee', 'erreur', 'erreur'], $statuts($apercu));
            [$loyer, $gardiennage, $annulation, $vide, $divers] = array_column($apercu['lignes'], 'ajustement');
            self::assertNull($gardiennage, 'Une ligne à créer ne s\'ajuste pas.');
            self::assertSame(['separer', 'apparier'], $annulation['actions']);
            self::assertSame($annulation, $loyer, 'La paire se règle depuis ses deux lignes, sur la négative.');
            self::assertSame([3], array_column($annulation['candidates'], 'ligne'));
            self::assertSame(['ecarter'], $vide['actions']);
            self::assertSame(['modifier'], $divers['actions']);

            // Ni le gestionnaire, ni le coordonnateur, ni l'administrateur.
            foreach (['gestion', 'coord', 'admin', 'focal'] as $compte) {
                $this->connecter($client, $compte.'@example.test');
                $this->ajuster($client, $vide, ['action' => 'ecarter']);
                self::assertResponseStatusCodeSame(403, $compte);
            }

            $this->connecter($client, 'rse@example.test');
            // Une ligne qui porte un montant ne s'écarte pas, une ligne vide ne se sépare pas.
            $this->ajuster($client, $annulation, ['action' => 'ecarter']);
            self::assertResponseStatusCodeSame(422);
            $this->ajuster($client, $vide, ['action' => 'separer']);
            self::assertResponseStatusCodeSame(422);
            $this->ajuster($client, $annulation, ['action' => 'apparier', 'identiteCible' => $divers['identite'], 'rangCible' => 1]);
            self::assertResponseStatusCodeSame(422, 'Un autre montant : rien à effacer.');
            $this->ajuster($client, $divers, ['action' => 'modifier']);
            self::assertResponseStatusCodeSame(422, 'Une correction vide n\'en est pas une.');

            $this->ajuster($client, $vide, ['action' => 'ecarter']);
            self::assertResponseIsSuccessful();
            $this->ajuster($client, $annulation, ['action' => 'apparier', 'identiteCible' => $annulation['candidates'][0]['identite'], 'rangCible' => $annulation['candidates'][0]['rang']]);
            self::assertResponseIsSuccessful();
            $this->ajuster($client, $divers, ['action' => 'modifier', 'nature' => 'atelier', 'date' => "{$annee}-04-02", 'observations' => 'ATELIER DE LANCEMENT']);
            self::assertResponseIsSuccessful();

            // Une ligne insérée en tête : les ajustements suivent leur ligne, pas son numéro.
            $apercu = $this->apercu($client, $fichier('PAPIER'));
            self::assertSame(['creation', 'creation', 'neutralisee', 'neutralisee', 'ecartee', 'creation'], $statuts($apercu));
            self::assertSame(1, $apercu['resume']['ecartees']);
            self::assertStringContainsString('choisi à l\'import', implode(' ', $apercu['lignes'][2]['messages']));
            self::assertStringContainsString('nature « Atelier', implode(' ', $apercu['lignes'][5]['messages']));
            self::assertSame(['modifier', 'retire'], $apercu['lignes'][5]['ajustement']['actions']);
            self::assertSame('atelier', $apercu['lignes'][5]['ajustement']['corrections']['nature']);

            // La paire séparée rend sa ligne positive, et le négatif redevient à traiter.
            $this->ajuster($client, $annulation, ['action' => 'separer']);
            self::assertResponseIsSuccessful();
            $apercu = $this->apercu($client, $fichier());
            self::assertSame(['creation', 'creation', 'erreur', 'ecartee', 'creation'], $statuts($apercu));
            self::assertSame('negatif_isole', $apercu['lignes'][2]['cause']);
            self::assertSame(['deduire', 'apparier', 'retire'], $apercu['lignes'][2]['ajustement']['actions']);

            // Importée avec ses corrections, la ligne est reconnue ensuite.
            $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $fichier()]);
            self::assertResponseStatusCodeSame(201);
            $atelier = $this->em->getRepository(Engagement::class)->findOneBy(['observations' => 'ATELIER DE LANCEMENT']);
            self::assertNotNull($atelier);
            self::assertSame('atelier', $atelier->getNature()->value);
            self::assertSame("{$annee}-04-02", $atelier->getDateEngagement()->format('Y-m-d'));
            $apercu = $this->apercu($client, $fichier());
            self::assertSame(['existante', 'existante', 'erreur', 'ecartee', 'existante'], $statuts($apercu));
            self::assertNull($apercu['lignes'][4]['ajustement'], 'Enregistrée, elle se corrige dans SISEP.');

            // Retour au fichier : la paire se reforme, mais le loyer est déjà
            // enregistré. SISEP ne l'annule pas de lui-même, il le signale.
            $this->ajuster($client, $annulation, ['action' => 'retire']);
            self::assertResponseIsSuccessful();
            $apercu = $this->apercu($client, $fichier());
            self::assertSame(['neutralisee', 'existante', 'neutralisee', 'ecartee', 'existante'], $statuts($apercu));
            self::assertSame([true, false, false, false, false], array_column($apercu['lignes'], 'attention'));
            self::assertStringContainsString('déjà enregistré dans SISEP', implode(' ', $apercu['lignes'][0]['messages']));

            $client->request('GET', '/api/v1/journal/budget?type=ajustement_import');
            self::assertResponseIsSuccessful();
            $journal = $this->corps($client)['donnees'];
            self::assertCount(5, $journal, 'Trois décisions, puis deux changements sur la même ligne.');
            self::assertSame('ANNULATION CHARGE LOYER JANVIER', $journal[0]['reference']['libelle']);
        } finally {
            $this->rollback();
        }
    }

    /**
     * Un montant négatif partiel se déduit de l'engagement qu'il réduit. Une
     * écriture validée ne se réécrit pas : elle est annulée avec le motif, puis
     * ressaisie, paiement compris — et le fichier, qui porte toujours l'ancien
     * montant, ne recrée rien.
     */
    public function testUnMontantNegatifSeDeduitDUnEngagement(): void
    {
        [$client, $f] = $this->demarrer();

        try {
            $annee = $f['annee'];
            $date = "15/03/{$annee}";
            $fichier = fn (): UploadedFile => $this->classeur([
                self::ENTETES_EXTRAIT,
                ['9.1.1', 'Travaux (construction, réaménagement…)', '3162400', $date, 'TRAVAUX CLOISONNEMENT', '3162400', "20/03/{$annee}", 'CHQ-438'],
                ['9.1.1', 'Fournitures', '900000', $date, 'LICENCES', '100000', "21/03/{$annee}", 'CHQ-427'],
                ['9.1.1', 'Travaux (construction, réaménagement…)', '-300428', $date, 'PENALITES TRAVAUX CLOISONNEMENT', '', '', ''],
                ['9.1.1', 'Fournitures', '-50000', $date, 'AVOIR LICENCES', '', '', ''],
                ['9.1.1', 'Fournitures', '-850000', $date, 'RESILIATION LICENCES', '', '', ''],
            ]);
            $importer = function () use ($client, $fichier): array {
                $client->request('POST', '/api/v1/imports/engagements', parameters: ['confirmer' => '1'], files: ['fichier' => $fichier()]);
                self::assertResponseStatusCodeSame(201);

                return $this->corps($client);
            };
            $vigueur = function (): array {
                $this->em->clear();
                $montants = [];
                foreach ($this->em->getRepository(Engagement::class)->findBy(['statut' => StatutEcriture::VALIDE], ['id' => 'ASC']) as $e) {
                    $paye = array_map(static fn (Depense $d): int => $d->getMontant()->versFcfa(), $this->em->getRepository(Depense::class)->findBy(['engagement' => $e, 'statut' => StatutEcriture::VALIDE]));
                    $montants[$e->getObservations()] = [$e->getMontant()->versFcfa(), array_sum($paye)];
                }
                ksort($montants);

                return $montants;
            };

            $this->connecter($client, 'rse@example.test');
            $rapport = $importer();
            self::assertSame(['creation', 'creation', 'erreur', 'erreur', 'erreur'], array_column($rapport['lignes'], 'statut'));
            [, , $penalite, $avoir, $resiliation] = array_column($rapport['lignes'], 'ajustement');
            self::assertSame(['deduire'], $penalite['actions']);

            // Le plus voisin par l'objet d'abord ; un engagement trop petit n'est pas proposé.
            $possibles = $this->possibles($client, $penalite);
            self::assertSame(['TRAVAUX CLOISONNEMENT', 'LICENCES'], array_column($possibles, 'objet'));
            self::assertSame([3_162_400, 3_162_400, 1], [$possibles[0]['montant'], $possibles[0]['paye'], $possibles[0]['paiements']]);
            $travaux = $possibles[0]['uuid'];
            $licences = $possibles[1]['uuid'];

            // Soldé, l'engagement ne peut pas descendre sous son paiement : le
            // RSE dit ce qui a réellement été payé. Et rien sans motif.
            $this->deduire($client, $penalite, ['engagement' => $travaux, 'motif' => '  ', 'montantPaye' => 2_861_972]);
            self::assertResponseStatusCodeSame(422);
            foreach ([null, 3_000_000] as $paye) {
                $this->deduire($client, $penalite, ['engagement' => $travaux, 'motif' => 'Pénalités de retard', 'montantPaye' => $paye]);
                self::assertResponseStatusCodeSame(422);
                self::assertStringContainsString('réellement payé', $this->corps($client)['detail']);
            }
            self::assertSame(['LICENCES' => [900_000, 100_000], 'TRAVAUX CLOISONNEMENT' => [3_162_400, 3_162_400]], $vigueur(), 'Un refus ne change rien.');

            $this->deduire($client, $penalite, ['engagement' => $travaux, 'motif' => 'Pénalités de retard', 'montantPaye' => 2_861_972]);
            self::assertResponseStatusCodeSame(201);
            // Payé en partie, l'autre garde son paiement tel quel.
            $this->deduire($client, $avoir, ['engagement' => $licences, 'motif' => 'Avoir du fournisseur']);
            self::assertResponseStatusCodeSame(201);
            $attendu = ['LICENCES' => [850_000, 100_000], 'TRAVAUX CLOISONNEMENT' => [2_861_972, 2_861_972]];
            self::assertSame($attendu, $vigueur());
            $annule = $this->em->getRepository(Engagement::class)->findOneBy(['uuid' => \Symfony\Component\Uid\Uuid::fromString($travaux)]);
            self::assertSame(StatutEcriture::ANNULE, $annule?->getStatut());
            self::assertSame('Pénalités de retard', $annule->getMotifAnnulation());

            // Deux fois la même déduction : refusée.
            $this->deduire($client, $penalite, ['engagement' => $this->possibles($client, $penalite)[0]['uuid'], 'motif' => 'Encore', 'montantPaye' => 1]);
            self::assertResponseStatusCodeSame(422);
            $this->ajuster($client, $penalite, ['action' => 'separer']);
            self::assertResponseStatusCodeSame(422, 'Une déduction faite ne se remplace pas par un autre ajustement.');

            // Le même fichier, renvoyé tel quel : rien ne se recrée, ni engagement ni paiement.
            $rapport = $importer();
            self::assertSame(['existante', 'existante', 'existante', 'existante', 'erreur'], array_column($rapport['lignes'], 'statut'));
            self::assertStringContainsString('Déduite de « TRAVAUX CLOISONNEMENT »', $rapport['lignes'][2]['messages'][0]);
            self::assertNull($rapport['lignes'][2]['ajustement']);
            self::assertSame($attendu, $vigueur());

            // Une seconde déduction sur l'engagement déjà réduit l'annule en
            // totalité, paiement compris : la ligne ne revient pas pour autant.
            $reduit = array_column($this->possibles($client, $resiliation), 'uuid', 'montant')[850_000];
            $this->deduire($client, $resiliation, ['engagement' => $reduit, 'motif' => 'Contrat résilié']);
            self::assertResponseStatusCodeSame(201);
            self::assertSame(0, $this->corps($client)['montant']);
            self::assertSame(0, $importer()['resume']['creations']);
            self::assertSame(['TRAVAUX CLOISONNEMENT' => [2_861_972, 2_861_972]], $vigueur());

            // L'engagement réduit annulé à la main : la déduction est défaite,
            // la ligne négative redevient à traiter et l'autre s'importe de nouveau.
            foreach (['depenses', 'engagements'] as $table) {
                $this->em->getConnection()->executeStatement("UPDATE {$table} SET statut = 'annule'");
            }
            $this->em->clear();
            $apercu = $this->apercu($client, $fichier());
            self::assertSame(['creation', 'existante', 'erreur', 'existante', 'existante'], array_column($apercu['lignes'], 'statut'));
            self::assertSame(['deduire'], $apercu['lignes'][2]['ajustement']['actions']);
        } finally {
            $this->rollback();
        }
    }

    /** @return array<string, mixed> */
    private function apercu(KernelBrowser $client, UploadedFile $fichier): array
    {
        $client->request('POST', '/api/v1/imports/engagements', files: ['fichier' => $fichier]);
        self::assertResponseIsSuccessful();

        return $this->corps($client);
    }

    /**
     * @param array<string, mixed> $ligne
     * @param array<string, mixed> $decision
     */
    private function ajuster(KernelBrowser $client, array $ligne, array $decision): void
    {
        $this->envoyer($client, 'PUT', '', $ligne, $decision);
    }

    /**
     * @param array<string, mixed> $ligne
     * @param array<string, mixed> $decision
     */
    private function deduire(KernelBrowser $client, array $ligne, array $decision): void
    {
        $this->envoyer($client, 'POST', '/deduction', $ligne, $decision);
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return list<array<string, mixed>>
     */
    private function possibles(KernelBrowser $client, array $ligne): array
    {
        $this->envoyer($client, 'POST', '/engagements', $ligne, []);
        self::assertResponseIsSuccessful();

        return $this->corps($client)['donnees'];
    }

    /**
     * @param array<string, mixed> $ligne
     * @param array<string, mixed> $corps
     */
    private function envoyer(KernelBrowser $client, string $methode, string $chemin, array $ligne, array $corps): void
    {
        $client->request($methode, '/api/v1/ajustements-import'.$chemin, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['identite' => $ligne['identite'], 'rang' => $ligne['rang'], ...$corps], \JSON_THROW_ON_ERROR));
    }

    public function testLeClasseurDeLaRevueAMiParcours(): void
    {
        [$client] = $this->demarrer();

        try {
            $this->connecter($client, 'focal@example.test');
            $client->request('GET', '/api/v1/exports/donnees/revue-mi-parcours.xlsx');
            self::assertResponseStatusCodeSame(403, 'Réservé à l\'équipe du projet.');

            $this->connecter($client, 'rse@example.test');
            $client->request('GET', '/api/v1/exports/donnees/revue-mi-parcours.xlsx');
            $contenu = (string) $client->getInternalResponse()->getContent();
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('spreadsheetml', (string) $client->getResponse()->headers->get('Content-Type'));

            $chemin = $this->temporaire($contenu);
            $classeur = IOFactory::load($chemin);
            self::assertSame(
                ['Synthèse', 'Cadre de résultats', 'Exécution composantes', 'Activités', 'Exécution pluriannuelle', 'Engagements par nature', 'Reporting structures', 'Points d\'attention'],
                $classeur->getSheetNames(),
            );

            // IND-A : référence 0, objectif intermédiaire 5, cible 10, valeur validée 6.
            $resultats = $classeur->getSheetByName('Cadre de résultats');
            self::assertNotNull($resultats);
            $lignes = $resultats->toArray(null, true, false);
            $parCode = [];
            foreach (\array_slice($lignes, 4) as $ligne) {
                $parCode[$ligne[0]] = $ligne;
            }
            self::assertEqualsWithDelta(1.2, $parCode['IND-A'][14], 0.0001, 'Progression vers l\'objectif intermédiaire : (6 − 0) / (5 − 0).');
            self::assertSame('Atteint', $parCode['IND-A'][15]);
            self::assertEqualsWithDelta(0.6, $parCode['IND-A'][16], 0.0001, 'Progression vers la cible : (6 − 0) / (10 − 0).');
            self::assertSame('Non renseigné', $parCode['IND-B'][15]);
        } finally {
            $this->rollback();
        }
    }

    /**
     * @param array<string, mixed> $f
     *
     * @return array<string, Engagement>
     */
    private function engagements(array $f): array
    {
        $gestion = $this->em->getRepository(Utilisateur::class)->findOneBy(['email' => 'gestion@example.test']);
        $coord = $this->em->getRepository(Utilisateur::class)->findOneBy(['email' => 'coord@example.test']);
        $exercice = $this->em->getRepository(Exercice::class)->find($f['exercice']->getId());
        $activite = $this->em->getRepository(Activite::class)->find($f['activite']->getId());
        self::assertNotNull($gestion);
        self::assertNotNull($coord);
        self::assertNotNull($exercice);
        self::assertNotNull($activite);

        $resultat = [];
        foreach (['BC-1' => [4_000_000, true], 'BC-2' => [500_000, false]] as $reference => [$montant, $valide]) {
            $e = new Engagement($activite, $exercice, \App\Enum\NatureEngagement::FOURNITURES, Montant::fromFcfa($montant), new \DateTimeImmutable(), $gestion);
            $e->setReferenceMarche($reference);
            if ($valide) {
                $e->valider($coord);
            }
            $this->em->persist($e);
            $resultat[$reference] = $e;
        }
        $this->em->flush();

        return $resultat;
    }

    /** @return array{0: KernelBrowser, 1: array<string, mixed>} */
    private function demarrer(): array
    {
        $client = static::createClient();
        $client->disableReboot();

        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $hasher = $container->get(UserPasswordHasherInterface::class);

        $referentiel = $container->get(ReferentielApplicatif::class);
        $roles = $referentiel->semerRoles($referentiel->semerPermissions());

        $structure = new Structure('IMP-T', 'Structure import', TypeStructure::DIRECTION_ANSD);
        $this->em->persist($structure);

        foreach ([
            'gestion' => ['gestionnaire_budgetaire', null],
            'rse' => ['responsable_suivi_evaluation', null],
            'coord' => ['coordonnateur', null],
            'admin' => ['administrateur', null],
            'focal' => ['point_focal_structure', $structure],
        ] as $nom => [$codeRole, $portee]) {
            $u = new Utilisateur($nom.'@example.test', 'temp', 'Test', $nom);
            $u->setMotDePasseHash($hasher->hashPassword($u, self::MOT_DE_PASSE));
            $u->marquerMdpChange();
            $this->em->persist($u);
            $this->em->persist(new UtilisateurRole($u, $roles[$codeRole], $portee));
        }

        $annee = (int) date('Y');
        $projet = new Projet('TESTIMP', 'Projet import', 'Banque mondiale', new \DateTimeImmutable(($annee - 1).'-01-01'), new \DateTimeImmutable(($annee + 2).'-12-31'));
        $this->em->persist($projet);
        $exercice = new Exercice($projet, $annee, new \DateTimeImmutable("{$annee}-01-01"), new \DateTimeImmutable("{$annee}-12-31"));
        $this->em->persist($exercice);
        $composante = new Composante($projet, '9', 'Composante import');
        $this->em->persist($composante);
        $sousComposante = new SousComposante($composante, '9.1', 'Sous-composante import');
        $this->em->persist($sousComposante);

        // 9.1.1 sans ligne, dotée de 10 M ; 9.1.2 avec une ligne dotée de 5 M et une sans dotation.
        $activite = new Activite($sousComposante, '9.1.1', 'Activité sans ligne', $structure);
        $activiteLignes = new Activite($sousComposante, '9.1.2', 'Activité à lignes', $structure);
        $this->em->persist($activite);
        $this->em->persist($activiteLignes);
        $ligneDotee = new SousActivite($activiteLignes, 'Ligne dotée');
        $ligneSansDotation = new SousActivite($activiteLignes, 'Ligne sans dotation');
        $this->em->persist($ligneDotee);
        $this->em->persist($ligneSansDotation);
        $auteur = new Utilisateur('auteur.dotation@example.test', 'temp', 'Test', 'Auteur');
        $this->em->persist($auteur);
        $this->em->persist(new Dotation($activite, $exercice, Montant::fromFcfa(10_000_000), $auteur));
        $this->em->persist(new Dotation($ligneDotee, $exercice, Montant::fromFcfa(5_000_000), $auteur));

        // Cadre de résultats : IND-A renseigné et validé, IND-B sans valeur.
        foreach (['IND-A', 'IND-B'] as $code) {
            $indicateur = new Indicateur($projet, $code, "Indicateur {$code}", TypeIndicateur::IRI, 'Nombre', SensIndicateur::CROISSANT, '0', new \DateTimeImmutable(($annee - 1).'-01-01'), '10', new \DateTimeImmutable(($annee + 2).'-12-31'), FrequenceIndicateur::ANNUELLE, 'Source');
            $indicateur->setValeurIntermediaire('5');
            $indicateur->setDateIntermediaire(new \DateTimeImmutable("{$annee}-12-31"));
            $this->em->persist($indicateur);
            if ('IND-A' === $code) {
                $valeur = new IndicateurValeur($indicateur, new \DateTimeImmutable("{$annee}-06-30"), '6', $auteur);
                $valeur->valider($auteur);
                $this->em->persist($valeur);
            }
        }

        $this->em->flush();

        return [$client, ['exercice' => $exercice, 'activite' => $activite, 'annee' => $annee]];
    }

    /** @param list<list<string>> $lignes */
    private function classeur(array $lignes): UploadedFile
    {
        $classeur = new Spreadsheet();
        $classeur->getActiveSheet()->setTitle('Données');
        $classeur->getActiveSheet()->fromArray($lignes, null, 'A1', true);
        $chemin = $this->temporaire('');
        (new Xlsx($classeur))->save($chemin);

        return new UploadedFile($chemin, 'import.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** Le fichier envoyé est déplacé ou consommé : un second envoi part d'une copie. */
    private function copie(UploadedFile $fichier): UploadedFile
    {
        return new UploadedFile($this->temporaire((string) file_get_contents($fichier->getPathname())), $fichier->getClientOriginalName(), $fichier->getClientMimeType(), null, true);
    }

    private function temporaire(string $contenu): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'sisep_import_budget_');
        self::assertNotFalse($chemin);
        file_put_contents($chemin, $contenu);
        $this->temporaires[] = $chemin;

        return $chemin;
    }

    private function connecter(KernelBrowser $client, string $email): void
    {
        $client->request('POST', '/api/v1/auth/connexion', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => $email,
            'motDePasse' => self::MOT_DE_PASSE,
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
    }

    /** @return array<string, mixed> */
    private function corps(KernelBrowser $client): array
    {
        return json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function rollback(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
    }

    protected function tearDown(): void
    {
        $this->rollback();
        foreach ($this->temporaires as $chemin) {
            @unlink($chemin);
        }
        parent::tearDown();
    }
}
