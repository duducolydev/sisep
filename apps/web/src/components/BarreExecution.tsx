import { formaterFcfa, formaterTaux } from '@/lib/format'
import { partsExecution } from '@/lib/execution-budgetaire'

interface BarreExecutionProps {
  notifie: number | null
  engage: number | null
  depense: number | null
  /** Rythme attendu (0-1) à ce jour dans l'exercice — repère vertical optionnel (§ 9.4). */
  rythmeAttendu?: number | null
}

/**
 * Barre superposée dépensé / engagé non décaissé / disponible, sur le
 * montant notifié, avec le repère du rythme attendu — § 9.4 du brief.
 *
 * Les deux chiffres sous la barre sont nommés. Non nommés, ils se lisaient
 * comme le budget de la ligne : une barre à moitié bleue surmontant
 * « 0 FCFA · 0 % » laisse croire que la ligne n'a rien, là où elle n'a
 * simplement rien *décaissé* — le bleu étant de l'engagé. Le taux
 * d'exécution rapporte le dépensé au notifié, pas l'engagé : c'est la
 * définition retenue partout dans SISEP, et elle mérite d'être écrite.
 *
 * L'infobulle donne les cinq grandeurs d'un coup, pour qui veut le détail
 * sans quitter l'arbre.
 */
export function BarreExecution({ notifie, engage, depense, rythmeAttendu }: BarreExecutionProps) {
  if (notifie === null || notifie === 0) {
    return (
      <span className="chiffres text-muted" title="Aucun montant notifié sur cet exercice : il n'y a pas d'exécution à rapporter.">
        —
      </span>
    )
  }

  const { partDepense, partEngageNonDepense, disponible, tauxExecution, resume } = partsExecution(
    notifie,
    engage,
    depense,
    rythmeAttendu,
  )

  return (
    <div className="flex flex-col gap-1">
      <div className="relative h-2 w-full overflow-hidden rounded-[var(--radius-barre)] bg-track" role="img" aria-label={resume} title={resume}>
        <div className="absolute inset-y-0 left-0 bg-accent" style={{ width: `${partDepense}%` }} />
        <div className="absolute inset-y-0 bg-accent-clair" style={{ left: `${partDepense}%`, width: `${partEngageNonDepense}%` }} />
        {rythmeAttendu !== null && rythmeAttendu !== undefined && (
          <div className="absolute inset-y-0 w-px bg-bad" style={{ left: `${Math.min(100, rythmeAttendu * 100)}%` }} />
        )}
      </div>
      <div className="flex flex-wrap justify-between gap-x-2 text-xs text-muted">
        <span className="truncate" title={`Dépensé ${formaterFcfa(depense ?? 0)} · disponible ${formaterFcfa(disponible)}`}>
          Dépensé <span className="chiffres">{formaterFcfa(depense ?? 0)}</span>
        </span>
        <span className="shrink-0" title="Taux d'exécution : dépensé ÷ notifié">
          <span className="chiffres">{formaterTaux(tauxExecution)}</span> exécuté
        </span>
      </div>
    </div>
  )
}
