import { useDeferredValue, useMemo, useState } from 'react'
import { AjusterLigneImport } from './AjusterLigneImport'
import { Modale } from './Modale'
import { Bouton } from './Bouton'
import { DropzoneFichier } from './DropzoneFichier'
import { CodesComptablesImport } from './CodesComptablesImport'
import { IconeTelecharger } from './Icones'
import { Pagination } from './Pagination'
import { trancherPage } from '@/lib/pagination'
import { usePeut } from '@/lib/use-permissions'
import {
  causesDErreur,
  codesInconnus,
  envoyerImport,
  EXTENSIONS_IMPORT,
  filtrerLignesImport,
  FILTRES_IMPORT_VIDES,
  TAILLE_MAX_IMPORT_OCTETS,
  telechargerErreursImport,
  urlModeleImport,
  type CauseErreurImport,
  type FiltresLignesImport,
  type RapportImport,
  type StatutLigneImport,
  type TypeImport,
} from '@/lib/imports'

const STATUTS: Record<StatutLigneImport, { libelle: string; classe: string }> = {
  creation: { libelle: 'À créer', classe: 'bg-success/15 text-success' },
  mise_a_jour: { libelle: 'À mettre à jour', classe: 'bg-accent-bg text-accent' },
  existante: { libelle: 'Déjà présente', classe: 'bg-nested text-muted' },
  doublon: { libelle: 'Doublon', classe: 'bg-nested text-muted' },
  neutralisee: { libelle: 'Neutralisée', classe: 'bg-nested text-muted' },
  ecartee: { libelle: 'Écartée', classe: 'bg-nested text-muted' },
  erreur: { libelle: 'Erreur', classe: 'bg-bad-bg text-bad' },
}

const CAUSES: Record<CauseErreurImport, string> = {
  code_inconnu: 'Code comptable inconnu',
  negatif_isole: 'Montant négatif isolé',
  montant_nul: 'Montant à 0 sans dépense',
  autre: 'Autre erreur',
}

const TAILLE_PAGE = 50

interface ImportExcelModaleProps {
  type: TypeImport
  titre: string
  onFermer: () => void
  /** Après un import effectif : rafraîchir les listes concernées. */
  onImporte: (rapport: RapportImport) => Promise<void> | void
  /**
   * Faux pour les écritures budgétaires : un engagement ou une dépense déjà
   * présent ne se réécrit pas par import, il se corrige dans SISEP.
   */
  avecMiseAJour?: boolean
  /** Précision sous le titre, propre au type d'import. */
  aide?: string
}

/**
 * Import par fichier Excel en deux temps : un aperçu ligne à ligne
 * (créations, mises à jour, doublons, erreurs) sans rien écrire, puis
 * l'import des seules lignes valides.
 */
export function ImportExcelModale({ type, titre, onFermer, onImporte, avecMiseAJour = true, aide }: ImportExcelModaleProps) {
  const [fichier, setFichier] = useState<File | null>(null)
  const [miseAJour, setMiseAJour] = useState(false)
  const [apercu, setApercu] = useState<RapportImport | null>(null)
  /** Lignes ajustées depuis l'analyse affichée, qui ne les reflète pas encore. */
  const [ajustees, setAjustees] = useState<Record<number, string>>({})
  const [enCours, setEnCours] = useState(false)
  const [erreur, setErreur] = useState<string | null>(null)

  function choisirFichier(suivant: File | null) {
    setFichier(suivant)
    setApercu(null)
    setAjustees({})
    setErreur(null)
  }

  async function analyser(confirmer: boolean) {
    if (fichier === null) {
      setErreur('Choisissez un fichier.')

      return
    }
    const extension = fichier.name.slice(fichier.name.lastIndexOf('.')).toLowerCase()
    if (!EXTENSIONS_IMPORT.includes(extension)) {
      setErreur('Format non pris en charge : .xlsx, .xls ou .csv.')

      return
    }
    if (fichier.size > TAILLE_MAX_IMPORT_OCTETS) {
      setErreur('Fichier trop volumineux : 5 Mo au plus.')

      return
    }

    setErreur(null)
    setEnCours(true)
    try {
      const rapport = await envoyerImport(type, fichier, { miseAJour, confirmer })
      if (confirmer) {
        await onImporte(rapport)
        onFermer()
      } else {
        setApercu(rapport)
        setAjustees({})
      }
    } catch (e) {
      setErreur(e instanceof Error ? e.message : "L'import a échoué. Réessayez.")
    } finally {
      setEnCours(false)
    }
  }

  // Un code vient d'être associé : le même fichier se relit avec ce qu'on sait maintenant.
  const reanalyser = () => analyser(false)

  const nombreAjustees = Object.keys(ajustees).length
  const aImporter = apercu ? apercu.resume.creations + apercu.resume.misesAJour : 0

  return (
    <Modale titre={titre} onFermer={onFermer} taille={apercu ? 'tres-large' : 'large'}>
      {erreur !== null && (
        <div role="alert" className="mb-4 rounded-[var(--radius-controle)] bg-bad-bg px-4 py-3 text-bad">
          {erreur}
        </div>
      )}

      <div className="flex flex-col gap-4">
        {/* Le fichier analysé, la place revient à l'aperçu. */}
        {apercu === null && (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius-controle)] bg-nested px-4 py-3 text-sm">
          <p className="text-muted">Partez du modèle : colonnes attendues, listes de valeurs et instructions.</p>
          <a
            href={urlModeleImport(type)}
            className="flex items-center gap-1.5 rounded-[var(--radius-controle)] border border-border bg-surface px-3 py-1.5 font-semibold text-accent transition-colors hover:border-accent"
          >
            <IconeTelecharger />
            Télécharger le modèle Excel
          </a>
        </div>
        )}

        <div className="flex flex-col gap-1">
          <DropzoneFichier fichier={fichier} onChange={choisirFichier} accept={EXTENSIONS_IMPORT.join(',')} />
          <p className="text-xs text-muted">.xlsx, .xls ou .csv — 5 Mo et 5 000 lignes au plus.</p>
        </div>

        {aide && apercu === null && <p className="rounded-[var(--radius-controle)] bg-accent-bg px-3 py-2 text-sm text-accent-d">{aide}</p>}

        {avecMiseAJour && (
        <label className="flex items-start gap-2 text-sm">
          <input
            type="checkbox"
            checked={miseAJour}
            onChange={(e) => {
              setMiseAJour(e.target.checked)
              setApercu(null)
              setAjustees({})
            }}
            className="mt-0.5"
          />
          <span>
            Mettre à jour les enregistrements déjà présents
            <span className="block text-xs text-muted">Sinon ils sont ignorés. Une cellule vide ne remplace jamais une valeur connue.</span>
          </span>
        </label>
        )}

        {apercu && type === 'engagements' && <CodesComptablesImport inconnus={codesInconnus(apercu.lignes)} onAssocies={reanalyser} />}

        {apercu && fichier && (
          <ApercuImport
            type={type}
            fichier={fichier}
            miseAJour={miseAJour}
            avecMiseAJour={avecMiseAJour}
            apercu={apercu}
            onErreur={setErreur}
            ajustees={ajustees}
            onAjuste={(ligne, texte) => setAjustees((actuelles) => ({ ...actuelles, [ligne]: texte }))}
          />
        )}
      </div>

      <div className="mt-5 flex flex-wrap justify-end gap-3 border-t border-border pt-4">
        <Bouton variante="secondaire" onClick={onFermer}>
          Annuler
        </Bouton>
        {apercu === null ? (
          <Bouton disabled={enCours || fichier === null} onClick={() => void analyser(false)}>
            {enCours ? 'Analyse…' : 'Analyser le fichier'}
          </Bouton>
        ) : nombreAjustees > 0 ? (
          // L'aperçu date d'avant les ajustements : on n'importe pas ce qu'on n'a pas relu.
          <Bouton disabled={enCours} onClick={() => void reanalyser()}>
            {enCours ? 'Analyse…' : `Réanalyser (${nombreAjustees} ajustement${nombreAjustees > 1 ? 's' : ''})`}
          </Bouton>
        ) : (
          <Bouton disabled={enCours || aImporter === 0} onClick={() => void analyser(true)}>
            {enCours ? 'Import…' : aImporter === 0 ? 'Aucune ligne à importer' : `Importer ${aImporter} ligne${aImporter > 1 ? 's' : ''}`}
          </Bouton>
        )}
      </div>
    </Modale>
  )
}

interface ApercuImportProps {
  type: TypeImport
  fichier: File
  miseAJour: boolean
  avecMiseAJour: boolean
  apercu: RapportImport
  onErreur: (message: string | null) => void
  ajustees: Record<number, string>
  onAjuste: (ligne: number, texte: string) => void
}

/** Le verdict ligne à ligne : les compteurs sont des filtres, et les erreurs s'exportent. */
function ApercuImport({ type, fichier, miseAJour, avecMiseAJour, apercu, onErreur, ajustees, onAjuste }: ApercuImportProps) {
  // Les deux droits que le serveur exige : importer, et corriger une écriture validée.
  const peutImporter = usePeut('budget.engagement.saisir')
  const peutCorriger = usePeut('budget.ecriture.corriger')
  const peutAjuster = peutImporter && peutCorriger
  const [filtres, setFiltres] = useState<FiltresLignesImport>(FILTRES_IMPORT_VIDES)
  const [page, setPage] = useState(1)
  const [exportEnCours, setExportEnCours] = useState(false)

  const causes = useMemo(() => causesDErreur(apercu.lignes), [apercu])
  const exercices = useMemo(
    () => [...new Set(apercu.lignes.flatMap((l) => (l.exercice === null ? [] : [l.exercice])))].sort((a, b) => a - b),
    [apercu],
  )
  const aRelire = useMemo(() => apercu.lignes.filter((l) => l.attention).length, [apercu])
  // Une cause ou un statut réglé disparaît de l'aperçu suivant : son filtre ne doit pas laisser un tableau vide derrière lui.
  const filtresUtiles: FiltresLignesImport = {
    ...filtres,
    cause: causes.some((c) => c.cause === filtres.cause) ? filtres.cause : null,
    statut: apercu.lignes.some((l) => l.statut === filtres.statut) ? filtres.statut : null,
  }
  const differes = useDeferredValue(filtresUtiles)
  const filtrees = filtrerLignesImport(apercu.lignes, differes)
  const totalPages = Math.max(1, Math.ceil(filtrees.length / TAILLE_PAGE))
  const pageCourante = Math.min(page, totalPages)

  function filtrer(changement: Partial<FiltresLignesImport>) {
    setFiltres({ ...filtresUtiles, ...changement })
    setPage(1)
  }

  function basculerStatut(statut: StatutLigneImport) {
    // La cause ne vaut que pour les erreurs : changer de statut la libère.
    filtrer({ statut: filtresUtiles.statut === statut ? null : statut, cause: null })
  }

  async function exporterErreurs() {
    onErreur(null)
    setExportEnCours(true)
    try {
      await telechargerErreursImport(type, fichier, miseAJour)
    } catch (e) {
      onErreur(e instanceof Error ? e.message : "L'export a échoué. Réessayez.")
    } finally {
      setExportEnCours(false)
    }
  }

  const { resume } = apercu
  const compteurs: { statut: StatutLigneImport; libelle: string; valeur: number; visible: boolean }[] = [
    { statut: 'creation', libelle: 'à créer', valeur: resume.creations, visible: true },
    // Sans la case « mettre à jour », une ligne peut l'être quand même : la dépense rattachée à un engagement déjà présent.
    { statut: 'mise_a_jour', libelle: 'à mettre à jour', valeur: resume.misesAJour, visible: avecMiseAJour || resume.misesAJour > 0 },
    { statut: 'existante', libelle: resume.existantes > 1 ? 'déjà présentes' : 'déjà présente', valeur: resume.existantes, visible: true },
    { statut: 'doublon', libelle: resume.doublons > 1 ? 'doublons' : 'doublon', valeur: resume.doublons, visible: true },
    { statut: 'neutralisee', libelle: resume.neutralisees > 1 ? 'neutralisées' : 'neutralisée', valeur: resume.neutralisees, visible: resume.neutralisees > 0 },
    { statut: 'ecartee', libelle: resume.ecartees > 1 ? 'écartées' : 'écartée', valeur: resume.ecartees, visible: resume.ecartees > 0 },
    { statut: 'erreur', libelle: resume.erreurs > 1 ? 'erreurs' : 'erreur', valeur: resume.erreurs, visible: true },
  ]
  const champ = 'rounded-[var(--radius-controle)] border border-border bg-surface px-2.5 py-1.5 text-sm'

  return (
    <section className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div role="group" aria-label="Filtrer par statut" className="flex flex-wrap gap-2 text-xs">
          {compteurs
            .filter((c) => c.visible)
            .map((c) => (
              <button
                key={c.statut}
                type="button"
                aria-pressed={filtresUtiles.statut === c.statut}
                disabled={c.valeur === 0}
                onClick={() => basculerStatut(c.statut)}
                className={`rounded-full px-2.5 py-1 font-semibold ring-current transition enabled:hover:ring-1 disabled:cursor-default ${STATUTS[c.statut].classe} ${
                  filtresUtiles.statut === c.statut ? 'ring-2' : ''
                }`}
              >
                <span className="chiffres">{c.valeur}</span> {c.libelle}
              </button>
            ))}
        </div>
        {resume.erreurs > 0 && (
          <Bouton variante="secondaire" icone={<IconeTelecharger />} disabled={exportEnCours} onClick={() => void exporterErreurs()}>
            {exportEnCours ? 'Export…' : 'Exporter les erreurs'}
          </Bouton>
        )}
      </div>

      <div className="flex flex-wrap items-center gap-2 text-sm">
        <input
          type="search"
          aria-label="Rechercher dans l'aperçu"
          placeholder="N° de ligne, libellé, objet, code…"
          value={filtresUtiles.recherche}
          onChange={(e) => filtrer({ recherche: e.target.value })}
          className={`${champ} min-w-56 flex-1`}
        />
        {causes.length > 1 && (
          <select
            aria-label="Cause de l'erreur"
            value={filtresUtiles.cause ?? ''}
            onChange={(e) => {
              const cause = (e.target.value || null) as CauseErreurImport | null
              filtrer({ cause, statut: cause === null ? filtresUtiles.statut : 'erreur' })
            }}
            className={champ}
          >
            <option value="">Toutes les causes</option>
            {causes.map((c) => (
              <option key={c.cause} value={c.cause}>
                {CAUSES[c.cause]} ({c.nombre})
              </option>
            ))}
          </select>
        )}
        {exercices.length > 1 && (
          <select
            aria-label="Exercice"
            value={filtresUtiles.exercice ?? ''}
            onChange={(e) => filtrer({ exercice: e.target.value === '' ? null : Number(e.target.value) })}
            className={`chiffres ${champ}`}
          >
            <option value="">Tous les exercices</option>
            {exercices.map((annee) => (
              <option key={annee} value={annee}>
                {annee}
              </option>
            ))}
          </select>
        )}
        {(aRelire > 0 || filtresUtiles.attention) && (
          <label className="flex items-center gap-2">
            <input type="checkbox" checked={filtresUtiles.attention} onChange={(e) => filtrer({ attention: e.target.checked })} />
            <span>
              Avec avertissement <span className="chiffres text-muted">({aRelire})</span>
            </span>
          </label>
        )}
      </div>

      <p className="text-xs text-muted">
        {apercu.fichier.format.toUpperCase()}
        {apercu.fichier.encodage && ` · encodage ${apercu.fichier.encodage}`}
        {apercu.fichier.colonnesIgnorees.length > 0 && ` · colonnes ignorées : ${apercu.fichier.colonnesIgnorees.join(', ')}`}
        {' · '}
        <span className="chiffres">{filtrees.length}</span> ligne{filtrees.length > 1 ? 's' : ''} affichée{filtrees.length > 1 ? 's' : ''} sur{' '}
        <span className="chiffres">{resume.lignes}</span>. Les filtres ne changent pas ce qui sera importé.
      </p>

      <div className="rounded-[var(--radius-controle)] border border-border">
        <div className="max-h-96 overflow-auto">
          <table className="w-full text-sm">
            <thead className="sticky top-0 bg-surface">
              <tr className="border-b border-border text-left text-muted">
                <th className="px-3 py-2 text-right font-normal">Ligne</th>
                <th className="px-3 py-2 font-normal">Enregistrement</th>
                <th className="px-3 py-2 font-normal">Statut</th>
                <th className="px-3 py-2 font-normal">Détail</th>
              </tr>
            </thead>
            <tbody>
              {filtrees.length === 0 && (
                <tr>
                  <td colSpan={4} className="px-3 py-6 text-center text-muted">
                    Aucune ligne ne correspond à ces filtres.
                  </td>
                </tr>
              )}
              {trancherPage(filtrees, pageCourante, TAILLE_PAGE).map((l) => (
                <tr key={l.ligne} className="border-b border-border align-top last:border-0">
                  <td className="chiffres px-3 py-2 text-right text-muted">{l.ligne}</td>
                  <td className="px-3 py-2">
                    {l.libelle}
                    {l.objet !== null && <span className="block text-xs text-muted">{l.objet}</span>}
                  </td>
                  <td className="px-3 py-2">
                    <span className={`whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold ${STATUTS[l.statut].classe}`}>
                      {STATUTS[l.statut].libelle}
                    </span>
                  </td>
                  <td className="px-3 py-2 text-xs text-muted">
                    {l.messages.length > 0 && (
                      <ul className="flex flex-col gap-0.5">
                        {l.messages.map((m) => (
                          <li key={m}>{m}</li>
                        ))}
                      </ul>
                    )}
                    {l.ajustement !== null && ajustees[l.ajustement.ligne] !== undefined ? (
                      <p className="mt-1 font-semibold text-accent">{ajustees[l.ajustement.ligne]} Réanalysez pour voir le résultat.</p>
                    ) : (
                      peutAjuster && l.ajustement !== null && <AjusterLigneImport verdict={l} ajustement={l.ajustement} onAjuste={onAjuste} />
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination page={pageCourante} totalPages={totalPages} total={filtrees.length} taille={TAILLE_PAGE} onChangerPage={setPage} />
      </div>
    </section>
  )
}
