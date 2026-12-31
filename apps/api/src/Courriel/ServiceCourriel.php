<?php

declare(strict_types=1);

namespace App\Courriel;

use App\Alerte\AlerteExecution;
use App\Alerte\FenetreTrimestre;
use App\Entity\InvitationIndicateur;
use App\Entity\RapportPeriodique;
use App\Entity\Utilisateur;
use App\Enum\MotifAlerteTrimestre;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Courriels applicatifs (création de compte, relance de reporting,
 * invitation sur un indicateur, changement de mot de passe, échéance de
 * contrat, exécution budgétaire du trimestre).
 *
 * Règle structurante : un échec d'envoi n'interrompt jamais l'écriture
 * métier qui l'a déclenché. Une coupure SMTP ne doit pas empêcher de créer
 * un compte ni de relancer une structure — l'erreur est journalisée et la
 * méthode renvoie false, à charge de l'appelant d'en informer l'IHM s'il le
 * souhaite. L'expéditeur n'est pas fixé ici : il vient de l'en-tête `From`
 * de config/packages/mailer.yaml (variables MAILER_EXPEDITEUR_*).
 */
final class ServiceCourriel
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(APP_URL_WEB)%')] private readonly string $urlWeb,
    ) {
    }

    public function compteCree(Utilisateur $utilisateur, string $motDePasseTemporaire): bool
    {
        $nom = $this->proteger($utilisateur->getNomComplet());
        $email = $this->proteger($utilisateur->getEmail());
        $motDePasse = $this->proteger($motDePasseTemporaire);
        $bouton = $this->bouton($this->urlWeb.'/connexion', 'Me connecter');

        $corps = <<<HTML
            <p>Bonjour {$nom},</p>
            <p>Un compte vient de vous être ouvert sur SISEP, la plateforme de suivi-évaluation du projet PHASAOC.</p>
            <table role="presentation" style="border-collapse:collapse;margin:16px 0">
              <tr><td style="padding:4px 16px 4px 0;color:#5b6472">Identifiant</td><td style="font-family:monospace">{$email}</td></tr>
              <tr><td style="padding:4px 16px 4px 0;color:#5b6472">Mot de passe temporaire</td><td style="font-family:monospace;font-weight:700">{$motDePasse}</td></tr>
            </table>
            <p>Ce mot de passe est à usage unique : l'application vous demandera d'en choisir un nouveau dès votre première connexion.</p>
            {$bouton}
            <p style="color:#5b6472;font-size:13px">Si vous n'attendiez pas cette ouverture de compte, signalez-le à la coordination du projet.</p>
            HTML;

        return $this->envoyer($utilisateur->getEmail(), 'Votre compte SISEP a été créé', 'Votre compte SISEP', $corps);
    }

    public function motDePasseReinitialise(Utilisateur $utilisateur, string $motDePasseTemporaire): bool
    {
        $nom = $this->proteger($utilisateur->getNomComplet());
        $email = $this->proteger($utilisateur->getEmail());
        $motDePasse = $this->proteger($motDePasseTemporaire);
        $bouton = $this->bouton($this->urlWeb.'/connexion', 'Me connecter');

        $corps = <<<HTML
            <p>Bonjour {$nom},</p>
            <p>L'administrateur de SISEP vous a attribué un nouveau mot de passe temporaire. L'ancien ne fonctionne plus.</p>
            <table role="presentation" style="border-collapse:collapse;margin:16px 0">
              <tr><td style="padding:4px 16px 4px 0;color:#5b6472">Identifiant</td><td style="font-family:monospace">{$email}</td></tr>
              <tr><td style="padding:4px 16px 4px 0;color:#5b6472">Mot de passe temporaire</td><td style="font-family:monospace;font-weight:700">{$motDePasse}</td></tr>
            </table>
            <p>Ce mot de passe est à usage unique : l'application vous demandera d'en choisir un nouveau dès votre connexion.</p>
            {$bouton}
            <p style="color:#5b6472;font-size:13px">Si vous n'avez pas demandé de nouveau mot de passe, signalez-le à la coordination du projet.</p>
            HTML;

        return $this->envoyer($utilisateur->getEmail(), 'Votre nouveau mot de passe SISEP', 'Nouveau mot de passe', $corps);
    }

    public function relanceRapport(RapportPeriodique $rapport, string $destinataire, \DateTimeImmutable $maintenant): bool
    {
        $structure = $rapport->getStructure();
        $periode = $rapport->getPeriode()->value.' '.$rapport->getExercice()->getAnnee();
        $echeance = $rapport->getDateEcheance()->format('d/m/Y');
        $joursDeRetard = (int) $rapport->getDateEcheance()->diff($maintenant)->days;
        $sigle = $this->proteger($structure->getSigle());
        $bouton = $this->bouton($this->urlWeb.'/mes-rapports', 'Transmettre le rapport');

        $corps = <<<HTML
            <p>Bonjour,</p>
            <p>Le rapport périodique <strong>{$this->proteger($periode)}</strong> de la structure <strong>{$sigle}</strong>
            était attendu pour le <strong>{$this->proteger($echeance)}</strong>, soit {$joursDeRetard} jour(s) de retard.</p>
            <p>Merci de le transmettre depuis l'écran « Mes rapports » de SISEP.</p>
            {$bouton}
            HTML;

        $sujet = \sprintf('Relance — rapport %s attendu (%s)', $periode, $structure->getSigle());

        return $this->envoyer($destinataire, $sujet, 'Relance de reporting', $corps);
    }

    public function invitationIndicateur(InvitationIndicateur $invitation): bool
    {
        $indicateur = $invitation->getIndicateur();
        $invite = $invitation->getUtilisateur();
        $nom = $this->proteger($invite->getNomComplet());
        $parrain = $this->proteger($invitation->getInvitePar()->getNomComplet());
        $libelle = $this->proteger($indicateur->getCode().' — '.$indicateur->getLibelle());
        $bouton = $this->bouton($this->urlWeb.'/indicateurs/'.$indicateur->getUuid()->toRfc4122(), "Ouvrir l'indicateur");

        $corps = <<<HTML
            <p>Bonjour {$nom},</p>
            <p>{$parrain} vous a ouvert l'accès à l'indicateur <strong>{$libelle}</strong> dans SISEP.</p>
            <p>Vous pouvez désormais le consulter et y saisir ses valeurs périodiques. Cet accès ne porte que sur cet
            indicateur précis.</p>
            {$bouton}
            HTML;

        $sujet = \sprintf("Vous êtes invité à renseigner l'indicateur %s", $indicateur->getCode());

        return $this->envoyer($invite->getEmail(), $sujet, 'Invitation à saisir un indicateur', $corps);
    }

    /**
     * Digest des contrats qui arrivent à terme — un courriel récapitulatif
     * par destinataire, jamais un courriel par contrat : l'UGP suit une
     * centaine d'agents, et une alerte par ligne rendrait la boîte
     * inutilisable le jour où dix contrats tombent ensemble.
     *
     * @param list<array{nomComplet: string, fonction: string, dateFin: string, jours: int}> $contrats
     */
    public function echeancesContrats(string $destinataire, array $contrats): bool
    {
        $lignes = '';
        foreach ($contrats as $contrat) {
            $jours = $contrat['jours'];
            $delai = match (true) {
                $jours < 0 => \sprintf('échu depuis %d jour(s)', abs($jours)),
                0 === $jours => "échoit aujourd'hui",
                default => \sprintf('dans %d jour(s)', $jours),
            };
            $lignes .= \sprintf(
                '<tr><td style="padding:6px 16px 6px 0;border-top:1px solid #e3e5e8">%s</td>'
                .'<td style="padding:6px 16px 6px 0;border-top:1px solid #e3e5e8;color:#5b6472">%s</td>'
                .'<td style="padding:6px 0;border-top:1px solid #e3e5e8;font-family:monospace">%s</td>'
                .'<td style="padding:6px 0 6px 16px;border-top:1px solid #e3e5e8">%s</td></tr>',
                $this->proteger($contrat['nomComplet']),
                $this->proteger($contrat['fonction']),
                $this->proteger($contrat['dateFin']),
                $this->proteger($delai),
            );
        }

        $nombre = \count($contrats);
        $bouton = $this->bouton($this->urlWeb.'/ressources-humaines', 'Ouvrir le suivi RH');

        $corps = <<<HTML
            <p>Bonjour,</p>
            <p>{$nombre} contrat(s) du personnel technique arrivent à échéance.</p>
            <table role="presentation" style="border-collapse:collapse;margin:16px 0;font-size:14px">
              <tr><th align="left" style="padding:0 16px 6px 0">Agent</th><th align="left" style="padding:0 16px 6px 0">Fonction</th><th align="left" style="padding:0 0 6px">Fin</th><th align="left" style="padding:0 0 6px 16px">Échéance</th></tr>
              {$lignes}
            </table>
            <p>Un renouvellement se saisit comme un nouveau contrat : la période précédente reste visible dans l'historique de l'agent.</p>
            {$bouton}
            HTML;

        $sujet = \sprintf('%d contrat(s) du PHASAOC arrivent à échéance', $nombre);

        return $this->envoyer($destinataire, $sujet, 'Échéances de contrat', $corps);
    }

    /**
     * Le même rappel, adressé à l'intéressé (décision de l'UGP du
     * 30/12/2026). Jusque-là, seule l'UGP était prévenue : l'agent
     * découvrait la fin de son contrat le jour où elle tombait.
     *
     * Volontairement sobre : le courriel ne dit que ce qui concerne la
     * personne — sa fonction, sa date de fin — et renvoie vers l'UGP pour la
     * suite. Il ne porte aucun lien vers SISEP, où la plupart des
     * contractuels n'ont pas de compte.
     */
    public function echeanceContratAgent(string $destinataire, string $nomComplet, string $fonction, string $dateFin, int $jours): bool
    {
        $nom = $this->proteger($nomComplet);
        $poste = $this->proteger($fonction);
        $fin = $this->proteger($dateFin);
        $delai = match (true) {
            $jours < 0 => \sprintf('a pris fin il y a %d jour(s)', abs($jours)),
            0 === $jours => "prend fin aujourd'hui",
            default => \sprintf('prend fin dans %d jour(s)', $jours),
        };
        $delaiProtege = $this->proteger($delai);

        $corps = <<<HTML
            <p>Bonjour {$nom},</p>
            <p>Votre contrat de prestation au titre du projet PHASAOC ({$poste}) {$delaiProtege},
               le <strong>{$fin}</strong>.</p>
            <p>Ce message est un rappel automatique. Si un renouvellement est en cours,
               rapprochez-vous de l'unité de gestion du projet, qui seule peut le saisir.</p>
            HTML;

        $sujet = \sprintf('Votre contrat PHASAOC %s', $delai);

        return $this->envoyer($destinataire, $sujet, 'Échéance de votre contrat', $corps);
    }

    /**
     * Exécution budgétaire d'un trimestre, adressée au sectoriel responsable
     * (demande de l'UGP du 31/12/2026). Un courriel par structure, portant ses
     * seules lignes : c'est la contrepartie de la portée par structure, un
     * responsable d'activités n'a pas à lire l'exécution des autres.
     *
     * @param list<AlerteExecution> $alertes
     */
    public function executionTrimestrielleSectoriel(string $destinataire, string $sectoriel, FenetreTrimestre $fenetre, array $alertes): bool
    {
        if ([] === $alertes) {
            return false;
        }

        $periode = $this->proteger($fenetre->libelle());
        $sigle = $this->proteger($sectoriel);
        $jours = $fenetre->joursRestants;
        $echeance = 0 === $jours
            ? \sprintf('Le trimestre <strong>%s</strong> se termine aujourd\'hui', $periode)
            : \sprintf('Il reste <strong>%d jour(s)</strong> avant la fin du trimestre <strong>%s</strong>', $jours, $periode);
        $bouton = $this->bouton($this->urlWeb.'/execution?groupement=structure&trimestre='.$fenetre->numero, "Ouvrir l'exécution");

        $corps = <<<HTML
            <p>Bonjour,</p>
            <p>{$echeance}. Sur les lignes du PTBA dont <strong>{$sigle}</strong> est responsable,
            {$this->compte(\count($alertes), 'ligne appelle', 'lignes appellent')} une attention :</p>
            {$this->tableauAlertes($alertes, false)}
            {$this->noteMethode($fenetre)}
            <p>Le détail ligne par ligne, et l'exécution physique en regard, sont dans SISEP.</p>
            {$bouton}
            HTML;

        $sujet = \sprintf('Exécution %s — %d ligne(s) à rattraper (%s)', $fenetre->libelle(), \count($alertes), $sectoriel);

        return $this->envoyer($destinataire, $sujet, 'Exécution budgétaire du trimestre', $corps);
    }

    /**
     * Le même constat, rassemblé pour ceux qui pilotent le projet :
     * coordonnateur, responsable suivi-évaluation et RAF. Récapitulatif par
     * sectoriel, puis le détail — c'est le seul courriel qui porte les lignes
     * sans structure responsable, personne d'autre ne pouvant y répondre.
     *
     * @param array<string, list<AlerteExecution>> $parSectoriel sigle (ou mention d'absence) => alertes
     */
    public function executionTrimestriellePilotage(string $destinataire, FenetreTrimestre $fenetre, array $parSectoriel): bool
    {
        $toutes = array_merge(...array_values($parSectoriel));
        if ([] === $toutes) {
            return false;
        }

        $periode = $this->proteger($fenetre->libelle());
        $jours = $fenetre->joursRestants;
        $echeance = 0 === $jours
            ? \sprintf('Le trimestre <strong>%s</strong> se termine aujourd\'hui', $periode)
            : \sprintf('Il reste <strong>%d jour(s)</strong> avant la fin du trimestre <strong>%s</strong>', $jours, $periode);

        $recapitulatif = '';
        foreach ($parSectoriel as $sigle => $alertes) {
            $dotation = array_sum(array_map(static fn (AlerteExecution $a) => $a->dotationTrimestre, $alertes));
            $depense = array_sum(array_map(static fn (AlerteExecution $a) => $a->depenseTrimestre, $alertes));
            $reste = array_sum(array_map(static fn (AlerteExecution $a) => $a->engageNonDecaisse, $alertes));
            $recapitulatif .= \sprintf(
                '<tr><td style="padding:6px 16px 6px 0;border-top:1px solid #e3e5e8">%s</td>'
                .'<td style="padding:6px 16px 6px 0;border-top:1px solid #e3e5e8;text-align:right">%d</td>'
                .'<td style="padding:6px 16px 6px 0;border-top:1px solid #e3e5e8;text-align:right;font-family:monospace">%s</td>'
                .'<td style="padding:6px 0;border-top:1px solid #e3e5e8;text-align:right;font-family:monospace">%s</td></tr>',
                $this->proteger((string) $sigle),
                \count($alertes),
                $this->proteger($this->fcfa($dotation > 0 ? $depense : 0).' / '.$this->fcfa($dotation)),
                $this->proteger($this->fcfa($reste)),
            );
        }

        $bouton = $this->bouton($this->urlWeb.'/execution?groupement=structure&trimestre='.$fenetre->numero, "Ouvrir la synthèse d'exécution");

        $corps = <<<HTML
            <p>Bonjour,</p>
            <p>{$echeance}. {$this->compte(\count($toutes), 'ligne du PTBA accuse', 'lignes du PTBA accusent')} un retard
            d'exécution, sur {$this->compte(\count($parSectoriel), 'sectoriel', 'sectoriels')}.
            Chaque responsable a reçu le détail de ses propres lignes.</p>
            <table role="presentation" style="border-collapse:collapse;width:100%;font-size:14px;margin:16px 0">
              <tr style="color:#5b6472;font-size:12px;text-transform:uppercase;letter-spacing:.08em">
                <td style="padding:0 16px 6px 0">Sectoriel</td>
                <td style="padding:0 16px 6px 0;text-align:right">Lignes</td>
                <td style="padding:0 16px 6px 0;text-align:right">Dépensé / dotation du trimestre</td>
                <td style="padding:0 0 6px;text-align:right">Engagé non décaissé</td>
              </tr>
              {$recapitulatif}
            </table>
            <p style="margin-top:24px"><strong>Détail</strong></p>
            {$this->tableauAlertes($toutes, true)}
            {$this->noteMethode($fenetre)}
            {$bouton}
            HTML;

        $sujet = \sprintf(
            'Exécution %s — %d ligne(s) en retard sur %d sectoriel(s)',
            $fenetre->libelle(),
            \count($toutes),
            \count($parSectoriel),
        );

        return $this->envoyer($destinataire, $sujet, 'Exécution budgétaire du trimestre', $corps);
    }

    /**
     * Tableau des lignes en retard. Les chiffres sont en police à chasse fixe
     * et alignés à droite, comme dans l'application : c'est ce qui rend deux
     * montants comparables d'un coup d'œil.
     *
     * @param list<AlerteExecution> $alertes
     */
    private function tableauAlertes(array $alertes, bool $avecSectoriel): string
    {
        $colonneSectoriel = $avecSectoriel ? '<td style="padding:0 16px 6px 0">Sectoriel</td>' : '';
        $lignes = '';
        foreach ($alertes as $alerte) {
            $motifs = implode(', ', array_map(static fn (MotifAlerteTrimestre $m) => $m->libelle(), $alerte->motifs));
            $cellules = $avecSectoriel
                ? \sprintf('<td style="padding:6px 16px 6px 0;border-top:1px solid #e3e5e8">%s</td>', $this->proteger($alerte->sectoriel()))
                : '';
            $lignes .= \sprintf(
                '<tr>%s<td style="padding:6px 16px 6px 0;border-top:1px solid #e3e5e8">'
                .'<span style="color:#5b6472;font-family:monospace">%s</span> %s</td>'
                .'<td style="padding:6px 16px 6px 0;border-top:1px solid #e3e5e8;text-align:right;font-family:monospace">%s</td>'
                .'<td style="padding:6px 16px 6px 0;border-top:1px solid #e3e5e8;text-align:right;font-family:monospace">%s</td>'
                .'<td style="padding:6px 16px 6px 0;border-top:1px solid #e3e5e8;text-align:right;font-family:monospace">%s</td>'
                .'<td style="padding:6px 0;border-top:1px solid #e3e5e8;color:#5b6472">%s</td></tr>',
                $cellules,
                $this->proteger($alerte->activiteCode),
                $this->proteger($alerte->libelle),
                $this->proteger($this->fcfa($alerte->depenseTrimestre).' / '.$this->fcfa($alerte->dotationTrimestre)),
                $this->proteger($this->taux($alerte->consommation)),
                $this->proteger(0 === $alerte->engageNonDecaisse ? '—' : $this->fcfa($alerte->engageNonDecaisse)),
                $this->proteger($motifs),
            );
        }

        return <<<HTML
            <table role="presentation" style="border-collapse:collapse;width:100%;font-size:14px;margin:16px 0">
              <tr style="color:#5b6472;font-size:12px;text-transform:uppercase;letter-spacing:.08em">
                {$colonneSectoriel}<td style="padding:0 16px 6px 0">Ligne du PTBA</td>
                <td style="padding:0 16px 6px 0;text-align:right">Dépensé / dotation</td>
                <td style="padding:0 16px 6px 0;text-align:right">Consommation</td>
                <td style="padding:0 16px 6px 0;text-align:right">Engagé non décaissé</td>
                <td style="padding:0 0 6px">Motif</td>
              </tr>
              {$lignes}
            </table>
            HTML;
    }

    /**
     * Ce qu'il faut savoir pour lire les chiffres sans se tromper : le rythme
     * auquel ils sont comparés, et le fait qu'une dotation trimestrielle non
     * répartie vaut le quart de l'année. Sans cette phrase, un sectoriel qui
     * n'a jamais réparti son budget lirait un retard là où il n'y a qu'une
     * absence de prévision.
     */
    private function noteMethode(FenetreTrimestre $fenetre): string
    {
        $part = $this->proteger($this->taux($fenetre->partEcoulee));

        return <<<HTML
            <p style="color:#5b6472;font-size:13px">La consommation est le dépensé du trimestre rapporté à sa dotation,
            comparée aux <strong>{$part}</strong> du trimestre écoulés à ce jour. Faute de répartition trimestrielle
            saisie, la dotation du trimestre vaut le quart du montant notifié — une convention de calcul, pas une
            prévision. « Engagé non décaissé » est le cumul des engagements validés de l'exercice qui n'ont pas encore
            été payés.</p>
            HTML;
    }

    /** « 1 ligne » / « 4 lignes », avec le verbe accordé passé par l'appelant. */
    private function compte(int $nombre, string $singulier, string $pluriel): string
    {
        return \sprintf('<strong>%d</strong> %s', $nombre, 1 === $nombre ? $singulier : $pluriel);
    }

    private function fcfa(int $montant): string
    {
        return number_format($montant, 0, ',', ' ').' FCFA';
    }

    private function taux(?float $taux): string
    {
        return null === $taux ? '—' : number_format($taux * 100, 1, ',', ' ').' %';
    }

    /**
     * Le jeton voyage dans le fragment de l'adresse (après `#`), que le
     * navigateur n'envoie jamais au serveur : il ne finit ni dans les
     * journaux d'accès de nginx ni dans un en-tête Referer.
     */
    public function lienRecuperation(Utilisateur $utilisateur, string $jeton, int $validiteMinutes): bool
    {
        $nom = $this->proteger($utilisateur->getNomComplet());
        $url = $this->urlWeb.'/reinitialiser-mot-de-passe#'.$jeton;
        $urlProtegee = $this->proteger($url);
        $bouton = $this->bouton($url, 'Choisir un nouveau mot de passe');

        // L'adresse figure aussi en clair : la version texte du courriel perd
        // les liens des boutons, et c'est elle que lisent certains clients.
        $corps = <<<HTML
            <p>Bonjour {$nom},</p>
            <p>Une demande de nouveau mot de passe a été faite pour votre compte SISEP. Le lien ci-dessous vous permet d'en choisir un. Il est valable {$validiteMinutes} minutes et ne sert qu'une fois.</p>
            {$bouton}
            <p style="color:#5b6472;font-size:13px">Si le bouton ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>
            <span style="font-family:monospace;word-break:break-all">{$urlProtegee}</span></p>
            <p style="color:#5b6472;font-size:13px">Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : votre mot de passe actuel reste valable.</p>
            HTML;

        return $this->envoyer($utilisateur->getEmail(), 'Choisir un nouveau mot de passe SISEP', 'Mot de passe oublié', $corps);
    }

    public function motDePasseChange(Utilisateur $utilisateur, \DateTimeImmutable $maintenant): bool
    {
        $nom = $this->proteger($utilisateur->getNomComplet());
        $horodatage = $this->proteger($maintenant->format('d/m/Y à H:i').' (UTC)');

        $corps = <<<HTML
            <p>Bonjour {$nom},</p>
            <p>Le mot de passe de votre compte SISEP a été modifié le <strong>{$horodatage}</strong>.</p>
            <p style="color:#5b6472;font-size:13px">Si vous n'êtes pas à l'origine de ce changement, prévenez immédiatement
            la coordination du projet : votre compte est peut-être compromis.</p>
            HTML;

        return $this->envoyer($utilisateur->getEmail(), 'Votre mot de passe SISEP a été modifié', 'Mot de passe modifié', $corps);
    }

    private function envoyer(string $destinataire, string $sujet, string $titre, string $corpsHtml): bool
    {
        $html = $this->gabarit($titre, $corpsHtml);

        $courriel = (new Email())
            ->to($destinataire)
            ->subject($sujet)
            ->text($this->versTexte($html))
            ->html($html);

        try {
            $this->mailer->send($courriel);

            return true;
        } catch (TransportExceptionInterface $e) {
            // Volontairement avalé : l'écriture métier appelante est déjà
            // validée en base, la perdre pour une panne SMTP serait pire que
            // l'absence de notification.
            $this->logger->error("Échec d'envoi de courriel SISEP", [
                'destinataire' => $destinataire,
                'sujet' => $sujet,
                'erreur' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /** Habillage commun : en-tête SISEP, corps, pied. Styles en ligne uniquement — les feuilles de style externes ne sont pas appliquées par les clients de messagerie. */
    private function gabarit(string $titre, string $corpsHtml): string
    {
        $titreProtege = $this->proteger($titre);

        return <<<HTML
            <!doctype html>
            <html lang="fr">
            <head><meta charset="utf-8"></head>
            <body style="margin:0;background:#f4f4f1;font-family:Arial,Helvetica,sans-serif;color:#14181f">
              <table role="presentation" width="100%" style="border-collapse:collapse;padding:24px 0">
                <tr><td align="center">
                  <table role="presentation" width="560" style="border-collapse:collapse;max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden">
                    <tr><td style="background:#1b4f8a;padding:16px 24px;color:#ffffff">
                      <strong style="font-size:18px">SISEP</strong>
                      <span style="opacity:.75;font-size:12px;letter-spacing:.12em;text-transform:uppercase"> · PHASAOC · ANSD</span>
                    </td></tr>
                    <tr><td style="padding:24px">
                      <h1 style="margin:0 0 12px;font-size:19px">{$titreProtege}</h1>
                      {$corpsHtml}
                    </td></tr>
                    <tr><td style="padding:16px 24px;border-top:1px solid #e3e5e8;color:#5b6472;font-size:12px">
                      Message automatique de la plateforme de suivi-évaluation du PHASAOC — merci de ne pas y répondre.
                    </td></tr>
                  </table>
                </td></tr>
              </table>
            </body>
            </html>
            HTML;
    }

    private function bouton(string $url, string $libelle): string
    {
        $urlProtegee = $this->proteger($url);
        $libelleProtege = $this->proteger($libelle);

        return <<<HTML
            <p style="margin:20px 0"><a href="{$urlProtegee}" style="display:inline-block;background:#1b4f8a;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:700">{$libelleProtege}</a></p>
            HTML;
    }

    /** Variante texte pour les clients qui refusent le HTML — dérivée du même contenu, jamais rédigée séparément (sinon les deux versions divergent). */
    private function versTexte(string $html): string
    {
        $texte = preg_replace('#</(p|h1|tr|table)>#', "\n", $html) ?? $html;
        $texte = str_replace(['<br>', '<br/>', '<br />'], "\n", $texte);
        $texte = html_entity_decode(strip_tags($texte), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $texte = preg_replace('/[ \t]+/', ' ', $texte) ?? $texte;
        $texte = preg_replace("/\n\s*\n\s*\n+/", "\n\n", $texte) ?? $texte;

        return trim($texte);
    }

    private function proteger(string $valeur): string
    {
        return htmlspecialchars($valeur, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
