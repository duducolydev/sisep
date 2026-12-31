import { queryOptions } from '@tanstack/react-query'
import { apiClient } from './api-client'

/** Une ligne du PTBA où se portent les engagements : ligne d'activité, ou activité sans ligne. */
export interface LignePtba {
  type: 'activite' | 'sous_activite'
  uuid: string
  libelle: string
}

export interface CodeAssocie {
  code: string
  libelleComptable: string | null
  ligne: LignePtba
  associePar: string
  modifieLe: string
}

/** Codes comptables associés à l'écran, et lignes du PTBA entre lesquelles choisir. */
export const codesComptablesQueryOptions = () =>
  queryOptions({
    queryKey: ['budget', 'codes-comptables'],
    queryFn: () => apiClient.get<{ donnees: CodeAssocie[]; lignes: LignePtba[] }>('/codes-comptables'),
  })

/** Réservé au RSE (`budget.code_comptable.associer`), revérifié par le serveur. */
export function associerCodeComptable(code: string, ligne: LignePtba, libelleComptable: string | null): Promise<CodeAssocie> {
  return apiClient.put<CodeAssocie>(`/codes-comptables/${code}`, {
    [ligne.type === 'activite' ? 'activite' : 'sousActivite']: ligne.uuid,
    libelleComptable,
  })
}
