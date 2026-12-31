# Manuels d'utilisation SISEP

Six manuels, un par rôle. Chacun est autonome : il contient les chapitres
communs (se connecter, se repérer, lire une barre d'exécution) et les seuls
chapitres qui concernent le rôle. On peut donc en diffuser un sans les autres.

| Fichier | Pour qui | Pages |
|---|---|---|
| `SISEP - Manuel Administrateur.pdf` | Administrateur de la plateforme | ~50 |
| `SISEP - Manuel Responsable suivi-évaluation.pdf` | RSE de l'UGP et son équipe | ~44 |
| `SISEP - Manuel Coordonnateur.pdf` | Coordonnateur et son adjoint | ~37 |
| `SISEP - Manuel Responsable administratif et financier.pdf` | RAF (ex-gestionnaire budgétaire) | ~25 |
| `SISEP - Manuel Lecteur.pdf` | COPIL, partenaires, observateurs | ~17 |
| `SISEP - Manuel Point focal de structure.pdf` | Points focaux des structures | ~11 |

## Régénérer

Les captures viennent de `docs/Captures_Manuel/`. Le rendu PDF passe par
Chrome en mode headless — aucune dépendance Python à installer.

```bash
cd docs/Manuels
python generer.py                 # les six
python generer.py rse lecteur     # une sélection
```

Clés disponibles : `administrateur`, `coordonnateur`, `rse`, `raf`,
`point-focal`, `lecteur`.

Chaque exécution réécrit le `.html` intermédiaire à côté du `.pdf` : utile
pour ajuster la mise en forme dans `style.css` et réimprimer depuis le
navigateur, sans repasser par le générateur.

## Organisation des fichiers

| Fichier | Rôle |
|---|---|
| `generer.py` | Blocs, figures annotées, pagination, impression PDF. |
| `contenu.py` | Les chapitres. C'est ici qu'on corrige un texte ou une annotation. |
| `manuels.py` | La composition : quel rôle reçoit quels chapitres. |
| `style.css` | Mise en forme, reprise des jetons de `apps/web/src/styles/tokens.css`. |
| `fonts/` | Les polices de l'application, copiées depuis `@fontsource`. |

## Mettre à jour après un changement d'écran

1. Reprendre la capture et la déposer dans `docs/Captures_Manuel/` sous le
   même numéro — les annotations sont en coordonnées **fractionnaires**, donc
   une capture de taille différente reste correctement annotée tant que le
   cadrage est le même.
2. Si l'écran a changé de disposition, ajuster les `Cadre`, `Fleche` et `Pin`
   de la figure concernée dans `contenu.py` : les coordonnées vont de 0 à 1,
   `(0, 0)` en haut à gauche de l'image.
3. Relancer `python generer.py`.

## Ce que le générateur garantit, et ce qu'il ne garantit pas

La pagination est explicite : Chrome n'implémente pas les boîtes de marge de
`@page`, donc ni en-tête courant ni numéro de page automatique. Le générateur
estime la hauteur de chaque bloc et remplit lui-même des pages de
210 × 297 mm. L'estimation est volontairement prudente, et un bloc n'est
jamais coupé — au prix de pages parfois aérées en fin de chapitre.

En revanche, rien ne vérifie qu'un texte très long ne déborde pas d'une page.
Après avoir ajouté un long paragraphe, ouvrez le PDF et regardez la page
concernée.
