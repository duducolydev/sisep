import { describe, expect, it } from 'vitest'
import { causesDErreur, codesInconnus, filtrerLignesImport, FILTRES_IMPORT_VIDES, type LigneRapportImport } from './imports'

const ligne = (surcharge: Partial<LigneRapportImport>): LigneRapportImport => ({
  ligne: 1,
  libelle: 'Gestion programme — 1 000 FCFA',
  statut: 'creation',
  messages: [],
  cause: null,
  attention: false,
  exercice: 2026,
  montant: 1000,
  code: null,
  libelleComptable: null,
  objet: null,
  ajustement: null,
  ...surcharge,
})

const esa = { statut: 'erreur', cause: 'code_inconnu', code: '12211', libelleComptable: 'Suivi alimentaire (ESA)' } as const
const lignes: LigneRapportImport[] = [
  ligne({ ligne: 3, objet: 'PÉNALITÉS DE RETARD' }),
  ligne({ ligne: 4, attention: true, messages: ['Attention : aucune dotation notifiée.'] }),
  ligne({ ligne: 5, ...esa, exercice: 2024, montant: 300 }),
  ligne({ ligne: 6, ...esa, montant: 200, libelle: 'Enquête alimentaire' }),
  ligne({ ligne: 7, statut: 'erreur', cause: 'code_inconnu', code: '13623', libelleComptable: 'Localisation', montant: 9000 }),
  ligne({ ligne: 8, statut: 'erreur', cause: 'negatif_isole', montant: -700 }),
  // Code trop court : une erreur, mais rien à associer.
  ligne({ ligne: 9, statut: 'erreur', cause: 'code_inconnu', montant: 50 }),
]
const numeros = (filtres: Partial<typeof FILTRES_IMPORT_VIDES>) =>
  filtrerLignesImport(lignes, { ...FILTRES_IMPORT_VIDES, ...filtres }).map((l) => l.ligne)

describe("filtres de l'aperçu d'import", () => {
  it('sans filtre, garde tout', () => {
    expect(numeros({})).toHaveLength(lignes.length)
  })

  it("cherche aussi dans l'objet, sans tenir compte des accents", () => {
    expect(numeros({ recherche: 'penalites' })).toEqual([3])
  })

  it('cumule statut, cause et exercice', () => {
    expect(numeros({ statut: 'erreur', cause: 'code_inconnu', exercice: 2026 })).toEqual([6, 7, 9])
    expect(numeros({ attention: true })).toEqual([4])
  })

  it('cherche sans accent ni casse, et le numéro de ligne exactement', () => {
    expect(numeros({ recherche: 'ENQUETE' })).toEqual([6])
    expect(numeros({ recherche: '12211' })).toEqual([5, 6])
    expect(numeros({ recherche: '7' })).toEqual([7])
  })
})

describe('regroupement des erreurs', () => {
  it('compte par cause, la plus fréquente en tête', () => {
    expect(causesDErreur(lignes)).toEqual([
      { cause: 'code_inconnu', nombre: 4 },
      { cause: 'negatif_isole', nombre: 1 },
    ])
  })

  it('réunit les lignes d’un même code, et laisse de côté ce qui ne s’associe pas', () => {
    expect(codesInconnus(lignes)).toEqual([
      { code: '13623', libelle: 'Localisation', nombre: 1, montant: 9000 },
      { code: '12211', libelle: 'Suivi alimentaire (ESA)', nombre: 2, montant: 500 },
    ])
  })
})
