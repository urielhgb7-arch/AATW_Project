export const paths = {
  home: '/',
  login: '/connexion',
  dashboard: '/tableau-de-bord',
  settings: '/parametres',
  /** Pages d'accueil des autres rôles : les écrans arrivent avec leurs US. */
  cashier: '/caisse',
  students: '/eleves',
  parent: '/espace-parent',
  /** US-26 / US-32 : circuit des remboursements (admin, comptable). */
  refunds: '/remboursements',
  /** US-20 : assistant d'inscription (admin, secrétariat). */
  newEnrollment: '/inscriptions/nouvelle',
} as const;

export const settingsPaths = {
  years: '/parametres/annees',
  classes: '/parametres/classes',
  feeTypes: '/parametres/types-de-frais',
  feeSchedules: '/parametres/baremes',
  installmentPlans: '/parametres/tranches',
} as const;

/** Espace parent (US-31). Les sous-chemins sont relatifs à `root`. */
export const parentPaths = {
  root: '/espace-parent',
  child: 'enfants/:enrollmentId',
  history: '/espace-parent/historique',
  profile: '/espace-parent/profil',
} as const;

export const childStatementPath = (enrollmentId: number) => `${parentPaths.root}/enfants/${enrollmentId}`;
