# Guide d'utilisation du SISEP

**Système de suivi-évaluation du projet PHASAOC — ANSD**

Version d'octobre 2026, à jour au 28 octobre 2026.

Ce guide s'adresse à toutes les personnes qui utilisent le SISEP : l'équipe de coordination de l'UGP, les responsables du suivi-évaluation, les gestionnaires budgétaires, les points focaux des structures bénéficiaires et les administrateurs de la plateforme. Il est organisé par écran, dans l'ordre du menu. Chacun n'y trouve que les boutons que son profil autorise : si une action décrite ici n'apparaît pas à l'écran, c'est que votre profil ne la permet pas (voir la partie 1.4).

## Nouveautés d'octobre 2026

- Les **gabarits d'étapes** s'appellent désormais **modèles d'étapes** (menu Administration).
- L'**arbre du PTBA se gère depuis l'écran Composantes** : créer, modifier et archiver une composante, une sous-composante ou une activité, sans passer par l'équipe technique.
- **Natures d'engagement** : « Fournitures de biens » devient « Fournitures », et « Travaux » devient « Travaux (construction, réaménagement…) ».
- **Documents et justificatifs** : leur intitulé et leur type se corrigent après le dépôt, sans retirer le fichier.
- **Indicateurs de performance** : l'évolution s'affiche en **diagramme en barres**, avec la cible en ligne de repère.
- **Budget** : les engagements et les dépenses s'importent depuis Excel, et les écritures en attente se valident en lot.
- **Revue à mi-parcours** : un classeur Excel réunit, depuis le tableau de bord, tout ce que SISEP sait du projet pour préparer le rapport.
- **Tableau de bord** enrichi pour le reporting : indicateurs de pilotage, exécution physique et financière par composante, engagements par nature, activités par statut, exécution par structure ; le décaissement cumulé s'affiche en barres (aussi sur la page Budget).
- **Projets** : le module est réservé à l'UGP.
- **Points focaux** : ils n'ont plus accès au module Parties prenantes ; ils transmettent les rapports de leur structure depuis le nouvel écran **Mes rapports**.
- **Indicateurs** : le Responsable suivi-évaluation valide les valeurs saisies par les sectoriels (jamais sa propre saisie).
- **Budget** : les engagements et les dépenses saisis par le Responsable suivi-évaluation sont **validés dès l'enregistrement**, sans passer par le Coordonnateur ; le plafond reste contrôlé.
- **Graphiques** : chaque graphique s'exporte en image (bouton **Image**) pour les rapports — profils Administrateur, Coordonnateur et Responsable suivi-évaluation.
- **Mes rapports** : le rapport choisi s'affiche en **aperçu** avant d'être transmis, et un rapport transmis se rouvre par **Voir**.
- **Comptes** : les rôles d'un compte se modifient directement dans « Modifier un compte », et l'administrateur y attribue un nouveau mot de passe temporaire en cas d'oubli.
- **Mot de passe oublié** : le lien de l'écran de connexion envoie par courriel un lien pour en choisir un nouveau, sans passer par l'administrateur.
- **Administration** : seuls les onglets réellement accessibles s'affichent. Les rôles Administrateur, Coordonnateur et Responsable suivi-évaluation s'attribuent toujours sur toutes les structures.
- **Parties prenantes** : une structure se modifie depuis sa fiche, et ses points focaux s'y ajoutent, s'y modifient et s'y désactivent.

## 1. Premiers pas

### 1.1 Se connecter

1. Ouvrez l'adresse du SISEP communiquée par l'UGP dans votre navigateur (Chrome, Edge ou Firefox récents).
2. Saisissez votre adresse e-mail et votre mot de passe, puis cliquez sur **Se connecter**.
3. **Première connexion** : votre compte a été créé avec un mot de passe temporaire. L'application vous demande aussitôt d'en choisir un nouveau : saisissez le mot de passe temporaire, puis deux fois le nouveau.

**Mot de passe oublié** : sur l'écran de connexion, cliquez sur **Mot de passe oublié ?** et saisissez l'adresse e-mail de votre compte. Vous recevez un courriel avec un lien pour choisir un nouveau mot de passe ; ce lien est valable une heure et ne sert qu'une fois. Une nouvelle demande annule le lien précédent. Rien reçu ? Vérifiez vos courriers indésirables, puis contactez l'administrateur SISEP de l'UGP, qui peut aussi vous attribuer un mot de passe temporaire (voir la partie 14.1).

> Ne communiquez jamais votre mot de passe, y compris à l'équipe technique. Personne n'en a besoin pour vous aider.

### 1.2 L'écran

- Le **menu**, à gauche, regroupe les écrans en deux blocs : **Pilotage** (tableau de bord, composantes, budget, exécution, indicateurs, projets, documents) et **Acteurs et paramètres** (parties prenantes, ressources humaines, administration ; pour un point focal, **Mes rapports**). Le bouton **Replier** le réduit aux seules icônes.
- Votre **nom et votre profil** figurent en bas du menu : un clic ouvre **Mon profil**.
- La plupart des écrans ont des **filtres** en haut (composante, structure, statut, exercice, recherche) et un bouton **Exporter** pour récupérer la liste affichée dans un fichier Excel.

### 1.3 Mon profil

L'écran **Mon profil** affiche vos informations, vos rôles (avec la structure concernée le cas échéant) et permet de **changer votre mot de passe** (rubrique Sécurité).

### 1.4 Les profils et ce qu'ils permettent

Chaque compte reçoit un ou plusieurs rôles. Un rôle peut valoir pour tout le projet ou pour une seule structure : un point focal de la DSID, par exemple, ne voit et ne renseigne que les activités dont la DSID est responsable.

| Profil | Ce qu'il permet |
|---|---|
| Administrateur | Tout, sauf la validation de ses propres écritures. Rôle d'administration de la plateforme, à ne pas confier à une personne qui traite elle-même les écritures budgétaires. |
| Coordonnateur | Consulter et gérer l'arbre du PTBA (y compris archiver), valider la clôture des activités, **valider** les engagements, les dépenses et les valeurs d'indicateurs (sans les saisir), gérer les structures, les points focaux, les comptes, les rôles et les paramètres, consulter le journal, exporter (y compris les graphiques en image), suivre les projets, les ressources humaines et les documents. |
| Responsable suivi-évaluation | Créer et modifier les activités, valider leur clôture, notifier les dotations, saisir les engagements et les dépenses — **validés dès l'enregistrement** — et valider ceux des autres, définir les indicateurs, **saisir et valider** leurs valeurs, inviter un sectoriel, consulter le journal, exporter (y compris les graphiques en image), suivre les projets, les ressources humaines et les documents. |
| Gestionnaire budgétaire | Consulter les activités, les indicateurs et les projets, **saisir** les dotations, engagements et dépenses (sans les valider), exporter. |
| Point focal de structure | Consulter les activités de sa structure, ainsi que celles dont une ligne est confiée à sa structure, et renseigner l'avancement de ce qui relève de sa structure (étapes, justificatifs) ; transmettre les rapports périodiques de sa structure (**Mes rapports**). Il n'a pas accès au module Parties prenantes. Il saisit aussi les valeurs des indicateurs auxquels il a été invité. Ce rôle s'attribue toujours pour une structure précise. |
| Lecteur | Consulter les activités et les indicateurs. |

**Séparation de la saisie et de la validation.** Une écriture budgétaire (engagement, dépense) ou une valeur d'indicateur est saisie par une personne et validée par une autre : le Gestionnaire budgétaire saisit sans valider, le Coordonnateur valide sans saisir. Les profils Administrateur et Responsable suivi-évaluation peuvent faire les deux, mais **jamais sur la même écriture** : l'application refuse que la personne qui a saisi un engagement, une dépense ou une valeur la valide elle-même.

**Exception, décidée le 28 octobre 2026** : les engagements et les dépenses saisis par le Responsable suivi-évaluation n'attendent aucune validation. Ils sont validés dès l'enregistrement, après les mêmes contrôles (plafond de la dotation ou de l'engagement, exercice ouvert). Relisez le montant avant d'enregistrer : une erreur se corrige ensuite par une annulation motivée suivie d'une nouvelle saisie (partie 4.3). Ses valeurs d'indicateurs, elles, restent validées par une autre personne, et l'Administrateur ne bénéficie pas de l'exception.

Toute écriture est enregistrée dans le journal, avec son état avant et après ; le fil des écritures budgétaires se consulte depuis la page Budget.

### 1.5 Conventions d'affichage

- Les **montants** sont en francs CFA entiers, sans décimales.
- Les **taux** (exécution, engagement, atteinte, progression) sont toujours calculés à partir des données du moment, jamais saisis. Quand un taux ne peut pas être calculé (par exemple sans budget notifié), l'écran affiche « — » plutôt que 0 %.
- Les **chiffres** sont alignés à droite dans les tableaux, pour se comparer d'un coup d'œil.

## 2. Tableau de bord

C'est l'écran d'accueil et la base du reporting. Il donne la situation du projet pour l'exercice choisi :

- **Synthèse du projet** : budget notifié, engagements, dépenses exécutées et solde disponible.
- **Indicateurs de pilotage** :
  - **Progression des étapes** : moyenne des activités suivies en étapes ;
  - **Décaissé / engagé** : part des engagements déjà payée ;
  - **Activités terminées** sur le total du PTBA ;
  - **Activités en alerte** : en retard ou à risque élevé ;
  - **Atteinte des indicateurs** : moyenne des taux d'atteinte, avec le nombre de valeurs à valider ;
  - **Rapports reçus** : rapports trimestriels des structures reçus sur ceux attendus, et ceux en retard.
- **Arbre d'exécution** : l'exécution budgétaire de chaque composante.
- **Décaissement cumulé**, en barres : pour chaque mois, le réalisé cumulé (bleu foncé) à côté de la trajectoire prévue (bleu clair), et l'écart à la fin du dernier mois.
- **Exécution physique et financière par composante** : la progression des étapes (vert) à côté du taux d'exécution financière (bleu). Un écart important entre les deux signale une dépense en avance ou en retard sur le travail fait.
- **Engagements par nature** : montant et part des engagements validés de l'exercice, par nature (travaux, fournitures, consultations…).
- **Points d'attention** : les activités en retard ou à risque, au regard du rythme attendu à la date du jour.
- **Cadre de résultats** : le taux d'atteinte de chaque indicateur de performance.
- **Activités par statut** : planifiées, en cours, terminées, suspendues, annulées.
- **Exécution par structure** : l'exécution budgétaire des structures responsables d'activités, les plus dotées d'abord.
- **Activité récente** : les dernières opérations enregistrées.

Chacun ne voit que ce que son profil permet : le cadre de résultats et l'atteinte des indicateurs pour l'équipe du projet, le reporting des structures pour ceux qui consultent les parties prenantes. Le bouton **Exporter** produit la synthèse au format Excel, et le bouton **Image** de chaque graphique le télécharge en image (partie 12.1).

### 2.1 Le classeur « Revue à mi-parcours »

Le bouton **Revue à mi-parcours** du tableau de bord (équipe du projet) produit un classeur Excel qui réunit tout ce que SISEP sait du projet, pour préparer le rapport à mi-parcours et la mission du bailleur :

| Feuille | Contenu |
|---|---|
| Synthèse | Période du projet et durée écoulée, exécution financière de l'exercice et cumulée, avancement physique, cadre de résultats, reporting des structures. |
| Cadre de résultats | Pour chaque indicateur : référence, **objectif intermédiaire**, cible, valeur validée, progression vers l'objectif intermédiaire (« Atteint », « Non atteint », « Non renseigné ») et vers la cible, valeur en attente de validation. |
| Exécution composantes | Notifié, engagé, dépensé, disponible, taux, progression des étapes, par composante et sous-composante. |
| Activités | Statut, progression, budget, taux d'exécution et vigilance de chaque activité. |
| Exécution pluriannuelle | Notifié et dépensé par exercice enregistré dans SISEP, et le total. |
| Engagements par nature | Montant et part de chaque nature. |
| Reporting structures | Rapports trimestriels attendus, reçus et en retard, par structure. |
| Points d'attention | Activités en retard ou à risque élevé. |

Pour que la feuille « Cadre de résultats » serve la revue, renseignez l'**objectif intermédiaire** (valeur et échéance) de chaque indicateur, dans Administration > Indicateurs. Le classeur ne couvre que ce que SISEP suit : la passation de marchés, les sauvegardes environnementales et sociales, les décaissements et les catégories de dépenses du bailleur restent à compléter depuis les outils de l'UGP.

## 3. Composantes : l'arbre du PTBA

L'écran **Composantes** présente le PTBA sous forme d'arbre : composante → sous-composante → activité → ligne d'activité. Deux graphiques résument l'exécution budgétaire et la progression des étapes par composante.

### 3.1 Lire l'arbre

Sur chaque ligne, une barre montre :

- le **dépensé** (bleu foncé), l'**engagé non décaissé** (bleu clair) et le **disponible** (beige), sur le budget notifié ;
- le **taux d'exécution**, à droite ;
- un trait vertical rouge pour le **rythme attendu** à la date du jour : une barre qui reste en deçà signale un retard.

Cliquez sur le triangle d'une ligne pour la déplier, ou utilisez les boutons en haut à droite de l'arbre pour tout déplier ou tout replier. L'icône en forme d'œil ouvre la fiche d'une activité.

### 3.2 Filtrer et rechercher

Les filtres restreignent l'arbre à une composante, un statut, une structure responsable ou un exercice. La zone **Rechercher** trouve une activité ou une ligne d'activité par son code ou son nom (par exemple « RNOCB ») : l'arbre se déplie seul pour montrer les résultats.

### 3.3 Gérer l'arbre

Selon votre profil, des boutons apparaissent en bout de ligne :

| Bouton | Effet |
|---|---|
| **Nouvelle composante** (en haut de l'écran) | Crée une composante : code, libellé, description. |
| **+** sur une composante | Ajoute une sous-composante. Le code est prérempli (par exemple « 2. »). |
| **+** sur une sous-composante | Ouvre **Créer une activité**. |
| **Crayon** | Modifie le code, le libellé, la description ; pour une activité, aussi la structure responsable. |
| **Corbeille** | Archive l'élément après confirmation. |

Règles à connaître :

- **Changer la structure responsable** d'une activité change qui la voit et qui la renseigne : réservé à l'UGP.
- **L'archivage ne détruit rien** : l'élément quitte l'arbre mais reste en base et dans le journal. Il est refusé tant qu'une composante contient des sous-composantes, qu'une sous-composante contient des activités, ou qu'une activité porte une dotation ou un engagement. Archivez d'abord les éléments qu'elle contient.
- Seuls le Coordonnateur et l'Administrateur peuvent archiver.

### 3.4 Créer une activité

Le bouton **Créer une activité** demande la sous-composante de rattachement, le code, le libellé et la structure responsable. Les lignes d'activité, qui portent le budget, s'ajoutent ensuite depuis la fiche de l'activité.

## 4. La fiche d'une activité

La fiche réunit tout ce qui concerne une activité : ses lignes, leur avancement et leur budget. On y accède depuis l'arbre des composantes, l'écran Exécution ou une recherche.

### 4.1 Les lignes d'activité

Une **ligne d'activité** est la maille budgétaire du PTBA : c'est elle qui reçoit les dotations et les engagements. L'UGP en ajoute avec **Ajouter une ligne d'activité**.

### 4.2 Renseigner l'avancement par étapes

L'avancement ne se saisit pas en pourcentage global : il se renseigne **étape par étape**. Chaque ligne d'activité porte ses propres étapes ; l'activité peut aussi avoir des étapes qui lui sont propres.

**Structurer les étapes** (UGP) :

1. Dans la rubrique des étapes, choisissez un **modèle d'étapes** (« Cycle standard d'une activité », « Enquête ou recensement », « Acquisition (passation de marché) », « Atelier ou formation »…) puis cliquez sur **Appliquer le modèle**. Les étapes du modèle sont créées d'un coup.
2. Ou ajoutez une étape à la main, avec son libellé.
3. Une étape peut porter des **livrables** (par exemple « Questionnaires imprimés », avec une quantité attendue).

**Lignes confiées à une autre direction.** Une ligne peut relever d'une autre structure que l'activité (la fiche l'indique : « Ligne confiée à CSI »). Le point focal de cette structure trouve alors l'activité dans son arbre et renseigne les étapes de sa ligne, et d'elle seule ; le reste de l'activité lui est visible en lecture.

**Renseigner une étape** (point focal ou UGP) : dépliez **Étapes** sur la ligne, cliquez sur **Renseigner l'étape** et indiquez :

- le **niveau atteint** en pourcentage ;
- la **date de mise à jour** ;
- la **valeur actuelle** si l'étape a un livrable chiffré (optionnel) ;
- une **observation** : difficultés rencontrées, précisions (optionnel).

**Joindre un justificatif** : le bouton **Joindre un justificatif** demande le type de document (rapport, procès-verbal, liste de présence, photo…, ou « Autre » avec une précision) et le fichier, 10 Mo au plus.

**Comment se calcule la progression** :

- la progression d'une ligne est la moyenne de ses étapes ;
- la progression d'une activité est la moyenne de ses lignes, les étapes propres de l'activité comptant comme une ligne de plus.

### 4.3 Le budget de l'activité

La rubrique **Exécution budgétaire** suit, pour chaque ligne, la chaîne dotation → engagement → dépense.

1. **Notifier une dotation** : le montant notifié pour l'exercice, sur la ligne d'activité (ou sur l'activité si elle n'a pas de lignes). Une activité dotée par ses lignes ne reçoit pas de dotation propre : le même budget compterait deux fois. Le montant du COPIL s'affiche à côté (« Référence COPIL ») à titre d'information : le plafond reste le montant notifié.
   Pour corriger ou réviser un montant, le Responsable suivi-évaluation ou le Coordonnateur clique sur **Réviser**, avec un motif obligatoire. Le montant ne peut pas descendre sous le total déjà engagé et validé, et le journal garde l'ancien et le nouveau montant.
2. **Saisir un engagement** : exercice, nature, montant en FCFA, date d'engagement et, le cas échéant, référence du marché. Les natures proposées :
   - **Travaux (construction, réaménagement…)**, fournitures, acquisition de biens, service de consultation, service courant ;
   - regroupées sous **Fonctionnement** : salaire, frais de mission, atelier, remboursement de transport, autres natures de fonctionnement.
3. **Valider** ou **Annuler** l'engagement, tant qu'il est en brouillon. Un engagement saisi par le Responsable suivi-évaluation est validé dès l'enregistrement : la fenêtre de saisie le signale.
4. Sur un engagement validé, **Saisir une dépense**, puis la faire valider de la même façon.

**Corriger une écriture validée.** Un montant validé ne se modifie pas et une écriture ne se supprime jamais. Le Responsable suivi-évaluation ou le Coordonnateur clique sur **Annuler pour corriger**, indique un motif obligatoire, puis saisit la bonne écriture. L'annulation est définitive : le montant sort des totaux, l'écriture reste visible avec son motif, et le journal garde l'état avant et après. Les dépenses d'un engagement s'annulent avant lui.

Le serveur vérifie chaque écriture, au moment de l'enregistrer :

- le total engagé ne peut pas dépasser la dotation notifiée (« Le montant engagé atteindrait …, au-delà de la dotation notifiée ») ;
- le total décaissé ne peut pas dépasser le montant engagé ;
- la date d'un engagement ou d'une dépense doit tomber dans son exercice ;
- une ligne qui porte une dotation ou un engagement non annulé ne s'archive pas ;
- la personne qui a saisi une écriture ne peut pas la valider (sauf le Responsable suivi-évaluation, dont les écritures sont validées dès la saisie, après ces mêmes contrôles) ;
- un exercice clôturé n'accepte plus aucune écriture.

### 4.4 Clôturer une activité

Quand une activité est achevée, le Coordonnateur ou le Responsable suivi-évaluation clique sur **Marquer terminée**, en haut de la fiche.

## 5. Budget

L'écran **Budget** consolide l'exécution financière du projet :

- l'**exécution financière pluriannuelle** et le **décaissement cumulé**, en barres mois par mois : le réalisé à côté de la trajectoire prévue, qui suit la répartition trimestrielle du PTBA (TRIM 1 à 4, partagée à parts égales entre les trois mois de chaque trimestre) ;
- la **synthèse par composante** ;
- les **activités les moins exécutées**, pour cibler les relances ;
- **toutes les activités**, avec leurs montants notifiés, engagés et dépensés.

Un utilisateur limité à une structure, comme un point focal, voit toutes les composantes pour situer ses activités, mais les montants ne portent que sur les activités de son périmètre, ici comme sur le tableau de bord. Une mention le rappelle en haut de ces écrans.

### 5.1 Importer des engagements et des dépenses

Les boutons **Importer des engagements** et **Importer des dépenses** (gestionnaire budgétaire, responsable suivi-évaluation) chargent des écritures depuis Excel — un extrait de la comptabilité, par exemple. La démarche est celle de la partie 12.2 ; ce qui est propre au budget :

- **Engagements** : pour chacun, la **ligne budgétaire** (choisie dans la liste du modèle : code de l'activité, puis libellé de la ligne), une **référence** unique dans l'exercice (n° d'engagement, de bon de commande ou de marché), la nature, le montant en FCFA, la date d'engagement et, si besoin, l'exercice et des observations.
- **Dépenses** : pour chacune, la **référence de l'engagement** payé, le montant, la date de paiement et, de préférence, la référence du paiement (n° d'ordre de paiement ou de virement), qui évite les doublons. Importez donc les engagements **avant** les dépenses.
- Les écritures arrivent **en brouillon**, au nom de la personne qui importe — y compris pour le Responsable suivi-évaluation : un import se relit avant d'être validé. Elles se valident ensuite dans **Écritures à valider** (partie 5.2), **par une autre personne**, sauf pour le Responsable suivi-évaluation, qui valide lui-même ce qu'il a importé.
- L'aperçu signale déjà ce que la validation refusera : une ligne sans dotation sur l'exercice (ligne refusée), un total engagé au-delà de la dotation ou un total payé au-delà de l'engagé (ligne acceptée, avec un avertissement).
- Une écriture déjà présente (même référence) n'est pas réimportée : elle se corrige ou s'annule dans SISEP. Un engagement annulé libère sa référence, qui peut alors être réimportée.
- **Lire l'aperçu.** Les compteurs (à créer, à mettre à jour, neutralisées, erreurs…) sont des filtres : cliquez sur l'un d'eux pour ne voir que ses lignes. S'y ajoutent la cause de l'erreur, l'exercice, « Avec avertissement » et une recherche. Les filtres ne changent pas ce qui sera importé.
- **Associer un code comptable inconnu** (Responsable suivi-évaluation). La fenêtre liste chaque code que SISEP ne connaît pas, avec son nombre de lignes et son montant. Choisissez la ligne du PTBA, puis **Associer et réanalyser** : le choix vaut pour toutes les lignes du code et pour les imports suivants. **Changer** corrige une association ; les écritures déjà importées restent sur l'ancienne ligne, annulez-les avant de réimporter le même fichier.
- **Ajuster une ligne** (Responsable suivi-évaluation). Des boutons apparaissent dans le détail des lignes à régler :
  - **Déduire d'un engagement**, pour un montant négatif (pénalité, désistement) : choisissez l'engagement et indiquez le motif. Si le paiement enregistré dépasse le nouveau montant, SISEP demande ce qui a réellement été payé. L'ancien engagement est annulé et ressaisi au montant réduit **tout de suite**, sans attendre l'import.
  - **Séparer la paire** ou **Choisir une autre ligne**, quand une annulation a été rapprochée de la mauvaise ligne.
  - **Écarter la ligne**, pour une ligne à 0 FCFA sans dépense : elle ne reviendra plus dans les erreurs.
  - **Corriger la ligne**, pour une ligne du PTBA, une nature, une date ou un objet refusés. Le montant ne se corrige pas ici.
  - **Revenir au fichier** annule l'ajustement, sauf une déduction : celle-ci se défait en annulant l'engagement dans SISEP.

  Après vos ajustements, cliquez sur **Réanalyser**, puis importez. SISEP les retient : le même fichier, ou le suivant, les retrouvera.
- Si l'aperçu signale qu'une ligne neutralisée est **déjà enregistrée**, annulez son engagement depuis sa ligne budgétaire : SISEP ne le fait pas de lui-même.
- **Exporter les erreurs** produit un fichier Excel des seules lignes refusées, avec leur motif, à renvoyer à la comptabilité.

### 5.2 Écritures à valider

La rubrique **Écritures à valider**, en haut de la page Budget, liste les engagements et les dépenses en brouillon, saisis ou importés. Cochez celles à valider (ou **Tout sélectionner**), puis **Valider la sélection**. Chacune passe les contrôles habituels : plafond de la dotation ou de l'engagement, exercice ouvert, engagement validé avant ses dépenses. Celles qui sont refusées le sont avec leur motif, les autres sont validées. Vos propres saisies apparaissent grisées : une autre personne les valide. Le Responsable suivi-évaluation, lui, peut cocher les siennes (ses imports, en pratique : ses saisies sont déjà validées).

Pour les profils qui consultent le journal, le **fil des écritures budgétaires** indique qui a saisi, modifié ou validé chaque dotation, engagement et dépense, avec les montants avant et après.

## 6. Exécution

L'écran **Exécution** rapproche, ligne par ligne, l'**exécution physique** (l'avancement des étapes) et l'**exécution financière** (le dépensé sur le notifié). Il répond à la question : « l'argent dépensé correspond-il au travail fait ? ».

- Les indicateurs en tête donnent l'exécution physique, l'exécution financière, le taux d'engagement et l'avancement moyen des étapes.
- Les filtres restreignent à une composante, une activité ou une période (mois ou trimestre) ; la recherche trouve une ligne par son code ou son nom.
- Le bouton **Exporter** produit le tableau au format Excel.

## 7. Indicateurs de performance

### 7.1 La liste et la fiche

L'écran **Indicateurs de performance** présente le cadre de résultats : chaque indicateur avec sa valeur de référence, sa valeur actuelle, sa cible et son taux d'atteinte. Un clic ouvre sa fiche :

- **Progression** : valeur de référence, valeur actuelle, cible et taux d'atteinte. Une valeur encore en attente de validation est signalée comme telle, et le taux est alors « provisoire ».
- **Évolution** : un diagramme en barres, une barre par valeur. Les boutons **Par saisie**, **Par trimestre** et **Par année** regroupent les valeurs (pour un trimestre ou une année, c'est la dernière valeur de la période qui compte : un indicateur est un niveau, pas un cumul). Une **barre hachurée** est en attente de validation ; la **ligne pointillée** marque la cible. Le survol d'une barre affiche sa valeur exacte.
- **Série historique** : toutes les valeurs saisies, filtrables par période, avec leur statut.

### 7.2 Saisir une valeur

1. Sur la fiche, cliquez sur **Saisir une valeur**.
2. Indiquez la période, puis la valeur : soit la **valeur absolue** atteinte, soit un **ajustement** (+ ou −) par rapport à la dernière valeur.
3. Ajoutez si besoin les **désagrégations** (par sexe, par région…) et un commentaire.
4. Joignez si besoin un justificatif, avec son type (10 Mo au plus).

La valeur est enregistrée en brouillon : elle compte aussitôt dans l'affichage, marquée « en attente de validation ».

### 7.3 Valider une valeur

Le Responsable suivi-évaluation — ou le Coordonnateur — valide les valeurs en attente depuis la série historique de l'indicateur (bouton **Valider**). Chaque valeur en attente indique qui l'a saisie. La valeur validée devient la valeur officielle de l'indicateur : valeur actuelle, taux d'atteinte, évolution, tableau de bord.

Personne ne valide sa propre saisie : une valeur saisie (ou corrigée) par un Responsable suivi-évaluation est validée par un autre Responsable suivi-évaluation ou par le Coordonnateur ; le bouton **Valider** ne lui est pas proposé. Une valeur corrigée après validation repasse en attente.

### 7.4 Inviter un sectoriel

Pour qu'un point focal renseigne un indicateur, cliquez sur **Inviter un sectoriel** dans la rubrique **Accès** de la fiche. La liste propose :

- les comptes qui ont le rôle Point focal de structure ;
- les comptes rattachés à la fiche d'un point focal actif (voir la partie 10).

La personne invitée voit et renseigne cet indicateur seulement. L'invitation se révoque depuis la même rubrique.

### 7.5 Définir un indicateur

Le catalogue se gère dans **Administration > Indicateurs** : code, libellé, définition, unité, source, fréquence, composante, valeurs de référence, intermédiaire et cible.

## 8. Projets

L'écran **Projets** suit les projets transverses de l'ANSD, liés ou non au PTBA : leurs activités, leurs tâches, leurs échéances et leur avancement.

Il est réservé à l'UGP : Coordonnateur, Responsable suivi-évaluation, Gestionnaire budgétaire et Administrateur. Les points focaux et le profil Lecteur ne le voient pas ; seuls des membres de l'UGP peuvent être désignés responsables d'une activité ou d'une tâche.

- **Nouveau projet** crée un projet ; on y ajoute ensuite des activités, puis des tâches.
- Chaque activité affiche sa progression et un statut : à jour, **en retard** ou **à risque** lorsque la progression reste faible alors qu'une bonne part de la durée est écoulée.
- Les documents d'une activité ou d'une tâche se joignent avec une **visibilité** : tout le monde, l'équipe PHASAOC, les sectoriels ou des agents nommés.
- Les boutons **Excel** et **PDF** exportent la vue.

## 9. Documents

L'écran **Documents** est la bibliothèque de l'UGP : documents de cadrage du projet et pièces rattachées à une composante ou une sous-composante.

**Déposer un document** (UGP) :

1. Cliquez sur **Déposer un document**.
2. Donnez un **intitulé** (« Rapport d'avancement T2 » se retrouve plus facilement que « doc_v3_final.pdf »).
3. Choisissez le **type** : rapport, compte-rendu, manuel / guide, procès-verbal, termes de référence, note technique, présentation, contrat, facture, liste de présence, photo, correspondance, ou **Autre** avec une précision.
4. Choisissez la **visibilité** : tous les comptes, l'équipe PHASAOC ou les points focaux sectoriels.
5. Ajoutez le fichier : **50 Mo au plus**.

**Retrouver un document** : filtrez par rattachement, type, format ou date de dépôt, ou cherchez dans l'intitulé et le nom de fichier.

**Modifier l'intitulé ou le type** : le bouton en forme de **crayon** corrige l'intitulé et le type d'un document déjà déposé, sans le retirer ni perdre sa date de dépôt. Laissé vide, l'intitulé est remplacé par le nom du fichier. Le même bouton existe sur les justificatifs des étapes, des valeurs d'indicateurs et des projets. Il est proposé à la personne qui a déposé le fichier et à l'UGP.

**Retirer un document** : la corbeille le supprime de la bibliothèque, fichier compris, après confirmation. Les justificatifs d'étapes et de valeurs d'indicateurs ne se retirent pas ici : ils attestent d'une saisie.

## 10. Parties prenantes

L'écran **Parties prenantes** présente les structures bénéficiaires, leurs points focaux et les rapports périodiques qu'elles transmettent : structures, points focaux désignés, rapports reçus, rapports en retard.

Il est réservé à l'équipe du projet (Coordonnateur, Responsable suivi-évaluation, Gestionnaire budgétaire, Lecteur, Administrateur). Les points focaux n'y ont pas accès : ni aux fiches des structures, ni aux points focaux, ni à la liaison des comptes. Seuls le Coordonnateur et l'Administrateur ajoutent, modifient ou désactivent un point focal et lui lient un compte.

### 10.1 La fiche d'une structure

Un clic sur une structure ouvre sa fiche, avec ses activités, ses points focaux et ses rapports.

- **Modifier la structure** : sigle, dénomination, type, e-mail, téléphone, adresse.
- **Ajouter un point focal** : nom complet, fonction, téléphone, e-mail, date de désignation, et s'il est le point focal principal.
- Sur chaque point focal : **Modifier**, ou **Désactiver** quand la personne n'occupe plus la fonction. Un point focal désactivé reste visible, grisé avec la mention « Inactif », et peut être **réactivé**.

Un point focal qui doit se connecter au SISEP a besoin d'un **compte**, créé par l'administrateur et relié à sa fiche. Ce compte peut alors être invité à renseigner un indicateur.

### 10.2 Rapports périodiques

Chaque structure transmet un rapport après la fin de chaque trimestre, dans le délai fixé dans les paramètres (15 jours par défaut).

- **Le point focal** transmet le rapport de sa structure depuis l'écran **Mes rapports** : il y voit les rapports attendus de sa structure, et eux seuls, clique sur **Transmettre** et choisit le fichier (10 Mo au plus). Le fichier s'affiche alors en **aperçu** (un PDF ou une image ; pour un autre format, un lien l'ouvre dans son logiciel) : rien n'est envoyé tant qu'il n'a pas cliqué sur **Transmettre ce rapport**, et **Changer de fichier** permet d'en choisir un autre. Un rapport transmis se rouvre par le lien **Voir**.
- **L'équipe du projet** retrouve les rapports reçus sur la fiche de chaque structure, et les ouvre par **Voir** ; le Coordonnateur peut aussi y transmettre un rapport à la place de la structure.

Les rapports en retard sont signalés et font l'objet de relances automatiques par courriel, adressées aux points focaux de la structure, avec un lien vers **Mes rapports** (partie 13). C'est une raison de plus de tenir leurs adresses à jour.

### 10.3 Exports et import

**Exporter (Excel)** et **Rapport PDF** produisent la liste des parties prenantes. **Importer des points focaux** charge une liste complète depuis un fichier Excel (partie 12).

## 11. Ressources humaines

L'écran **Ressources humaines** suit :

- l'**équipe du projet** : chaque agent, sa fonction, son contrat courant et son échéance. **Nouveau contrat** enregistre un renouvellement ;
- les **effectifs d'enquêteurs** mobilisés pour chaque opération de collecte.

Les boutons en bout de ligne modifient ou retirent un agent ou un effectif. Le personnel et les effectifs d'enquêteurs peuvent aussi être chargés depuis un fichier Excel (partie 12). Les contrats qui arrivent à échéance déclenchent des alertes par courriel (partie 13).

## 12. Exporter et importer des données

### 12.1 Exporter

Le bouton **Exporter** de chaque écran produit un fichier Excel du contenu affiché, avec les filtres en cours. Il est proposé aux profils Administrateur, Coordonnateur, Responsable suivi-évaluation et Gestionnaire budgétaire. Certains exports sont réservés : la liste du personnel, les comptes, les rôles et le journal ne s'exportent qu'avec les droits correspondants.

**Graphiques en image.** Chaque graphique de la plateforme (tableau de bord, budget, composantes, indicateurs, projets, onglet « Tableau de bord » des ressources humaines) porte un bouton **Image**, en haut à droite, pour les profils Administrateur, Coordonnateur et Responsable suivi-évaluation. Il télécharge le graphique tel qu'il est affiché, filtres compris, au format PNG, avec son titre, la mention « Source : SISEP — Projet PHASAOC, ANSD » et la date d'extraction : prêt à insérer dans un rapport ou une présentation.

### 12.2 Importer depuis Excel

Cinq listes se chargent depuis un fichier : le **personnel technique**, les **effectifs d'enquêteurs**, les **points focaux**, les **engagements** et les **dépenses** (partie 5.1).

1. Cliquez sur **Importer (Excel)** (Ressources humaines), **Importer des points focaux** (Parties prenantes) ou **Importer des engagements / des dépenses** (Budget), puis sur **Télécharger le modèle Excel** : les colonnes attendues, les listes de valeurs et les instructions.
2. Remplissez-le sans changer les en-têtes de colonnes.
3. Déposez le fichier et cliquez sur **Analyser le fichier** : l'application affiche un **aperçu** ligne par ligne, avec le sort de chaque ligne (« À créer », « À mettre à jour », « Déjà présente », « Doublon » quand elle figure deux fois dans le fichier) et les erreurs (champ manquant, date illisible, structure inconnue…).
4. Cochez **Mettre à jour les enregistrements déjà présents** si les fiches existantes doivent prendre les valeurs du fichier ; sinon elles sont laissées telles quelles (cette option n'existe pas pour les engagements et les dépenses). Puis **confirmez**.

Seules les lignes valides sont enregistrées, toutes ensemble : si l'enregistrement échoue, rien n'est écrit. Le fichier doit être au format .xlsx, .xls ou .csv, faire **5 Mo au plus** et compter **2 000 lignes au plus**. Les accents sont reconnus quel que soit l'encodage du CSV.

## 13. Alertes par courriel

Le SISEP envoie chaque jour, automatiquement :

- les **relances** des rapports périodiques en retard, adressées aux points focaux de la structure (ou, à défaut, à l'adresse de la structure), pas plus d'une fois par semaine pour un même rapport ;
- les **alertes d'échéance de contrat**, à 30, 15, 7 jours et le jour même, adressées aux destinataires fixés dans les paramètres ou, à défaut, aux comptes Coordonnateur et Responsable suivi-évaluation.

## 14. Administration

Le menu **Administration** regroupe les écrans de paramétrage, chacun réservé aux profils qui en ont le droit.

### 14.1 Comptes

- **Ajouter un compte** : nom, prénom, adresse e-mail et rôles. Un mot de passe temporaire est créé : il est envoyé par courriel ou, à défaut, affiché **une seule fois** pour être transmis à la personne par un autre moyen (téléphone, en main propre). Elle devra le changer à sa première connexion.
- **Modifier un compte** : informations personnelles et **rôles**. Pour chaque rôle, choisissez sa portée : **Toutes les structures**, ou une structure précise (cas d'un point focal). **Ajouter un rôle** en ajoute un, la croix le retire. Les rôles qui portent des droits d'administration ou qui saisissent et valident le budget (Administrateur, Coordonnateur, Responsable suivi-évaluation) s'attribuent toujours sur **Toutes les structures** : la portée est alors grisée.
- **Mot de passe oublié** : la personne peut se dépanner seule depuis l'écran de connexion (voir la partie 1.1). Sinon, dans « Modifier un compte », rubrique **Mot de passe**, cliquez sur **Nouveau mot de passe temporaire**. L'ancien cesse aussitôt de fonctionner ; le nouveau part par courriel et s'affiche une seule fois, pour le cas où le message n'arriverait pas. La personne le changera à sa connexion. Votre propre mot de passe se change depuis « Mon profil ».
- **Désactiver** un compte (icône en bout de ligne, ou case « Compte actif ») empêche toute connexion sans rien effacer de ce que la personne a saisi.

Garde-fous : un compte ne peut pas cumuler la saisie et la validation budgétaires, sauf avec le rôle Administrateur ou Responsable suivi-évaluation ; un administrateur ne peut pas se retirer à lui-même le rôle Administrateur. Toute modification des rôles est inscrite au journal.

### 14.2 Rôles

Le détail des permissions de chaque rôle (voir la partie 1.4).

### 14.3 Indicateurs

Le catalogue des indicateurs de performance (partie 7.5).

### 14.4 Modèles d'étapes

Les modèles proposés lors de la structuration d'une activité (partie 4.2) : créer un modèle et ses étapes, le **modifier**, le **retirer du catalogue** (il n'est plus proposé mais reste valable) ou le **supprimer**. Les étapes déjà créées sur les activités à partir d'un modèle ne sont jamais touchées.

### 14.5 Parties prenantes

Le référentiel des structures et des points focaux, avec les mêmes possibilités que la partie 10.

### 14.6 Journal

Le journal enregistre toutes les écritures sensibles : budget, comptes et rôles, activités, indicateurs, points focaux, documents. Pour chacune : qui, quand, depuis quel poste, et l'état avant et après. Un changement de mot de passe y figure, jamais le mot de passe. Le journal est filtrable et exportable.

### 14.7 Paramètres

| Paramètre | Rôle | Valeur par défaut |
|---|---|---|
| Seuil de retard | Écart entre taux d'exécution et rythme attendu en deçà duquel une activité passe « en retard » | −10 points |
| Seuil de risque | Même écart, en deçà duquel une activité passe « risque élevé » | −20 points |
| Échéance des rapports | Délai après la fin du trimestre pour transmettre le rapport périodique | 15 jours |
| Seuils des projets | Part de la durée écoulée et écart de progression qui font passer une activité de projet « à risque » | 2/3 de la durée, −20 points |
| Destinataires des alertes | Adresses séparées par des virgules ; vide : coordonnateur et suivi-évaluation | vide |
| Échéances de contrat | Jours restants qui déclenchent une alerte | 30, 15, 7, 0 |
| Intervalle des relances | Délai minimal entre deux relances d'un même rapport | 7 jours |

## 15. Questions fréquentes

**Je ne vois pas un bouton décrit dans ce guide.**
Votre profil ne permet pas cette action, ou pas sur cette structure. Demandez à l'administrateur de vérifier vos rôles et leur portée.

**L'application refuse que je valide un engagement.**
Vous l'avez saisi vous-même : une autre personne habilitée doit le valider. C'est voulu.

**Mon engagement est validé sans être passé par « Écritures à valider ».**
Vous avez le profil Responsable suivi-évaluation : vos engagements et vos dépenses sont validés dès l'enregistrement (partie 1.4). Relisez le montant avant d'enregistrer : en cas d'erreur, utilisez **Annuler pour corriger**, avec un motif, puis saisissez la bonne écriture (partie 4.3).

**Mon engagement est refusé pour dépassement.**
Le total engagé sur la ligne dépasserait la dotation notifiée. Vérifiez le disponible de la ligne, ou faites d'abord notifier la révision du budget.

**L'archivage d'une composante ou d'une activité est refusé.**
Elle contient encore des éléments ou porte un budget. Archivez d'abord ce qu'elle contient ; une activité dotée ou engagée ne s'archive pas.

**La liste « Inviter un sectoriel » est vide ou incomplète.**
Seuls apparaissent les comptes actifs qui ont le rôle Point focal de structure, ou qui sont reliés à la fiche d'un point focal actif. Créez le compte, puis reliez-le à la fiche du point focal ou donnez-lui le rôle.

**Mon fichier est refusé.**
Vérifiez sa taille : 10 Mo pour un justificatif, 50 Mo pour un document de la bibliothèque, 5 Mo pour un import Excel. Pour un import, vérifiez aussi que les en-têtes du modèle n'ont pas été modifiés.

**Un taux affiche « — ».**
Il n'est pas calculable, en général faute de budget notifié ou de cible. Ce n'est pas une erreur de saisie.

**Une valeur d'indicateur saisie n'apparaît pas comme officielle.**
Elle attend sa validation par un Responsable suivi-évaluation ou le Coordonnateur : elle est affichée hachurée dans l'évolution et marquée « en attente de validation ».

**Je ne vois pas le bouton « Valider » sur une valeur en attente.**
C'est vous qui l'avez saisie ou corrigée : un autre Responsable suivi-évaluation ou le Coordonnateur doit la valider.
