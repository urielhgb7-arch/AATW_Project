export const paths = {
  home: '/',
  login: '/connexion',
  dashboard: '/tableau-de-bord',
  settings: '/parametres',
  cashDesk: '/caisse',
  refunds: '/remboursements',
} as const;

export const settingsPaths = {
  years: '/parametres/annees',
  classes: '/parametres/classes',
  feeTypes: '/parametres/types-de-frais',
  feeSchedules: '/parametres/baremes',
  installmentPlans: '/parametres/tranches',
} as const;