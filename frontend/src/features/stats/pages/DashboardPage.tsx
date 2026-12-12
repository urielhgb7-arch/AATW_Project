import { useState, type ReactElement, type ReactNode } from 'react';
import { Bar, BarChart, CartesianGrid, Cell, Line, LineChart, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { useMe } from '@/features/auth/api';
import { formatAmount, formatDate } from '@/lib/format';
import {
  exportStats,
  useCollectionByClass,
  useOptions,
  useOverview,
  useTimeline,
  type ExportReport,
  type Granularity,
  type StatsFilters,
} from '../api';

const METHOD_LABELS: Record<string, string> = { momo: 'Mobile Money', cash: 'Espèces', bank: 'Banque' };
const METHOD_COLORS = ['#1f5bd8', '#a9c1f5', '#6e6e73'];
const REPORTS: { value: ExportReport; label: string }[] = [
  { value: 'payments', label: 'Paiements' },
  { value: 'overdue', label: 'Impayés' },
  { value: 'collection_by_class', label: 'Recouvrement par classe' },
];
const percent = (rate: number | undefined) => `${((rate ?? 0) * 100).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} %`;
const millions = (value: number) => `${(value / 1_000_000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} M`;

/** US-40 : tableau de bord, réservé à admin et accountant. */
export function DashboardPage() {
  const { data: user, isPending } = useMe();
  const role = user?.role;
  // Attendre le rôle : aucune statistique n'est demandée pour un rôle non autorisé.
  if (isPending) return <p role="status">Chargement…</p>;
  if (role !== 'admin' && role !== 'accountant') {
    return (
      <main>
        <h1>Tableau de bord</h1>
        <p role="alert">Le tableau de bord est réservé à l’administration et à la comptabilité.</p>
      </main>
    );
  }
  return <Dashboard />;
}

function Dashboard() {
  const [filters, setFilters] = useState<StatsFilters>({});
  const [granularity, setGranularity] = useState<Granularity>('week');
  const [report, setReport] = useState<ExportReport>('payments');
  const [exportError, setExportError] = useState<string | null>(null);
  const [exporting, setExporting] = useState(false);

  const years = useOptions('academic-years');
  const classes = useOptions('classes');
  const overview = useOverview(filters);
  const timeline = useTimeline(filters, granularity);
  const byClass = useCollectionByClass(filters.academic_year_id);

  const set = (patch: Partial<StatsFilters>) => setFilters((current) => ({ ...current, ...patch }));
  const toNumber = (value: string) => (value ? Number(value) : undefined);
  const classOptions = (classes.data ?? []).filter((item) => !filters.academic_year_id || item.academic_year_id === filters.academic_year_id);

  const data = overview.data;
  const due = data?.amount_due ?? 0;
  const paid = data?.amount_paid ?? 0;
  const methods = Object.entries(data?.by_method ?? {}).map(([method, amount]) => ({ name: METHOD_LABELS[method] ?? method, amount }));
  const invalidPeriod = Boolean(filters.from && filters.to && filters.from > filters.to);

  const onExport = async () => {
    setExportError(null);
    setExporting(true);
    try {
      await exportStats(report, filters);
    } catch {
      setExportError('L’export a échoué. Réessayez.');
    } finally {
      setExporting(false);
    }
  };

  return (
    <main>
      <h1>Tableau de bord</h1>

      <section aria-label="Filtres" style={{ display: 'flex', flexWrap: 'wrap', gap: 12, alignItems: 'flex-end' }}>
        <label>
          Année
          <select value={filters.academic_year_id ?? ''} onChange={(e) => set({ academic_year_id: toNumber(e.target.value), class_id: undefined })}>
            <option value="">Année en cours</option>
            {(years.data ?? []).map((year) => (
              <option key={year.id} value={year.id}>
                {year.label}
              </option>
            ))}
          </select>
        </label>
        <label>
          Classe
          <select value={filters.class_id ?? ''} onChange={(e) => set({ class_id: toNumber(e.target.value) })}>
            <option value="">Toutes les classes</option>
            {classOptions.map((item) => (
              <option key={item.id} value={item.id}>
                {item.name}
              </option>
            ))}
          </select>
        </label>
        <label>
          Du
          <input type="date" value={filters.from ?? ''} onChange={(e) => set({ from: e.target.value || undefined })} />
        </label>
        <label>
          Au
          <input type="date" value={filters.to ?? ''} onChange={(e) => set({ to: e.target.value || undefined })} />
        </label>
        <span style={{ display: 'flex', gap: 8, alignItems: 'flex-end' }}>
          <label>
            Rapport
            <select value={report} onChange={(e) => setReport(e.target.value as ExportReport)}>
              {REPORTS.map((item) => (
                <option key={item.value} value={item.value}>
                  {item.label}
                </option>
              ))}
            </select>
          </label>
          <button type="button" onClick={() => void onExport()} disabled={exporting || invalidPeriod}>
            Exporter (.xlsx)
          </button>
        </span>
      </section>
      {invalidPeriod && <p role="alert">La date de début doit précéder la date de fin.</p>}
      {exportError && <p role="alert">{exportError}</p>}
      {overview.isError && <p role="alert">Impossible de charger les indicateurs.</p>}

      <section aria-label="Indicateurs" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 12 }}>
        <Card title="Taux de recouvrement" value={percent(data?.collection_rate)} />
        <Card title="Encaissé" value={formatAmount(paid)} />
        <Card title="Reste à encaisser" value={formatAmount(Math.max(due - paid, 0))} />
        <Card title="En retard" value={formatAmount(data?.amount_overdue ?? 0)} detail={`${data?.students_overdue ?? 0} élève${(data?.students_overdue ?? 0) > 1 ? 's' : ''}`} />
      </section>

      <ChartSection
        title="Recettes dans le temps"
        controls={
          <label>
            Pas
            <select value={granularity} onChange={(e) => setGranularity(e.target.value as Granularity)}>
              <option value="day">Jour</option>
              <option value="week">Semaine</option>
              <option value="month">Mois</option>
            </select>
          </label>
        }
        rows={(timeline.data ?? []).map((point) => [formatDate(point.period), formatAmount(point.amount)])}
        headers={['Période', 'Recettes']}
      >
        <LineChart data={timeline.data ?? []}>
          <CartesianGrid stroke="#e4e4e9" vertical={false} />
          <XAxis dataKey="period" tickFormatter={formatDate} />
          <YAxis tickFormatter={millions} width={60} />
          <Tooltip formatter={(value: number) => formatAmount(value)} labelFormatter={formatDate} />
          <Line type="monotone" dataKey="amount" name="Recettes" stroke="#1f5bd8" strokeWidth={2} dot />
        </LineChart>
      </ChartSection>

      <ChartSection
        title="Recouvrement par classe"
        rows={(byClass.data ?? []).map((row) => [row.class_name, percent(row.collection_rate), formatAmount(row.amount_paid), formatAmount(row.amount_due)])}
        headers={['Classe', 'Taux', 'Encaissé', 'Dû']}
      >
        <BarChart data={(byClass.data ?? []).map((row) => ({ ...row, rate: Math.round(row.collection_rate * 1000) / 10 }))}>
          <CartesianGrid stroke="#e4e4e9" vertical={false} />
          <XAxis dataKey="class_name" />
          <YAxis domain={[0, 100]} unit=" %" width={50} />
          <Tooltip formatter={(value: number) => `${value.toLocaleString('fr-FR')} %`} />
          <Bar dataKey="rate" name="Taux de recouvrement" fill="#1f5bd8" radius={[4, 4, 0, 0]} />
        </BarChart>
      </ChartSection>

      <ChartSection
        title="Répartition par mode de paiement"
        rows={methods.map((row) => [row.name, formatAmount(row.amount)])}
        headers={['Mode', 'Montant']}
      >
        <PieChart>
          <Pie data={methods} dataKey="amount" nameKey="name" innerRadius={50} outerRadius={90} label={({ name }) => name}>
            {methods.map((row, index) => (
              <Cell key={row.name} fill={METHOD_COLORS[index % METHOD_COLORS.length]} />
            ))}
          </Pie>
          <Tooltip formatter={(value: number) => formatAmount(value)} />
        </PieChart>
      </ChartSection>
    </main>
  );
}

function Card({ title, value, detail }: { title: string; value: string; detail?: string }) {
  return (
    <article aria-label={title} style={{ border: '1px solid #e4e4e9', borderRadius: 8, padding: 12 }}>
      <h2 style={{ fontSize: 14, margin: 0 }}>{title}</h2>
      <p style={{ fontSize: 24, margin: '4px 0 0', fontWeight: 600 }}>{value}</p>
      {detail && <p style={{ margin: 0 }}>{detail}</p>}
    </article>
  );
}

interface ChartSectionProps {
  title: string;
  controls?: ReactNode;
  headers: string[];
  rows: string[][];
  children: ReactElement;
}

/** Graphique accompagné de ses données en tableau (lecteurs d'écran, copie). */
function ChartSection({ title, controls, headers, rows, children }: ChartSectionProps) {
  return (
    <section aria-label={title} style={{ marginTop: 24 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
        <h2>{title}</h2>
        {controls}
      </div>
      {rows.length === 0 ? (
        <p>Aucune donnée pour ces filtres.</p>
      ) : (
        <>
          <div style={{ width: '100%', height: 260 }} aria-hidden="true">
            <ResponsiveContainer>{children}</ResponsiveContainer>
          </div>
          <details>
            <summary>Voir les données</summary>
            <table>
              <thead>
                <tr>
                  {headers.map((header) => (
                    <th key={header} scope="col">
                      {header}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {rows.map((row, index) => (
                  <tr key={index}>
                    {row.map((cell, cellIndex) => (
                      <td key={cellIndex}>{cell}</td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </details>
        </>
      )}
    </section>
  );
}
