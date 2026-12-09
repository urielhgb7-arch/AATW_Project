export type KnownStatus =
  | 'paid'
  | 'partially_paid'
  | 'unpaid'
  | 'pending'
  | 'overdue'
  | 'cancelled'
  | 'refunded'
  | 'failed';

export type StatusValue = KnownStatus | (string & {});

export interface StatusBadgeProps {
  status: StatusValue;
  labelOverride?: string;
  className?: string;
}

interface StatusConfig {
  label: string;
  bg: string;
  color: string;
  border: string;
}

const STATUS_MAP: Record<KnownStatus, StatusConfig> = {
  paid: { label: 'Payé', bg: '#dcfce7', color: '#166534', border: '#86efac' },
  partially_paid: { label: 'Partiellement payé', bg: '#fef9c3', color: '#854d0e', border: '#fde047' },
  unpaid: { label: 'Impayé', bg: '#f1f5f9', color: '#334155', border: '#cbd5e1' },
  pending: { label: 'En attente', bg: '#e0f2fe', color: '#075985', border: '#7dd3fc' },
  overdue: { label: 'En retard', bg: '#fee2e2', color: '#991b1b', border: '#fca5a5' },
  cancelled: { label: 'Annulé', bg: '#f3f4f6', color: '#4b5563', border: '#d1d5db' },
  refunded: { label: 'Remboursé', bg: '#ede9fe', color: '#5b21b6', border: '#c4b5fd' },
  failed: { label: 'Échoué', bg: '#fee2e2', color: '#991b1b', border: '#fca5a5' },
};

const FALLBACK_CONFIG: StatusConfig = {
  label: '',
  bg: '#f1f5f9',
  color: '#334155',
  border: '#cbd5e1',
};

export function getStatusLabel(status: string): string {
  if (status in STATUS_MAP) {
    return STATUS_MAP[status as KnownStatus].label;
  }
  return status;
}

export function StatusBadge({ status, labelOverride, className = '' }: StatusBadgeProps) {
  const config = status in STATUS_MAP ? STATUS_MAP[status as KnownStatus] : FALLBACK_CONFIG;
  const text = labelOverride ?? (getStatusLabel(status) || status);

  return (
    <span
      data-status={status}
      className={className}
      style={{
        display: 'inline-block',
        padding: '0.15rem 0.6rem',
        borderRadius: '9999px',
        fontSize: '0.8rem',
        fontWeight: 600,
        lineHeight: 1.4,
        backgroundColor: config.bg,
        color: config.color,
        border: `1px solid ${config.border}`,
      }}
    >
      {text}
    </span>
  );
}