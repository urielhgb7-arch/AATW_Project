export const paths = {
  home: '/',
  login: '/connexion',
  dashboard: '/tableau-de-bord',
  settings: '/parametres',
  /** Pages d'accueil des autres rôles : les écrans arrivent avec leurs US. */
  cashier: '/caisse',
  students: '/eleves',
  parent: '/espace-parent',
} as const;

export const settingsPaths = {
  years: '/parametres/annees',
  classes: '/parametres/classes',
  feeTypes: '/parametres/types-de-frais',
  feeSchedules: '/parametres/baremes',
  installmentPlans: '/parametres/tranches',
} as const;
