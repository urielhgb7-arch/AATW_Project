export interface MoneyAmountProps {
  amount: number;
  currency?: string;
  className?: string;
}

export function formatFcfa(amount: number, currency = 'FCFA'): string {
  const safeAmount = Number.isFinite(amount) ? Math.trunc(amount) : 0;
  const formattedNumber = String(safeAmount).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  return `${formattedNumber} ${currency}`.trim();
}

export function MoneyAmount({ amount, currency = 'FCFA', className = '' }: MoneyAmountProps) {
  return (
    <span className={className} style={{ fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap' }}>
      {formatFcfa(amount, currency)}
    </span>
  );
}