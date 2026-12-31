import { formaterFcfa, formaterTaux } from '@/lib/format'
import { partsExecution } from '@/lib/execution-budgetaire'

/**
 * Ce que la ligne sous la barre dit des montants.
 *
 * `aucune` : rien que le dépensé — pour l'arbre d'exécution, qui porte sa
 * propre légende au-dessus et ne dispose que de 220 px de large.
 * `engage` : ajoute le total engagé, de sorte que le bleu de la barre soit
 * rattaché à un chiffre.
 * `complete` : décompose la barre segment par segment, avec les pastilles de
 * couleur. Les trois montants font le notifié.
 */
export type LegendeBarre = 'aucune' | 'engage' | 'complete'

interface BarreExecutionProps {
  notifie: number | null
  engage: number | null
  depense: number | null
  /** Rythme attendu (0-1) à ce jour dans l'exercice — repère vertical optionnel (§ 9.4). */
  rythmeAttendu?: number | null
  legende?: LegendeBarre
}

/**
 * Barre superposée dépensé / engagé non décaissé / disponible, sur le
 * montant notifié, avec le repère du rythme attendu — § 9.4 du brief.
 *
 * La barre montre l'engagé, les chiffres ne parlaient que du dépensé : une
 * barre bleue aux trois quarts surmontée de « Dépensé 0 FCFA · 0 % exécuté »
 * laissait croire à une incohérence. Le bleu porte donc son montant, et là
 * où il y a la place, chaque segment porte le sien (demande de l'UGP du
 * 30/12/2026).
 */
export function BarreExecution({ notifie, engage, depense, rythmeAttendu, legende = 'engage' }: BarreExecutionProps) {
  if (notifie === null || notifie === 0) {
    return (
      <span className="chiffres text-muted" title="Aucun montant notifié sur cet exercice : il n'y a pas d'exécution à rapporter.">
        —
      </span>
    )
  }

  const { partDepense, partEngageNonDepense, disponible, engageNonDecaisse, tauxExecution, resume } = partsExecution(
    notifie,
    engage,
    depense,
    rythmeAttendu,
  )
  const depenseReel = depense ?? 0
  const engageReel = engage ?? 0

  return (
    <div className="flex flex-col gap-1">
      <div className="relative h-2 w-full overflow-hidden rounded-[var(--radius-barre)] bg-track" role="img" aria-label={resume} title={resume}>
        <div className="absolute inset-y-0 left-0 bg-accent" style={{ width: `${partDepense}%` }} />
        <div className="absolute inset-y-0 bg-accent-clair" style={{ left: `${partDepense}%`, width: `${partEngageNonDepense}%` }} />
        {rythmeAttendu !== null && rythmeAttendu !== undefined && (
          <div className="absolute inset-y-0 w-px bg-bad" style={{ left: `${Math.min(100, rythmeAttendu * 100)}%` }} />
        )}
      </div>
      <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 text-xs text-muted">
        {legende === 'complete' ? (
          <span className="flex flex-wrap items-baseline gap-x-3 gap-y-0.5">
            <Pastille couleur="bg-accent" libelle="Dépensé" montant={depenseReel} />
            <Pastille couleur="bg-accent-clair" libelle="Engagé non décaissé" montant={engageNonDecaisse} />
            <Pastille couleur="bg-track" libelle="Disponible" montant={disponible} />
          </span>
        ) : (
          <span className="truncate" title={`Dépensé ${formaterFcfa(depenseReel)} · disponible ${formaterFcfa(disponible)}`}>
            Dépensé <span className="chiffres">{formaterFcfa(depenseReel)}</span>
            {legende === 'engage' && engageReel > depenseReel && (
              <>
                {' · engagé '}
                <span className="chiffres">{formaterFcfa(engageReel)}</span>
              </>
            )}
          </span>
        )}
        <span className="shrink-0" title="Taux d'exécution : dépensé ÷ notifié">
          <span className="chiffres">{formaterTaux(tauxExecution)}</span> exécuté
        </span>
      </div>
    </div>
  )
}

function Pastille({ couleur, libelle, montant }: { couleur: string; libelle: string; montant: number }) {
  return (
    <span className="flex items-baseline gap-1.5">
      <span className={`inline-block h-2 w-2 shrink-0 translate-y-[-1px] rounded-sm ${couleur}`} aria-hidden="true" />
      {libelle} <span className="chiffres">{formaterFcfa(montant)}</span>
    </span>
  )
}
