import { useEffect, useState } from 'react';
import { MoneyAmount } from '@/components/ui';
import { api } from '@/lib/api';
import { StatementTable } from './StatementTable';
import type { StatementResponse, StudentFeeLine } from './types';

export interface StatementPageProps {
  enrollmentId: number | string;
  onSelectPayLine?: (line: StudentFeeLine) => void;
}

export function StatementPage({ enrollmentId, onSelectPayLine }: StatementPageProps) {
  const [statement, setStatement] = useState<StatementResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError(null);

    api
      .get<StatementResponse>(`/enrollments/${enrollmentId}/statement`)
      .then((res) => {
        if (!active) return;
        setStatement(res.data);
      })
      .catch(() => {
        if (!active) return;
        setError('Impossible de charger le relevé.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, [enrollmentId]);

  if (loading) return <p>Chargement du relevé...</p>;
  if (error) return <p role="alert">{error}</p>;
  if (!statement) return <p>Aucun relevé disponible.</p>;

  const { totals, lines } = statement;

  return (
    <section aria-label="Relevé des frais">
      <div>
        <div>
          <span>Dû</span>
          <MoneyAmount amount={totals.due} />
        </div>
        <div>
          <span>Payé</span>
          <MoneyAmount amount={totals.paid} />
        </div>
        <div>
          <span>Reste</span>
          <MoneyAmount amount={totals.remaining} />
        </div>
        <div>
          <span>En retard</span>
          <MoneyAmount amount={totals.overdue} />
        </div>
      </div>

      <StatementTable lines={lines} onPayLine={onSelectPayLine} />
    </section>
  );
}