const ACCENT = '#1f5d4a';

/** Les trois étapes de l'assistant ; l'étape courante est annoncée par aria-current. */
export function Stepper({ steps, current }: { steps: string[]; current: number }) {
  return (
    <ol aria-label="Étapes de l’inscription" style={{ display: 'flex', gap: 16, listStyle: 'none', padding: 0, margin: '16px 0', flexWrap: 'wrap' }}>
      {steps.map((label, index) => {
        const done = index < current;
        const active = index === current;
        return (
          <li key={label} aria-current={active ? 'step' : undefined} style={{ display: 'flex', alignItems: 'center', gap: 8, color: active || done ? ACCENT : '#6b7280', fontWeight: active ? 600 : 400 }}>
            <span
              aria-hidden="true"
              style={{
                width: 24,
                height: 24,
                borderRadius: '50%',
                display: 'grid',
                placeItems: 'center',
                fontSize: '0.8rem',
                border: `1px solid ${active || done ? ACCENT : '#d1d5db'}`,
                background: done ? ACCENT : '#fff',
                color: done ? '#fff' : 'inherit',
              }}
            >
              {done ? '✓' : index + 1}
            </span>
            <span>
              {label}
              {done && <span style={{ position: 'absolute', left: -9999 }}> (terminée)</span>}
            </span>
          </li>
        );
      })}
    </ol>
  );
}
