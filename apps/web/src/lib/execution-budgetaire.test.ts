import { describe, expect, it } from 'vitest'
import { partsExecution } from './execution-budgetaire'

describe('partsExecution', () => {
  it('découpe le notifié en dépensé, engagé non décaissé et disponible', () => {
    const parts = partsExecution(1_000_000, 600_000, 200_000)

    expect(parts.partDepense).toBe(20)
    expect(parts.partEngageNonDepense).toBe(40)
    expect(parts.disponible).toBe(400_000)
    expect(parts.engageNonDecaisse).toBe(400_000)
    expect(parts.tauxExecution).toBeCloseTo(0.2)
  })

  it("nomme l'engagé non décaissé, qui est ce que le bleu clair montre", () => {
    // Les trois montants de la légende complète doivent faire le notifié :
    // c'est ce qui rend la barre lisible sans conversion mentale.
    const parts = partsExecution(1_000_000, 750_000, 200_000)

    expect(parts.engageNonDecaisse).toBe(550_000)
    expect(200_000 + parts.engageNonDecaisse + parts.disponible).toBe(1_000_000)
  })

  it("rapporte le taux d'exécution au dépensé, jamais à l'engagé", () => {
    // Le cas du PHASAOC en décembre 2026 : tout l'historique des engagements
    // est chargé, aucune dépense ne l'est. La barre est bleue aux trois
    // quarts et le taux reste à zéro — ce n'est pas une incohérence.
    const parts = partsExecution(1_000_000, 750_000, 0)

    expect(parts.partDepense).toBe(0)
    expect(parts.partEngageNonDepense).toBe(75)
    expect(parts.tauxExecution).toBe(0)
  })

  it('traite les montants absents comme nuls', () => {
    const parts = partsExecution(1_000_000, null, null)

    expect(parts.partDepense).toBe(0)
    expect(parts.partEngageNonDepense).toBe(0)
    expect(parts.disponible).toBe(1_000_000)
  })

  it('ne déborde pas de la barre quand l\'engagé dépasse le notifié', () => {
    const parts = partsExecution(1_000_000, 1_400_000, 300_000)

    expect(parts.partDepense).toBe(30)
    expect(parts.partEngageNonDepense).toBe(70)
    expect(parts.partDepense + parts.partEngageNonDepense).toBe(100)
    expect(parts.disponible).toBe(0)
  })

  it('nomme chaque grandeur dans le résumé, taux compris', () => {
    const resume = partsExecution(1_000_000, 600_000, 200_000, 0.923).resume

    expect(resume).toContain('Notifié')
    expect(resume).toContain('engagé')
    expect(resume).toContain('dépensé')
    expect(resume).toContain('disponible')
    expect(resume).toContain("taux d'exécution (dépensé ÷ notifié)")
    expect(resume).toContain('rythme attendu à ce jour')
  })

  it('tait le rythme attendu quand il est inconnu', () => {
    expect(partsExecution(1_000_000, 0, 0).resume).not.toContain('rythme attendu')
    expect(partsExecution(1_000_000, 0, 0, null).resume).not.toContain('rythme attendu')
  })
})
