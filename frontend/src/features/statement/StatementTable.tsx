import { DataTable, MoneyAmount, StatusBadge, type DataTableColumn } from '@/components/ui';
import type { StudentFeeLine } from './types';

export interface StatementTableProps {
  lines: StudentFeeLine[];
  onPayLine?: (line: StudentFeeLine) => void;
  isLoading?: boolean;
  emptyMessage?: string;
}

function getRowStyle(status: StudentFeeLine['status']) {
  if (status === 'waived') {
    return { opacity: 0.6, backgroundColor: '#f8fafc' };
  }
  if (status === 'overdue') {
    return { backgroundColor: '#fef2f2', fontWeight: 600 };
  }
  return undefined;
}

export function StatementTable({
  lines,
  onPayLine,
  isLoading = false,
  emptyMessage = 'Aucune ligne de frais.',
}: StatementTableProps) {
  const columns: DataTableColumn<StudentFeeLine>[] = [
    {
      key: 'type',
      header: 'Type',
      render: (line) => (
        <div>
          <div>{line.label || line.fee_type.label}</div>
          <small>{line.fee_type.label}</small>
        </div>
      ),
    },
    {
      key: 'due_date',
      header: 'Échéance',
      render: (line) => line.due_date ?? '—',
    },
    {
      key: 'due',
      header: 'Dû',
      align: 'right',
      render: (line) => <MoneyAmount amount={line.amount_due} />,
    },
    {
      key: 'paid',
      header: 'Payé',
      align: 'right',
      render: (line) => <MoneyAmount amount={line.amount_paid} />,
    },
    {
      key: 'remaining',
      header: 'Reste',
      align: 'right',
      render: (line) => <MoneyAmount amount={line.remaining} />,
    },
    {
      key: 'status',
      header: 'Statut',
      render: (line) => <StatusBadge status={line.status} />,
    },
    {
      key: 'action',
      header: 'Action',
      align: 'right',
      render: (line) => {
        const isSettled = line.status === 'paid' || line.status === 'waived' || line.remaining <= 0;
        return (
          <button
            type="button"
            disabled={isSettled}
            onClick={() => onPayLine?.(line)}
          >
            Payer
          </button>
        );
      },
    },
  ];

  return (
    <div>
      {lines.map((line) => {
        const style = getRowStyle(line.status);
        return style ? (
          <div
            key={`row-meta-${line.id}`}
            data-fee-row-id={line.id}
            data-fee-status={line.status}
            style={style}
          />
        ) : null;
      })}
      <DataTable
        columns={columns}
        data={lines}
        getRowKey={(line) => String(line.id)}
        isLoading={isLoading}
        emptyMessage={emptyMessage}
      />
    </div>
  );
}