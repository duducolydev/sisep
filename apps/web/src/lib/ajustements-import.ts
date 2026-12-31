import { apiClient } from './api-client'

export type ActionAjustement = 'ecarter' | 'separer' | 'apparier' | 'modifier' | 'deduire' | 'retire'

/** Une ligne du fichier, désignée par son contenu : c'est ce que le serveur retient d'un import à l'autre. */
export interface LigneIdentifiee {
  ligne: number
  identite: Record<string, string>
  rang: number
}

/** Ce que la fenêtre peut décider pour une ligne. Pour une paire neutralisée, `ligne` est toujours la négative. */
export interface AjustementsPossibles extends LigneIdentifiee {
  actions: ActionAjustement[]
  /** Lignes positives que ce montant négatif pourrait effacer. */
  candidates: LigneIdentifiee[]
  /** Corrections déjà en place, pour les reprendre. */
  corrections: { nature?: string; date?: string; observations?: string; ligne?: string | null } | null
}

export interface EngagementDeductible {
  uuid: string
  objet: string | null
  reference: string | null
  date: string
  montant: number
  statut: string
  paiements: number
  paye: number
}

export interface EngagementsDeductibles {
  ligne: string
  exercice: number
  deduction: number
  donnees: EngagementDeductible[]
}

const designer = ({ identite, rang }: LigneIdentifiee) => ({ identite, rang })

/** Réservé à qui importe et corrige (le RSE), revérifié par le serveur. */
export function ajusterLigne(ligne: LigneIdentifiee, action: ActionAjustement, precisions: Record<string, unknown> = {}): Promise<{ resume: string }> {
  return apiClient.put('/ajustements-import', { ...designer(ligne), action, ...precisions })
}

export function rapprocherLigne(ligne: LigneIdentifiee, positive: LigneIdentifiee): Promise<{ resume: string }> {
  return ajusterLigne(ligne, 'apparier', { identiteCible: positive.identite, rangCible: positive.rang })
}

export function engagementsDeductibles(ligne: LigneIdentifiee): Promise<EngagementsDeductibles> {
  return apiClient.post('/ajustements-import/engagements', designer(ligne))
}

export function deduireLigne(
  ligne: LigneIdentifiee,
  donnees: { engagement: string; motif: string; montantPaye: number | null },
): Promise<{ montant: number; statut: string | null }> {
  return apiClient.post('/ajustements-import/deduction', { ...designer(ligne), ...donnees })
}

export interface EffetDeduction {
  apres: number
  /** Le paiement dépasserait l'engagement réduit : il faut dire ce qui a réellement été payé. */
  paiementAPreciser: boolean
  /** Plusieurs paiements dépassent : SISEP ne choisit pas lequel réduire. */
  bloque: boolean
}

/** Ce que la déduction fera de l'engagement. Le contrôle qui fait foi est celui du serveur, sous verrou. */
export function effetDeduction(engagement: EngagementDeductible, deduction: number): EffetDeduction {
  const apres = engagement.montant - deduction
  const depasse = apres > 0 && engagement.paye > apres

  return { apres, paiementAPreciser: depasse && engagement.paiements === 1, bloque: depasse && engagement.paiements > 1 }
}
