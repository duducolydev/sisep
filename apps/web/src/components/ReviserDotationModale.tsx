import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Modale } from './Modale'
import { reviserDotation, type Dotation } from '@/lib/budget'
import { ApiError } from '@/lib/api-client'
import { formaterFcfa } from '@/lib/format'
import { queryClient } from '@/lib/query-client'

const schema = z.object({
  montant: z.coerce.number().int('Le montant est un nombre entier de FCFA.').nonnegative('Le montant ne peut pas être négatif.'),
  motif: z.string().trim().min(1, 'Le motif de la révision est requis.').max(1000, 'Le motif tient en 1000 caractères au plus.'),
  montantValideCopil: z.coerce.number().int().nonnegative().optional().or(z.literal('')),
  q1: z.coerce.number().int().nonnegative().optional().or(z.literal('')),
  q2: z.coerce.number().int().nonnegative().optional().or(z.literal('')),
  q3: z.coerce.number().int().nonnegative().optional().or(z.literal('')),
  q4: z.coerce.number().int().nonnegative().optional().or(z.literal('')),
})

type FormEntree = z.input<typeof schema>
type FormValues = z.output<typeof schema>

const TRIMESTRES = ['q1', 'q2', 'q3', 'q4'] as const

interface ReviserDotationModaleProps {
  dotation: Dotation
  activiteUuid: string
  onFermer: () => void
}

/** Révision du montant notifié : le motif est obligatoire, le serveur refuse de descendre sous le déjà engagé. */
export function ReviserDotationModale({ dotation, activiteUuid, onFermer }: ReviserDotationModaleProps) {
  const [erreur, setErreur] = useState<string | null>(null)

  const {
    register,
    handleSubmit,
    watch,
    formState: { errors, isSubmitting },
  } = useForm<FormEntree, unknown, FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      montant: dotation.montant,
      motif: '',
      montantValideCopil: dotation.montantValideCopil ?? '',
      q1: dotation.q1 ?? '',
      q2: dotation.q2 ?? '',
      q3: dotation.q3 ?? '',
      q4: dotation.q4 ?? '',
    },
  })

  // Grandeurs dérivées, jamais stockées : la somme des trimestres et son
  // écart au montant notifié se recalculent à chaque frappe. L'écart
  // n'empêche pas de réviser — le PTBA lui-même ne boucle pas toujours —
  // mais il se voit.
  const saisis = watch(TRIMESTRES)
  const nombre = (v: unknown) => (v === '' || v === undefined || v === null ? 0 : Number(v))
  const repartiti = saisis.reduce<number>((total, v) => total + nombre(v), 0)
  const montantSaisi = nombre(watch('montant'))
  const ecart = repartiti - montantSaisi
  const repartitionRenseignee = saisis.some((v) => v !== '' && v !== undefined && v !== null)

  async function onSubmit(valeurs: FormValues) {
    setErreur(null)
    const trimestre = (v: number | '' | undefined) => (v === '' || v === undefined ? undefined : v)
    try {
      await reviserDotation(dotation.uuid, {
        montant: valeurs.montant,
        motif: valeurs.motif,
        montantValideCopil: valeurs.montantValideCopil === '' ? undefined : valeurs.montantValideCopil,
        q1: trimestre(valeurs.q1),
        q2: trimestre(valeurs.q2),
        q3: trimestre(valeurs.q3),
        q4: trimestre(valeurs.q4),
      })
      await queryClient.invalidateQueries({ queryKey: ['activite', activiteUuid] })
      await queryClient.invalidateQueries({ queryKey: ['budget'] })
      onFermer()
    } catch (e) {
      setErreur(e instanceof ApiError ? e.message : 'Une erreur est survenue. Réessayez.')
    }
  }

  return (
    <Modale titre={`Réviser la dotation ${dotation.exercice}`} onFermer={onFermer}>
      <p className="mb-4 text-sm text-muted">
        Montant notifié actuel : <span className="chiffres">{formaterFcfa(dotation.montant)}</span>. Il ne peut pas descendre sous le total déjà
        engagé et validé. L'ancien et le nouveau montant restent au journal.
      </p>
      {erreur && (
        <div role="alert" className="mb-4 rounded-[var(--radius-controle)] bg-bad-bg px-4 py-3 text-bad">
          {erreur}
        </div>
      )}

      <form onSubmit={handleSubmit(onSubmit)} noValidate className="flex flex-col gap-4">
        <div className="flex flex-col gap-1">
          <label htmlFor="montant">Nouveau montant notifié (FCFA)</label>
          <input id="montant" type="number" className="chiffres rounded-[var(--radius-controle)] border border-border px-3 py-2" {...register('montant')} />
          {errors.montant && <p className="text-bad text-sm">{errors.montant.message}</p>}
        </div>

        <div className="flex flex-col gap-1">
          <label htmlFor="motif">Motif de la révision</label>
          <textarea id="motif" rows={3} maxLength={1000} className="rounded-[var(--radius-controle)] border border-border px-3 py-2" {...register('motif')} />
          {errors.motif && <p className="text-bad text-sm">{errors.motif.message}</p>}
        </div>

        <details open={repartitionRenseignee} className="rounded-[var(--radius-controle)] border border-border px-3 py-2">
          <summary className="cursor-pointer text-sm text-muted">Répartition trimestrielle</summary>
          <div className="mt-3 grid grid-cols-4 gap-3">
            {TRIMESTRES.map((champ, i) => (
              <div key={champ} className="flex flex-col gap-1">
                <label htmlFor={champ}>TRIM {i + 1}</label>
                <input
                  id={champ}
                  type="number"
                  className="chiffres rounded-[var(--radius-controle)] border border-border px-2 py-1.5 text-right"
                  {...register(champ)}
                />
                {errors[champ] && <p className="text-bad text-xs">{errors[champ]?.message}</p>}
              </div>
            ))}
          </div>
          <p className="mt-3 text-xs text-muted">
            {repartitionRenseignee ? (
              <>
                Total réparti : <span className="chiffres">{formaterFcfa(repartiti)}</span>
                {ecart !== 0 && (
                  <>
                    {' '}
                    · écart au notifié :{' '}
                    <span className="chiffres text-bad">
                      {ecart > 0 ? '+' : '−'}
                      {formaterFcfa(Math.abs(ecart))}
                    </span>
                  </>
                )}
              </>
            ) : (
              'Laissée vide, la répartition en place est conservée.'
            )}
          </p>
        </details>

        <div className="flex flex-col gap-1">
          <label htmlFor="montantValideCopil">Référence COPIL (FCFA, optionnel)</label>
          <input
            id="montantValideCopil"
            type="number"
            className="chiffres rounded-[var(--radius-controle)] border border-border px-3 py-2"
            {...register('montantValideCopil')}
          />
          <p className="text-xs text-muted">Pour information : le plafond des engagements reste le montant notifié.</p>
          {errors.montantValideCopil && <p className="text-bad text-sm">{errors.montantValideCopil.message}</p>}
        </div>

        <div className="mt-4 flex justify-end gap-3 border-t border-border pt-4">
          <button
            type="button"
            onClick={onFermer}
            className="rounded-[var(--radius-controle)] border border-border bg-surface px-4 py-2 font-semibold text-text transition-colors hover:border-accent hover:text-accent"
          >
            Annuler
          </button>
          <button
            type="submit"
            disabled={isSubmitting}
            className="rounded-[var(--radius-controle)] bg-accent px-4 py-2 font-semibold text-white transition-colors hover:bg-accent-d disabled:opacity-60"
          >
            {isSubmitting ? 'Enregistrement…' : 'Réviser'}
          </button>
        </div>
      </form>
    </Modale>
  )
}
