import { formaterFcfa, formaterTaux } from './format'

/**
 * Ce qu'une barre d'exécution montre d'une ligne budgétaire, calculé à part
 * pour être testable : la barre, elle, n'est que du balisage.
 *
 * Toutes ces grandeurs sont dérivées et recalculées à chaque affichage,
 * jamais stockées (§ 5.1). Sans montant notifié il n'y a rien à montrer :
 * une division par zéro ne vaut pas zéro pour cent, elle ne vaut rien.
 */
export interface PartsExecution {
  /** Part du notifié déjà décaissée, en pourcentage de largeur (0-100). */
  partDepense: number
  /** Part engagée mais pas encore décaissée, en pourcentage de largeur (0-100). */
  partEngageNonDepense: number
  /** Notifié − engagé, jamais négatif à l'affichage. */
  disponible: number
  /** Engagé − dépensé : la part bleu clair de la barre, jamais négative. */
  engageNonDecaisse: number
  /** Dépensé ÷ notifié. C'est la définition du taux d'exécution dans SISEP, côté serveur comme ici. */
  tauxExecution: number
  /** Ce que la barre dit en toutes lettres, pour l'infobulle et les lecteurs d'écran. */
  resume: string
}

export function partsExecution(
  notifie: number,
  engage: number | null,
  depense: number | null,
  rythmeAttendu?: number | null,
): PartsExecution {
  const depenseReel = depense ?? 0
  const engageReel = engage ?? 0

  const partDepense = Math.min(100, (depenseReel / notifie) * 100)
  // Bornée au reste de la barre : un engagement qui dépasse le notifié
  // (le cas existe, le plafond ne s'applique qu'aux écritures validées)
  // remplirait sinon plus que la largeur disponible.
  const partEngageNonDepense = Math.max(0, Math.min(100 - partDepense, ((engageReel - depenseReel) / notifie) * 100))
  const disponible = Math.max(0, notifie - engageReel)
  const engageNonDecaisse = Math.max(0, engageReel - depenseReel)
  const tauxExecution = depenseReel / notifie

  const resume = [
    `Notifié ${formaterFcfa(notifie)}`,
    `engagé ${formaterFcfa(engageReel)}`,
    `dépensé ${formaterFcfa(depenseReel)}`,
    `disponible ${formaterFcfa(disponible)}`,
    `taux d'exécution (dépensé ÷ notifié) ${formaterTaux(tauxExecution)}`,
    ...(rythmeAttendu !== null && rythmeAttendu !== undefined
      ? [`rythme attendu à ce jour ${formaterTaux(rythmeAttendu)}`]
      : []),
  ].join(' · ')

  return { partDepense, partEngageNonDepense, disponible, engageNonDecaisse, tauxExecution, resume }
}
