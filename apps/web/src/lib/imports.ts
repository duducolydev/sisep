import type { AjustementsPossibles } from './ajustements-import'

const BASE = (import.meta.env.VITE_API_URL as string | undefined) ?? '/api/v1'

export type TypeImport = 'personnel' | 'effectifs-enqueteurs' | 'points-focaux' | 'engagements' | 'depenses'

/** Miroir de LecteurFichierImport::TAILLE_MAX_OCTETS — vérifié avant l'envoi. */
export const TAILLE_MAX_IMPORT_OCTETS = 5 * 1024 * 1024
export const EXTENSIONS_IMPORT = ['.xlsx', '.xls', '.csv']

export type StatutLigneImport = 'creation' | 'mise_a_jour' | 'existante' | 'doublon' | 'neutralisee' | 'ecartee' | 'erreur'

/** Miroir de LigneImport::CAUSE_* — ce qui se corrige de la même façon. */
export type CauseErreurImport = 'code_inconnu' | 'negatif_isole' | 'montant_nul' | 'autre'

export interface LigneRapportImport {
  ligne: number
  libelle: string
  statut: StatutLigneImport
  messages: string[]
  /** Renseignée sur les seules lignes en erreur. */
  cause: CauseErreurImport | null
  /** Ligne importée ou écartée sans erreur, mais à relire (plafond, date hors exercice, annulation douteuse). */
  attention: boolean
  exercice: number | null
  montant: number | null
  /** Code comptable, s'il peut s'associer à une ligne du PTBA depuis la fenêtre. */
  code: string | null
  libelleComptable: string | null
  /** Objet de l'opération dans le fichier ; seuls les engagements en ont un. */
  objet: string | null
  /** Ce qui peut se décider pour cette ligne depuis la fenêtre ; null si rien. */
  ajustement: AjustementsPossibles | null
}

export interface RapportImport {
  type: TypeImport
  applique: boolean
  fichier: { nom: string; tailleOctets: number; format: string; encodage: string | null; colonnesIgnorees: string[] }
  resume: { lignes: number; creations: number; misesAJour: number; existantes: number; doublons: number; neutralisees: number; ecartees: number; erreurs: number }
  lignes: LigneRapportImport[]
}

export function urlModeleImport(type: TypeImport): string {
  return `${BASE}/imports/${type}/modele.xlsx`
}

export interface FiltresLignesImport {
  statut: StatutLigneImport | null
  cause: CauseErreurImport | null
  exercice: number | null
  /** Seulement les lignes à relire. */
  attention: boolean
  recherche: string
}

export const FILTRES_IMPORT_VIDES: FiltresLignesImport = { statut: null, cause: null, exercice: null, attention: false, recherche: '' }

const sansAccent = (texte: string) => texte.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()

/** Les filtres se cumulent. La recherche porte sur le numéro de ligne, le libellé, l'objet, le code et le détail affiché. */
export function filtrerLignesImport(lignes: LigneRapportImport[], filtres: FiltresLignesImport): LigneRapportImport[] {
  const recherche = sansAccent(filtres.recherche.trim())

  return lignes.filter(
    (l) =>
      (filtres.statut === null || l.statut === filtres.statut) &&
      (filtres.cause === null || l.cause === filtres.cause) &&
      (filtres.exercice === null || l.exercice === filtres.exercice) &&
      (!filtres.attention || l.attention) &&
      (recherche === '' ||
        String(l.ligne) === recherche ||
        sansAccent([l.libelle, l.objet ?? '', l.code ?? '', ...l.messages].join(' ')).includes(recherche)),
  )
}

/** Erreurs regroupées par cause, la plus fréquente d'abord. */
export function causesDErreur(lignes: LigneRapportImport[]): { cause: CauseErreurImport; nombre: number }[] {
  const nombres = new Map<CauseErreurImport, number>()
  for (const { cause } of lignes) {
    if (cause !== null) nombres.set(cause, (nombres.get(cause) ?? 0) + 1)
  }

  return [...nombres].map(([cause, nombre]) => ({ cause, nombre })).sort((a, b) => b.nombre - a.nombre)
}

export interface CodeInconnu {
  code: string
  libelle: string | null
  nombre: number
  montant: number
}

/** Codes à associer, un par code et non par ligne ; le plus gros montant d'abord. */
export function codesInconnus(lignes: LigneRapportImport[]): CodeInconnu[] {
  const parCode = new Map<string, CodeInconnu>()
  for (const l of lignes) {
    if (l.cause !== 'code_inconnu' || l.code === null) continue
    const groupe = parCode.get(l.code) ?? { code: l.code, libelle: l.libelleComptable, nombre: 0, montant: 0 }
    groupe.nombre += 1
    groupe.montant += l.montant ?? 0
    parCode.set(l.code, groupe)
  }

  return [...parCode.values()].sort((a, b) => b.montant - a.montant)
}

async function envoyerFichier(chemin: string, donnees: FormData): Promise<Response> {
  const reponse = await fetch(`${BASE}/imports/${chemin}`, { method: 'POST', credentials: 'include', body: donnees })
  if (reponse.status === 413) {
    throw new Error('Fichier trop volumineux : 5 Mo au plus.')
  }
  if (!reponse.ok) {
    const probleme = (await reponse.json().catch(() => undefined)) as { detail?: string; title?: string } | undefined
    throw new Error(probleme?.detail ?? probleme?.title ?? `Erreur ${reponse.status}`)
  }

  return reponse
}

/** Aperçu (`confirmer` faux) ou import effectif du fichier — même fichier, deux appels. */
export async function envoyerImport(
  type: TypeImport,
  fichier: File,
  options: { miseAJour: boolean; confirmer: boolean },
): Promise<RapportImport> {
  const donnees = new FormData()
  donnees.append('fichier', fichier)
  donnees.append('miseAJour', options.miseAJour ? '1' : '0')
  donnees.append('confirmer', options.confirmer ? '1' : '0')

  return (await envoyerFichier(type, donnees)).json() as Promise<RapportImport>
}

/** Télécharge les lignes refusées, avec leur motif, pour les renvoyer à qui a produit le fichier. */
export async function telechargerErreursImport(type: TypeImport, fichier: File, miseAJour: boolean): Promise<void> {
  const donnees = new FormData()
  donnees.append('fichier', fichier)
  donnees.append('miseAJour', miseAJour ? '1' : '0')

  const url = URL.createObjectURL(await (await envoyerFichier(`${type}/erreurs.xlsx`, donnees)).blob())
  const lien = document.createElement('a')
  lien.href = url
  lien.download = `import-${type}-lignes-en-erreur.xlsx`
  lien.click()
  URL.revokeObjectURL(url)
}
