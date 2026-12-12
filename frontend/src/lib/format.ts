const amountFormat = new Intl.NumberFormat('fr-FR');

/** Montant entier en FCFA : « 86 000 FCFA ». */
export const formatAmount = (amount: number | undefined | null): string =>
  amount === undefined || amount === null ? '—' : `${amountFormat.format(amount)} FCFA`;

/** Date du contrat (YYYY-MM-DD) au format dd/MM/yyyy. */
export const formatDate = (iso: string | undefined | null): string => {
  if (!iso) return '—';
  const [year, month, day] = iso.slice(0, 10).split('-');
  return `${day}/${month}/${year}`;
};
