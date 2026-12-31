import { useState, type FormEvent, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import {
  ajusterLigne,
  deduireLigne,
  effetDeduction,
  engagementsDeductibles,
  rapprocherLigne,
  type ActionAjustement,
  type AjustementsPossibles,
} from '@/lib/ajustements-import'
import { NATURES_ENGAGEMENT } from '@/lib/budget'
import { codesComptablesQueryOptions } from '@/lib/codes-comptables'
import { formaterDate, formaterFcfa } from '@/lib/format'
import type { LigneRapportImport } from '@/lib/imports'
import { queryClient } from '@/lib/query-client'
import { Bouton } from './Bouton'
import { ComboboxSimple } from './ComboboxSimple'
import { Modale } from './Modale'

const CHAMP = 'rounded-[var(--radius-controle)] border border-border bg-surface px-3 py-2'

interface AjusterLigneImportProps {
  verdict: LigneRapportImport
  ajustement: AjustementsPossibles
  /** La décision est enregistrée ; l'aperçu, lui, date d'avant. */
  onAjuste: (ligne: number, texte: string) => void
}

/**
 * Les décisions possibles sur une ligne de l'aperçu. Les plus simples (écarter,
 * séparer, revenir au fichier) se font en un clic : elles ne touchent aucune
 * écriture et se défont de la même façon. Les autres demandent une précision.
 */
export function AjusterLigneImport({ verdict, ajustement, onAjuste }: AjusterLigneImportProps) {
  const [ouverte, setOuverte] = useState<ActionAjustement | null>(null)
  const [enCours, setEnCours] = useState(false)
  const [erreur, setErreur] = useState<string | null>(null)

  const libelles: Record<ActionAjustement, string> = {
    ecarter: 'Écarter la ligne',
    separer: 'Séparer la paire',
    apparier: verdict.statut === 'neutralisee' ? 'Choisir une autre ligne' : 'Rapprocher d’une ligne',
    modifier: 'Corriger la ligne',
    deduire: 'Déduire d’un engagement',
    retire: 'Revenir au fichier',
  }

  async function decider(action: ActionAjustement) {
    if (action === 'apparier' || action === 'modifier' || action === 'deduire') {
      setOuverte(action)

      return
    }
    setErreur(null)
    setEnCours(true)
    try {
      onAjuste(ajustement.ligne, (await ajusterLigne(ajustement, action)).resume)
    } catch (e) {
      setErreur(message(e))
    } finally {
      setEnCours(false)
    }
  }

  const fenetre = { ajustement, onFermer: () => setOuverte(null), onAjuste: (texte: string) => onAjuste(ajustement.ligne, texte) }

  return (
    <div className="mt-1 flex flex-wrap items-center gap-1">
      {ajustement.actions.map((action) => (
        <Bouton key={action} variante="secondaire" taille="mini" disabled={enCours} onClick={() => void decider(action)}>
          {libelles[action]}
        </Bouton>
      ))}
      {erreur !== null && (
        <p role="alert" className="w-full text-bad">
          {erreur}
        </p>
      )}
      {ouverte === 'apparier' && <RapprocherModale {...fenetre} />}
      {ouverte === 'modifier' && <CorrigerModale {...fenetre} />}
      {ouverte === 'deduire' && <DeduireModale {...fenetre} />}
    </div>
  )
}

const message = (e: unknown) => (e instanceof Error ? e.message : 'Une erreur est survenue. Réessayez.')

interface FenetreProps {
  ajustement: AjustementsPossibles
  onFermer: () => void
  onAjuste: (texte: string) => void
}

interface FormulaireProps {
  titre: string
  introduction: ReactNode
  action: string
  /** Faux tant que la saisie est incomplète. */
  pret: boolean
  onFermer: () => void
  onValider: () => Promise<void>
  children: ReactNode
}

function Formulaire({ titre, introduction, action, pret, onFermer, onValider, children }: FormulaireProps) {
  const [enCours, setEnCours] = useState(false)
  const [erreur, setErreur] = useState<string | null>(null)

  async function soumettre(e: FormEvent) {
    e.preventDefault()
    setErreur(null)
    setEnCours(true)
    try {
      await onValider()
    } catch (err) {
      setErreur(message(err))
      setEnCours(false)
    }
  }

  return (
    <Modale titre={titre} taille="large" onFermer={onFermer}>
      <form onSubmit={(e) => void soumettre(e)} noValidate className="flex flex-col gap-4 text-sm">
        <div className="text-muted">{introduction}</div>
        {children}
        {erreur !== null && (
          <div role="alert" className="rounded-[var(--radius-controle)] bg-bad-bg px-4 py-3 text-bad">
            {erreur}
          </div>
        )}
        <div className="flex justify-end gap-3 border-t border-border pt-4">
          <Bouton variante="secondaire" onClick={onFermer}>
            Annuler
          </Bouton>
          <Bouton type="submit" disabled={enCours || !pret}>
            {enCours ? 'Enregistrement…' : action}
          </Bouton>
        </div>
      </form>
    </Modale>
  )
}

const objetDe = ({ identite }: AjustementsPossibles) => identite.objet || identite.ligne

function RapprocherModale({ ajustement, onFermer, onAjuste }: FenetreProps) {
  const [choix, setChoix] = useState('')
  const options = ajustement.candidates.map((c) => ({
    value: String(c.ligne),
    label: `Ligne ${c.ligne} · ${dateLisible(c.identite.date)} · ${c.identite.objet || 'sans objet'}`,
  }))

  return (
    <Formulaire
      titre={`Ligne ${ajustement.ligne} : choisir la ligne qu’elle annule`}
      introduction={
        <p>
          « {objetDe(ajustement)} ». Les lignes proposées ont le même code, le même exercice et le même montant. Celle que vous choisissez ne sera pas
          importée ; si une autre lui était rapprochée jusqu’ici, elle le redevient.
        </p>
      }
      action="Rapprocher"
      pret={choix !== ''}
      onFermer={onFermer}
      onValider={async () => {
        const positive = ajustement.candidates.find((c) => String(c.ligne) === choix)
        if (positive) onAjuste((await rapprocherLigne(ajustement, positive)).resume)
      }}
    >
      <div className="flex flex-col gap-1">
        <label htmlFor="ligne-annulee">Ligne annulée</label>
        <ComboboxSimple id="ligne-annulee" options={options} valeur={choix} onChange={setChoix} placeholder="Choisir une ligne du fichier" />
      </div>
    </Formulaire>
  )
}

function CorrigerModale({ ajustement, onFermer, onAjuste }: FenetreProps) {
  const { data } = useQuery(codesComptablesQueryOptions())
  const [valeurs, setValeurs] = useState({
    ligne: ajustement.corrections?.ligne ?? '',
    nature: ajustement.corrections?.nature ?? '',
    date: ajustement.corrections?.date ?? '',
    observations: ajustement.corrections?.observations ?? '',
  })
  const lignes = data?.lignes ?? []
  const poser = (champ: Partial<typeof valeurs>) => setValeurs((actuelles) => ({ ...actuelles, ...champ }))
  const { identite } = ajustement

  return (
    <Formulaire
      titre={`Corriger la ligne ${ajustement.ligne}`}
      introduction={<p>Remplissez seulement ce qui est à corriger : le reste garde la valeur du fichier. Le montant ne se corrige pas ici.</p>}
      action="Corriger"
      pret={Object.values(valeurs).some((v) => v.trim() !== '')}
      onFermer={onFermer}
      onValider={async () => {
        const ligne = lignes.find((l) => l.uuid === valeurs.ligne)
        const { resume } = await ajusterLigne(ajustement, 'modifier', {
          nature: valeurs.nature || null,
          date: valeurs.date || null,
          observations: valeurs.observations.trim() || null,
          ...(ligne && { [ligne.type === 'activite' ? 'activite' : 'sousActivite']: ligne.uuid }),
        })
        onAjuste(resume)
      }}
    >
      <div className="flex flex-col gap-1">
        <label htmlFor="correction-ligne">Ligne du PTBA</label>
        <ComboboxSimple
          id="correction-ligne"
          options={lignes.map((l) => ({ value: l.uuid, label: l.libelle }))}
          valeur={valeurs.ligne}
          onChange={(ligne) => poser({ ligne })}
          placeholder={[identite.code, identite.ligne].filter(Boolean).join(' · ') || 'Choisir une ligne'}
          disabled={data === undefined}
        />
      </div>
      <div className="grid gap-4 sm:grid-cols-2">
        <div className="flex flex-col gap-1">
          <label htmlFor="correction-nature">Nature</label>
          <select id="correction-nature" value={valeurs.nature} onChange={(e) => poser({ nature: e.target.value })} className={CHAMP}>
            <option value="">{identite.nature ? `Celle du fichier (${identite.nature})` : '— Choisir —'}</option>
            {NATURES_ENGAGEMENT.map((n) => (
              <option key={n.valeur} value={n.valeur}>
                {n.libelle}
              </option>
            ))}
          </select>
        </div>
        <div className="flex flex-col gap-1">
          <label htmlFor="correction-date">Date d’engagement</label>
          <input id="correction-date" type="date" value={valeurs.date} onChange={(e) => poser({ date: e.target.value })} className={`chiffres ${CHAMP}`} />
          <p className="text-xs text-muted">Dans le fichier : {dateLisible(identite.date)}</p>
        </div>
      </div>
      <div className="flex flex-col gap-1">
        <label htmlFor="correction-objet">Objet</label>
        <textarea
          id="correction-objet"
          rows={2}
          maxLength={2000}
          value={valeurs.observations}
          placeholder={identite.objet}
          onChange={(e) => poser({ observations: e.target.value })}
          className={CHAMP}
        />
      </div>
    </Formulaire>
  )
}

function DeduireModale({ ajustement, onFermer, onAjuste }: FenetreProps) {
  const { data, error, isFetching } = useQuery({
    queryKey: ['budget', 'engagements-deductibles', ajustement.identite, ajustement.rang],
    queryFn: () => engagementsDeductibles(ajustement),
    // Des soldes : jamais ceux d'une ouverture précédente.
    gcTime: 0,
    retry: false,
  })
  const [choix, setChoix] = useState('')
  const [paye, setPaye] = useState('')
  const [motif, setMotif] = useState('')

  const engagement = data?.donnees.find((e) => e.uuid === choix)
  const effet = engagement && data ? effetDeduction(engagement, data.deduction) : null
  const payeValide = effet !== null && (!effet.paiementAPreciser || (/^\d+$/.test(paye) && Number(paye) > 0 && Number(paye) <= effet.apres))

  return (
    <Formulaire
      titre={`Déduire la ligne ${ajustement.ligne} d’un engagement`}
      introduction={
        <p>
          « {objetDe(ajustement)} »
          {data && (
            <>
              {' '}
              : <span className="chiffres font-semibold text-text">{formaterFcfa(data.deduction)}</span> à déduire sur « {data.ligne} »,{' '}
              <span className="chiffres">{data.exercice}</span>.
            </>
          )}
        </p>
      }
      action="Déduire"
      pret={effet !== null && !effet.bloque && payeValide && motif.trim() !== ''}
      onFermer={onFermer}
      onValider={async () => {
        if (!engagement || !effet) return
        await deduireLigne(ajustement, { engagement: engagement.uuid, motif: motif.trim(), montantPaye: effet.paiementAPreciser ? Number(paye) : null })
        onAjuste(
          effet.apres === 0
            ? 'Engagement annulé en totalité.'
            : `Engagement ramené de ${formaterFcfa(engagement.montant)} à ${formaterFcfa(effet.apres)}.`,
        )
        // Contrairement aux autres ajustements, celui-ci change déjà le budget.
        await queryClient.invalidateQueries({ queryKey: ['budget'], predicate: ({ queryKey }) => queryKey[1] !== 'engagements-deductibles' })
        await queryClient.invalidateQueries({ queryKey: ['activite'] })
      }}
    >
      {error !== null && <p className="text-bad">{message(error)}</p>}
      {data?.donnees.length === 0 && (
        <p className="rounded-[var(--radius-controle)] bg-nested px-4 py-3">
          Aucun engagement enregistré sur cette ligne et cet exercice n’atteint ce montant. S’il figure dans ce fichier, importez d’abord le fichier : la
          déduction se fera ensuite.
        </p>
      )}
      {(isFetching || (data && data.donnees.length > 0)) && (
        <div className="flex flex-col gap-1">
          <label htmlFor="engagement-deduit">Engagement concerné</label>
          <ComboboxSimple
            id="engagement-deduit"
            options={(data?.donnees ?? []).map((e) => ({
              value: e.uuid,
              label: `${formaterFcfa(e.montant)} · ${dateLisible(e.date)} · ${e.objet ?? e.reference ?? 'sans objet'}`,
            }))}
            valeur={choix}
            onChange={(uuid) => {
              setChoix(uuid)
              setPaye('')
            }}
            placeholder={isFetching ? 'Chargement…' : 'Choisir un engagement (l’objet le plus proche d’abord)'}
            disabled={isFetching}
          />
        </div>
      )}

      {engagement && effet && (
        <>
          <dl className="grid grid-cols-[1fr_auto_auto] gap-x-6 gap-y-1 rounded-[var(--radius-controle)] bg-nested px-4 py-3">
            <dt />
            <dd className="text-right text-xs text-muted">Aujourd’hui</dd>
            <dd className="text-right text-xs text-muted">Après</dd>
            <dt>Engagement</dt>
            <dd className="chiffres text-right">{formaterFcfa(engagement.montant)}</dd>
            <dd className="chiffres text-right font-semibold">{effet.apres === 0 ? 'annulé' : formaterFcfa(effet.apres)}</dd>
            <dt>Payé</dt>
            <dd className="chiffres text-right">{formaterFcfa(engagement.paye)}</dd>
            <dd className="chiffres text-right font-semibold">
              {effet.apres === 0
                ? engagement.paiements > 0
                  ? 'annulé'
                  : '—'
                : effet.paiementAPreciser || effet.bloque
                  ? payeValide
                    ? formaterFcfa(Number(paye))
                    : 'à préciser'
                  : formaterFcfa(engagement.paye)}
            </dd>
          </dl>

          {effet.bloque && (
            <p className="text-bad">
              Les {engagement.paiements} paiements de cet engagement dépasseraient son nouveau montant. Corrigez-les d’abord dans SISEP, puis revenez ici.
            </p>
          )}
          {effet.paiementAPreciser && (
            <div className="flex flex-col gap-1">
              <label htmlFor="montant-paye">Montant réellement payé (FCFA)</label>
              <input
                id="montant-paye"
                inputMode="numeric"
                value={paye}
                onChange={(e) => setPaye(e.target.value.replace(/\s/g, ''))}
                className={`chiffres text-right ${CHAMP}`}
              />
              <p className={`text-xs ${paye !== '' && !payeValide ? 'text-bad' : 'text-muted'}`}>
                Le paiement enregistré dépasse l’engagement réduit : indiquez ce qui a été payé une fois la somme retenue ou rendue, au plus{' '}
                <span className="chiffres">{formaterFcfa(effet.apres)}</span>.
              </p>
            </div>
          )}

          <div className="flex flex-col gap-1">
            <label htmlFor="motif-deduction">Motif</label>
            <textarea id="motif-deduction" rows={2} maxLength={1000} value={motif} onChange={(e) => setMotif(e.target.value)} className={CHAMP} />
          </div>
          <p className="text-xs text-muted">
            La déduction est immédiate, sans attendre l’import. {effet.apres === 0 ? 'L’engagement est annulé' : 'L’engagement actuel est annulé, puis ressaisi au nouveau montant'}{' '}
            : l’ancien reste visible avec ce motif, et le journal en garde la trace.
          </p>
        </>
      )}
    </Formulaire>
  )
}

/** Date du fichier : lue, elle est en AAAA-MM-JJ ; illisible, elle est rendue telle quelle. */
function dateLisible(date: string): string {
  if (date === '') return 'sans date'

  return /^\d{4}-\d{2}-\d{2}$/.test(date) ? formaterDate(date) : date
}
