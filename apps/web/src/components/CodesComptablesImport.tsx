import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { associerCodeComptable, codesComptablesQueryOptions, type LignePtba } from '@/lib/codes-comptables'
import { useConfirmer } from '@/lib/confirmation'
import { formaterFcfa } from '@/lib/format'
import type { CodeInconnu } from '@/lib/imports'
import { queryClient } from '@/lib/query-client'
import { usePeut } from '@/lib/use-permissions'
import { Bouton } from './Bouton'
import { ComboboxSimple } from './ComboboxSimple'

interface CodesComptablesImportProps {
  inconnus: CodeInconnu[]
  /** Après enregistrement : relancer l'analyse du même fichier. */
  onAssocies: () => Promise<void> | void
}

/**
 * Associer à une ligne du PTBA les codes comptables que SISEP ne connaît pas
 * — une fois par code, pour toutes ses lignes et pour les imports suivants.
 * Aucune ligne n'est proposée d'office : un libellé ressemblant n'est pas un
 * rattachement. Le choix est réservé au RSE ; les autres voient pourquoi leurs
 * lignes attendent.
 */
export function CodesComptablesImport({ inconnus, onAssocies }: CodesComptablesImportProps) {
  const peutAssocier = usePeut('budget.code_comptable.associer')
  const confirmer = useConfirmer()
  const { data, isError } = useQuery(codesComptablesQueryOptions())
  const [choix, setChoix] = useState<Record<string, string>>({})
  const [enModification, setEnModification] = useState<string | null>(null)
  const [enCours, setEnCours] = useState(false)
  const [erreur, setErreur] = useState<string | null>(null)

  const lignes = data?.lignes ?? []
  const options = lignes.map((l) => ({ value: l.uuid, label: l.libelle }))
  const associes = data?.donnees ?? []
  const aEnregistrer = inconnus.filter((c) => choix[c.code] !== undefined)

  async function enregistrer(associations: { code: string; libelle: string | null; ligne: LignePtba }[]) {
    setErreur(null)
    setEnCours(true)
    try {
      for (const { code, libelle, ligne } of associations) {
        await associerCodeComptable(code, ligne, libelle)
      }
      setChoix({})
      setEnModification(null)
      await onAssocies()
    } catch (e) {
      setErreur(e instanceof Error ? e.message : "L'association a échoué. Réessayez.")
    } finally {
      // Même après un échec en cours de route : les premiers codes ont pu être enregistrés.
      await queryClient.invalidateQueries({ queryKey: codesComptablesQueryOptions().queryKey })
      await queryClient.invalidateQueries({ queryKey: ['journal', 'budget'] })
      setEnCours(false)
    }
  }

  function enregistrerNouveaux() {
    const associations = aEnregistrer.flatMap((c) => {
      const ligne = lignes.find((l) => l.uuid === choix[c.code])

      return ligne ? [{ code: c.code, libelle: c.libelle, ligne }] : []
    })
    void enregistrer(associations)
  }

  async function changer(code: string, uuid: string) {
    const ligne = lignes.find((l) => l.uuid === uuid)
    if (!ligne) return
    const confirme = await confirmer({
      titre: `Changer la ligne du code ${code}`,
      message: `Les prochains imports rattacheront ce code à « ${ligne.libelle} ». Les écritures déjà importées restent sur l'ancienne ligne : annulez-les avant de réimporter le même fichier, sinon elles y seraient en double.`,
      action: 'Changer',
    })
    if (confirme) await enregistrer([{ code, libelle: null, ligne }])
  }

  if (inconnus.length === 0 && associes.length === 0) return null

  return (
    <section aria-label="Codes comptables" className="flex flex-col gap-3 rounded-[var(--radius-controle)] border border-border p-4 text-sm">
      {inconnus.length > 0 && (
        <>
          <div>
            <h3 className="font-semibold">
              {inconnus.length > 1 ? `${inconnus.length} codes comptables à associer` : 'Un code comptable à associer'}
            </h3>
            <p className="text-xs text-muted">
              {peutAssocier
                ? 'Choisissez la ligne du PTBA de chaque code : le choix vaut pour toutes ses lignes, et pour les imports suivants.'
                : "Seul le responsable suivi-évaluation associe un code à une ligne du PTBA. Vous pouvez importer le reste : ces lignes s'ajouteront en relançant le fichier."}
            </p>
          </div>

          <ul className="flex flex-col divide-y divide-border">
            {inconnus.map((c) => (
              <li key={c.code} className="grid items-center gap-x-4 gap-y-2 py-2 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <div className="min-w-0">
                  <p>
                    <span className="chiffres font-semibold">{c.code}</span> {c.libelle}
                  </p>
                  <p className="chiffres text-xs text-muted">
                    {c.nombre} ligne{c.nombre > 1 ? 's' : ''} · {formaterFcfa(c.montant)}
                  </p>
                </div>
                {peutAssocier && (
                  <ComboboxSimple
                    id={`code-${c.code}`}
                    options={options}
                    valeur={choix[c.code] ?? ''}
                    onChange={(uuid) => setChoix((actuel) => ({ ...actuel, [c.code]: uuid }))}
                    placeholder="Choisir la ligne du PTBA"
                    disabled={enCours || data === undefined}
                  />
                )}
              </li>
            ))}
          </ul>

          {peutAssocier && (
            <div className="flex justify-end">
              <Bouton disabled={enCours || aEnregistrer.length === 0} onClick={enregistrerNouveaux}>
                {enCours
                  ? 'Enregistrement…'
                  : aEnregistrer.length > 1
                    ? `Associer ${aEnregistrer.length} codes et réanalyser`
                    : 'Associer et réanalyser'}
              </Bouton>
            </div>
          )}
        </>
      )}

      {isError && <p className="text-bad">Impossible de charger les lignes du PTBA. Fermez la fenêtre et réessayez.</p>}
      {erreur !== null && (
        <p role="alert" className="text-bad">
          {erreur}
        </p>
      )}

      {associes.length > 0 && (
        <details>
          <summary className="cursor-pointer text-muted">
            {associes.length > 1 ? `${associes.length} codes déjà associés` : 'Un code déjà associé'}
          </summary>
          <ul className="mt-2 flex flex-col divide-y divide-border">
            {associes.map((a) => (
              <li key={a.code} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-2">
                <div className="min-w-0 flex-1">
                  <p>
                    <span className="chiffres font-semibold">{a.code}</span> {a.libelleComptable}
                  </p>
                  {enModification === a.code ? (
                    <div className="mt-1">
                      <ComboboxSimple
                        options={options}
                        valeur={a.ligne.uuid}
                        onChange={(uuid) => uuid !== a.ligne.uuid && void changer(a.code, uuid)}
                        placeholder="Choisir la ligne du PTBA"
                        disabled={enCours}
                      />
                    </div>
                  ) : (
                    <p className="text-xs text-muted">
                      → {a.ligne.libelle} · par {a.associePar}
                    </p>
                  )}
                </div>
                {peutAssocier && (
                  <Bouton
                    variante="discret"
                    taille="mini"
                    disabled={enCours}
                    onClick={() => setEnModification(enModification === a.code ? null : a.code)}
                  >
                    {enModification === a.code ? 'Garder' : 'Changer'}
                  </Bouton>
                )}
              </li>
            ))}
          </ul>
        </details>
      )}
    </section>
  )
}
