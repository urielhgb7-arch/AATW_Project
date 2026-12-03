import { useId } from 'react';
import type { InputHTMLAttributes, ReactNode } from 'react';

export interface FormFieldProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'id'> {
  label: string;
  error?: string;
  hint?: string;
  containerClassName?: string;
  children?: ReactNode;
}

export function FormField({
  label,
  error,
  hint,
  containerClassName = '',
  children,
  className = '',
  ...inputProps
}: FormFieldProps) {
  const generatedId = useId();
  const fieldId = generatedId;
  const errorId = `${fieldId}-error`;
  const hintId = `${fieldId}-hint`;

  const describedBy = [hint ? hintId : null, error ? errorId : null]
    .filter(Boolean)
    .join(' ') || undefined;

  return (
    <div className={containerClassName} style={{ display: 'flex', flexDirection: 'column', gap: '0.35rem' }}>
      <label htmlFor={fieldId} style={{ fontWeight: 500, fontSize: '0.9rem' }}>
        {label}
      </label>

      {children ?? (
        <input
          id={fieldId}
          aria-invalid={Boolean(error)}
          aria-describedby={describedBy}
          className={className}
          style={{
            padding: '0.5rem 0.65rem',
            borderRadius: '0.375rem',
            border: `1px solid ${error ? '#dc2626' : '#cbd5e1'}`,
            outline: 'none',
          }}
          {...inputProps}
        />
      )}

      {hint && !error && (
        <span id={hintId} style={{ fontSize: '0.8rem', color: '#64748b' }}>
          {hint}
        </span>
      )}

      {error && (
        <p
          id={errorId}
          role="alert"
          style={{ margin: 0, fontSize: '0.8rem', color: '#dc2626', fontWeight: 500 }}
        >
          {error}
        </p>
      )}
    </div>
  );
}