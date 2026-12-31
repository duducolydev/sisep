# -*- coding: utf-8 -*-
"""
Génère les manuels d'utilisation SISEP, un par rôle, en PDF.

    python docs/Manuels/generer.py            # les six manuels
    python docs/Manuels/generer.py rse        # un seul

Pourquoi un générateur plutôt que six documents écrits à la main : les six
manuels partagent la moitié de leur contenu (se connecter, se repérer, lire
une barre d'exécution, exporter). Écrits séparément, ils divergent dès la
première correction. Ici le chapitre commun n'existe qu'une fois, et chaque
rôle compose la liste des chapitres qui le concernent.

Pagination explicite : Chrome n'implémente pas les boîtes de marge de @page,
donc ni en-tête courant ni numéro de page automatique. Le générateur remplit
donc lui-même des pages de 210 × 297 mm, en estimant la hauteur de chaque
bloc. L'estimation est volontairement prudente — une page un peu aérée vaut
mieux qu'un bloc coupé en deux.

Les captures viennent de docs/Captures_Manuel/ ; elles sont annotées par une
surcouche SVG en coordonnées fractionnaires (0-1), converties à la taille
réelle de l'image pour que les traits ne soient pas déformés.
"""

from __future__ import annotations

import html
import os
import struct
import subprocess
import sys
from dataclasses import dataclass, field

ICI = os.path.dirname(os.path.abspath(__file__))
CAPTURES = os.path.join(os.path.dirname(ICI), "Captures_Manuel")
CHROME = [
    r"C:\Program Files\Google\Chrome\Application\chrome.exe",
    r"C:\Program Files (x86)\Google\Chrome\Application\chrome.exe",
    r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe",
]

LARGEUR_MM = 178.0          # largeur utile d'une page
HAUTEUR_MM = 263.0          # hauteur utile, marge de sécurité comprise
VERSION = "Décembre 2026"


# --------------------------------------------------------------------------
# Captures : dimensions réelles, pour que la surcouche SVG ne déforme rien
# --------------------------------------------------------------------------

_dims: dict[str, tuple[int, int]] = {}


def dimensions(nom: str) -> tuple[int, int]:
    if nom not in _dims:
        with open(os.path.join(CAPTURES, nom), "rb") as f:
            entete = f.read(24)
        _dims[nom] = struct.unpack(">II", entete[16:24])
    return _dims[nom]


# --------------------------------------------------------------------------
# Blocs
# --------------------------------------------------------------------------


@dataclass
class Bloc:
    html: str
    hauteur: float          # estimation en mm
    solidaire: bool = False  # ne jamais séparer du bloc suivant


def _lignes(texte: str, par_ligne: int) -> int:
    brut = len(texte.replace("<b>", "").replace("</b>", "").replace("<i>", "").replace("</i>", ""))
    return max(1, -(-brut // par_ligne))


def titre_chapitre(kicker: str, titre: str, chapo: str = "") -> Bloc:
    h = 20.0 + (_lignes(chapo, 88) * 5.4 if chapo else 0)
    c = f'<p class="lede">{chapo}</p>' if chapo else ""
    return Bloc(
        f'<p class="chap-kicker">{kicker}</p><h2 class="chap">{titre}</h2>'
        f'<div class="chap-rule"></div>{c}',
        h,
        solidaire=True,
    )


def h3(texte: str) -> Bloc:
    return Bloc(f"<h3>{texte}</h3>", 7.4, solidaire=True)


def h4(texte: str) -> Bloc:
    return Bloc(f"<h4>{texte}</h4>", 5.4, solidaire=True)


def p(texte: str) -> Bloc:
    return Bloc(f"<p>{texte}</p>", _lignes(texte, 103) * 4.25 + 2.6)


def liste(items: list[str], ordonnee: bool = False) -> Bloc:
    t = "ol" if ordonnee else "ul"
    corps = "".join(f"<li>{i}</li>" for i in items)
    h = sum(_lignes(i, 98) * 4.25 + 1.2 for i in items) + 2.6
    return Bloc(f"<{t}>{corps}</{t}>", h)


def etapes(items: list[str]) -> Bloc:
    corps = "".join(f"<li>{i}</li>" for i in items)
    h = sum(_lignes(i, 94) * 4.25 + 2.0 for i in items) + 3.0
    return Bloc(f'<ol class="steps">{corps}</ol>', h)


def encadre(genre: str, titre: str, corps: str) -> Bloc:
    """genre : info | warn | rule-b | ok."""
    h = 6.0 + 4.6 + _lignes(corps, 96) * 4.25 + 3.0
    return Bloc(f'<div class="box {genre}"><div class="box-t">{titre}</div><p>{corps}</p></div>', h)


def encadre_liste(genre: str, titre: str, items: list[str]) -> Bloc:
    corps = "".join(f"<li>{i}</li>" for i in items)
    h = 6.0 + 4.6 + sum(_lignes(i, 92) * 4.25 + 1.2 for i in items) + 3.0
    return Bloc(f'<div class="box {genre}"><div class="box-t">{titre}</div><ul>{corps}</ul></div>', h)


def tableau(entetes: list[str], lignes: list[list[str]], classes: list[str] | None = None) -> Bloc:
    cls = classes or [""] * len(entetes)
    th = "".join(f'<th class="{c}">{e}</th>' for e, c in zip(entetes, cls))
    trs = []
    h = 8.0
    for ligne in lignes:
        tds = "".join(f'<td class="{c}">{v}</td>' for v, c in zip(ligne, cls))
        trs.append(f"<tr>{tds}</tr>")
        h += max(_lignes(v, max(14, int(95 / len(entetes)))) for v in ligne) * 4.0 + 2.2
    return Bloc(f"<table><thead><tr>{th}</tr></thead><tbody>{''.join(trs)}</tbody></table>", h + 3.0)


def separateur() -> Bloc:
    return Bloc('<div class="sep"></div>', 8.0)


# --------------------------------------------------------------------------
# Figures annotées
# --------------------------------------------------------------------------


@dataclass
class Cadre:
    x: float
    y: float
    w: float
    h: float
    couleur: str = ""      # "" rouge, "bleu", "vert"


@dataclass
class Fleche:
    x1: float
    y1: float
    x2: float
    y2: float


@dataclass
class Pin:
    x: float
    y: float
    n: int


def figure(
    fichier: str,
    legende: str,
    cadres: list[Cadre] | None = None,
    fleches: list[Fleche] | None = None,
    pins: list[Pin] | None = None,
    reperes: list[str] | None = None,
    largeur: float = 1.0,
    recadrer: tuple[float, float, float, float] | None = None,
) -> Bloc:
    """
    Une capture, éventuellement annotée.

    Coordonnées en fractions de l'image (0-1), converties ici à sa taille
    réelle : la surcouche SVG se met à l'échelle avec l'image, sans
    déformer les traits.

    recadrer : (x, y, w, h) en fractions, pour ne montrer qu'une zone.
    reperes  : légende numérotée, en regard des pastilles.
    """
    w, h = dimensions(fichier)
    rx, ry, rw, rh = recadrer or (0.0, 0.0, 1.0, 1.0)
    vb = f"{rx * w:.0f} {ry * h:.0f} {rw * w:.0f} {rh * h:.0f}"
    ratio = (rh * h) / (rw * w)

    mm = LARGEUR_MM * largeur
    trait = max(3.0, w / 420.0)
    rayon = max(14.0, w / 72.0)

    elements = []
    for c in (cadres or []):
        elements.append(
            f'<rect class="cadre {c.couleur}" x="{c.x * w:.0f}" y="{c.y * h:.0f}" '
            f'width="{c.w * w:.0f}" height="{c.h * h:.0f}" stroke-width="{trait:.1f}"/>'
        )
    for f in (fleches or []):
        x1, y1, x2, y2 = f.x1 * w, f.y1 * h, f.x2 * w, f.y2 * h
        dx, dy = x2 - x1, y2 - y1
        n = max(1e-6, (dx * dx + dy * dy) ** 0.5)
        ux, uy = dx / n, dy / n
        px, py = -uy, ux
        t = rayon * 0.85
        elements.append(
            f'<path class="fleche" d="M {x1:.0f} {y1:.0f} L {x2:.0f} {y2:.0f}" stroke-width="{trait:.1f}"/>'
            f'<path class="fleche" d="M {x2:.0f} {y2:.0f} '
            f'L {x2 - ux * t + px * t * 0.55:.0f} {y2 - uy * t + py * t * 0.55:.0f} '
            f'L {x2 - ux * t - px * t * 0.55:.0f} {y2 - uy * t - py * t * 0.55:.0f} Z" '
            f'fill="#C8372A" stroke-width="{trait * 0.6:.1f}"/>'
        )
    for pin in (pins or []):
        cx, cy = pin.x * w, pin.y * h
        elements.append(
            f'<circle class="pin-c" cx="{cx:.0f}" cy="{cy:.0f}" r="{rayon:.0f}"/>'
            f'<text class="pin-t" x="{cx:.0f}" y="{cy:.0f}" font-size="{rayon * 1.25:.0f}">{pin.n}</text>'
        )

    svg = ""
    if elements:
        svg = (
            f'<svg viewBox="{vb}" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">'
            + "".join(elements)
            + "</svg>"
        )

    style_img = ""
    if recadrer:
        style_img = (
            f'style="width:{100 / rw:.3f}%;margin-left:-{rx * 100 / rw:.3f}%;'
            f'margin-top:-{ry * 100 / rh * ratio / ratio:.3f}%"'
        )

    cap = f'<figcaption>{legende}</figcaption>' if legende else ""
    leg = ""
    hauteur_leg = 0.0
    if reperes:
        leg = '<ol class="legende">' + "".join(f"<li>{r}</li>" for r in reperes) + "</ol>"
        hauteur_leg = sum(_lignes(r, 92) * 4.0 + 1.2 for r in reperes) + 2.0

    if recadrer:
        interne = (
            f'<div style="position:relative;width:100%;padding-bottom:{ratio * 100:.3f}%;overflow:hidden">'
            f'<img src="../Captures_Manuel/{fichier}" alt="" '
            f'style="position:absolute;left:-{rx * 100 / rw:.3f}%;top:-{ry * 100 / rh:.3f}%;'
            f'width:{100 / rw:.3f}%;height:{100 / rh:.3f}%;max-width:none">'
            f"{svg}</div>"
        )
    else:
        interne = f'<img src="../Captures_Manuel/{fichier}" alt="">{svg}'

    bloc = (
        f'<figure style="width:{largeur * 100:.1f}%">'
        f'<div class="shot">{interne}</div>{cap}{leg}</figure>'
    )
    hauteur = mm * ratio + (_lignes(legende, 108) * 3.9 + 1.6 if legende else 0) + hauteur_leg + 3.0
    return Bloc(bloc, hauteur, solidaire=False)


# --------------------------------------------------------------------------
# Mise en pages
# --------------------------------------------------------------------------


def paginer(blocs: list[Bloc]) -> list[list[Bloc]]:
    pages: list[list[Bloc]] = []
    courante: list[Bloc] = []
    reste = HAUTEUR_MM
    i = 0
    while i < len(blocs):
        b = blocs[i]
        besoin = b.hauteur
        if b.solidaire and i + 1 < len(blocs):
            # Un titre seul en bas de page est une coquille de mise en
            # pages : on exige de quoi poser au moins le début de ce qu'il
            # annonce. 70 mm, soit une capture de taille courante.
            besoin += min(blocs[i + 1].hauteur, 70.0)
        if besoin > reste and courante:
            pages.append(courante)
            courante, reste = [], HAUTEUR_MM
            continue
        courante.append(b)
        reste -= b.hauteur
        i += 1
    if courante:
        pages.append(courante)

    # Une dernière page qui ne porte qu'un bloc ou deux donne l'impression
    # d'un document mal fini. On lui reprend de quoi la remplir sur la page
    # précédente, tant que celle-ci garde de la matière.
    if len(pages) >= 2:
        derniere = sum(b.hauteur for b in pages[-1])
        avant = sum(b.hauteur for b in pages[-2])
        while len(pages[-2]) >= 2:
            deplace = pages[-2][-1]
            if deplace.hauteur + derniere > HAUTEUR_MM:
                break
            # On ne déplace que si les deux pages s'en trouvent plus
            # proches l'une de l'autre : sinon on ne fait que déporter le
            # vide d'une page sur l'autre.
            if abs((avant - deplace.hauteur) - (derniere + deplace.hauteur)) >= abs(avant - derniere):
                break
            pages[-2].pop()
            pages[-1].insert(0, deplace)
            derniere += deplace.hauteur
            avant -= deplace.hauteur
            # Rééquilibrer ne doit pas laisser un titre seul en fin de page :
            # il suit ce qu'il annonce.
            while (pages[-2] and pages[-2][-1].solidaire
                   and pages[-2][-1].hauteur + derniere <= HAUTEUR_MM):
                titre = pages[-2].pop()
                pages[-1].insert(0, titre)
                derniere += titre.hauteur
                avant -= titre.hauteur
    return pages


def page_html(contenu: str, chapitre: str, role: str, numero: int, couverture: bool = False) -> str:
    if couverture:
        return f'<section class="page cover"><div class="page-inner">{contenu}</div></section>'
    return (
        '<section class="page">'
        f'<div class="phead"><span class="pt">SISEP · Manuel {role}</span><span>{chapitre}</span></div>'
        f'<div class="page-inner">{contenu}</div>'
        f'<div class="pfoot"><span>ANSD · Projet PHASAOC · {VERSION}</span>'
        f'<span class="num">{numero}</span></div>'
        "</section>"
    )


def couverture(role: str, chapo: str, destinataires: str) -> str:
    return (
        '<div class="brand">SISEP<small>Système de suivi-évaluation · Projet PHASAOC</small></div>'
        '<div class="spacer"></div>'
        '<div class="rule"></div>'
        '<p class="kicker">Manuel d\'utilisation</p>'
        f'<h1>Prendre en main SISEP</h1>'
        f'<p class="role">{role}</p>'
        f'<p class="chapo">{chapo}</p>'
        '<div class="spacer"></div>'
        f'<div class="meta"><b>Pour qui :</b> {destinataires}<br>'
        f'<b>Version :</b> {VERSION} · <b>Adresse :</b> sisephasaoc.ansd.sn<br>'
        '<b>Édité par :</b> Agence Nationale de la Statistique et de la Démographie — Unité de gestion du projet</div>'
    )


def construire(nom_fichier: str, role: str, chapo: str, destinataires: str,
               chapitres: list[tuple[str, list[Bloc]]]) -> str:
    pages_html = [page_html(couverture(role, chapo, destinataires), "", role, 0, couverture=True)]
    numero = 1
    for titre_court, blocs in chapitres:
        for page in paginer(blocs):
            numero += 1
            pages_html.append(page_html("".join(b.html for b in page), titre_court, role, numero))

    doc = (
        '<!doctype html><html lang="fr"><head><meta charset="utf-8">'
        f'<title>SISEP — Manuel {html.escape(role)}</title>'
        '<link rel="stylesheet" href="style.css"></head><body>'
        + "".join(pages_html)
        + "</body></html>"
    )
    chemin = os.path.join(ICI, nom_fichier + ".html")
    with open(chemin, "w", encoding="utf-8") as f:
        f.write(doc)
    return chemin


def en_pdf(chemin_html: str) -> str:
    chrome = next((c for c in CHROME if os.path.exists(c)), None)
    if chrome is None:
        raise SystemExit("Aucun navigateur Chromium trouvé pour l'impression PDF.")
    sortie = chemin_html[:-5] + ".pdf"
    url = "file:///" + chemin_html.replace("\\", "/")
    subprocess.run(
        [chrome, "--headless", "--disable-gpu", "--no-sandbox", "--no-pdf-header-footer",
         f"--print-to-pdf={sortie}", "--virtual-time-budget=30000", url],
        check=True, capture_output=True,
    )
    return sortie


# --------------------------------------------------------------------------
# Sommaire et numérotation des chapitres
# --------------------------------------------------------------------------

import re  # noqa: E402


def _renumeroter(chapitres: list[tuple[str, list[Bloc]]]) -> list[tuple[str, str]]:
    """Renumérote « Chapitre N » dans l'ordre du manuel et renvoie les titres."""
    titres = []
    for i, (_court, blocs) in enumerate(chapitres, start=1):
        if not blocs:
            continue
        b = blocs[0]
        b.html = re.sub(
            r'(<p class="chap-kicker">)Chapitre\s+\d+(</p>)',
            lambda m: f"{m.group(1)}Chapitre {i}{m.group(2)}",
            b.html,
            count=1,
        )
        m = re.search(r'<h2 class="chap">(.*?)</h2>', b.html, re.S)
        titres.append((str(i), m.group(1) if m else _court))
    return titres


def sommaire(titres: list[tuple[str, str]], resumes: dict[str, str] | None = None) -> list[Bloc]:
    resumes = resumes or {}
    items = []
    for num, titre in titres:
        d = f'<span class="d">{resumes[num]}</span>' if num in resumes else ""
        items.append(
            f'<li><span class="mono" style="color:#B8802E;font-weight:600">{num}.</span> '
            f'<span class="t">{titre}</span>{d}</li>'
        )
    corps = '<ol class="toc" style="list-style:none;padding:0">' + "".join(items) + "</ol>"
    h = 22.0 + sum(6.2 for _ in titres)
    return [
        titre_chapitre("Sommaire", "Ce que contient ce manuel",
                       "Chaque chapitre commence sur une nouvelle page. Les chapitres 1 à 4 sont "
                       "communs à tous les rôles ; les suivants décrivent vos écrans."),
        Bloc(corps, h),
    ]


# --------------------------------------------------------------------------
# Point d'entrée
# --------------------------------------------------------------------------


def main(argv: list[str]) -> int:
    import manuels

    voulus = argv[1:] or list(manuels.MANUELS)
    inconnus = [v for v in voulus if v not in manuels.MANUELS]
    if inconnus:
        print("Manuel inconnu :", ", ".join(inconnus))
        print("Disponibles :", ", ".join(manuels.MANUELS))
        return 1

    for cle in voulus:
        m = manuels.MANUELS[cle]
        titres = _renumeroter(m["chapitres"])
        chapitres = [("Sommaire", sommaire(titres))] + m["chapitres"]
        chemin = construire(m["fichier"], m["role"], m["chapo"], m["destinataires"], chapitres)
        pdf = en_pdf(chemin)
        pages = sum(len(paginer(b)) for _t, b in chapitres) + 1
        print(f"{m['role']:<30} {os.path.basename(pdf):<44} ~{pages} pages")
    return 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv))
