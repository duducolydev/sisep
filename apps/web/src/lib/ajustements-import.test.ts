import { describe, expect, it } from 'vitest'
import { effetDeduction, type EngagementDeductible } from './ajustements-import'

const engagement = (surcharge: Partial<EngagementDeductible>): EngagementDeductible => ({
  uuid: 'u',
  objet: 'TRAVAUX',
  reference: null,
  date: '2024-09-07',
  montant: 3_162_400,
  statut: 'valide',
  paiements: 1,
  paye: 3_162_400,
  ...surcharge,
})

describe("effet d'une déduction", () => {
  it('demande le montant payé quand le paiement dépasse', () => {
    expect(effetDeduction(engagement({}), 300_428)).toEqual({ apres: 2_861_972, paiementAPreciser: true, bloque: false })
  })

  it('laisse un paiement partiel tel quel', () => {
    expect(effetDeduction(engagement({ paye: 2_861_972 }), 300_428).paiementAPreciser).toBe(false)
  })

  it('bloque quand plusieurs paiements dépassent', () => {
    expect(effetDeduction(engagement({ paiements: 2 }), 300_428)).toEqual({ apres: 2_861_972, paiementAPreciser: false, bloque: true })
  })

  it("annulé en totalité, l'engagement emporte ses paiements", () => {
    expect(effetDeduction(engagement({ paiements: 2 }), 3_162_400)).toEqual({ apres: 0, paiementAPreciser: false, bloque: false })
  })
})
