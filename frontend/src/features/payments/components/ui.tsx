import { useEffect, useId, type InputHTMLAttributes, type ReactNode } from 'react';

/*
 * Composants minimaux, en attendant les composants partagés d'US-09 (Fadine).
 * Mêmes props (label, error, hint ; title, onClose) pour un remplacement direct.
 */

interface FieldProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'id'> {
  label: string;
  error?: string;
  hint?: string;
}

export function Field({ label, error, hint, ...input }: FieldProps) {
  const id = useId();
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 4 }}>
      <label htmlFor={id}>{label}</label>
      <input id={id} aria-invalid={Boolean(error)} aria-describedby={error || hint ? `${id}-help` : undefined} {...input} />
      {(error || hint) && (
        <p id={`${id}-help`} style={{ margin: 0, fontSize: '0.85rem', color: error ? '#b42318' : '#555' }}>
          {error ?? hint}
        </p>
      )}
    </div>
  );
}

export function Modal({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
  useEffect(() => {
    const onKey = (event: KeyboardEvent) => event.key === 'Escape' && onClose();
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);

  return (
    <div style={{ position: 'fixed', inset: 0, background: 'rgba(15,23,42,.4)', display: 'grid', placeItems: 'center', padding: 16 }}>
      <div role="dialog" aria-modal="true" aria-label={title} style={{ background: '#fff', padding: 20, borderRadius: 8, width: '100%', maxWidth: 420 }}>
        <h2 style={{ marginTop: 0 }}>{title}</h2>
        {children}
      </div>
    </div>
  );
}
