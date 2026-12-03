import { useState, type FormEvent, type ReactNode } from 'react';
import { describeError, useSave, type FieldErrors, type Resource } from '../api';
import { Alert, Modal } from './ui';

export interface FormState {
  /** Erreurs affichées sous les champs : contrôles locaux puis erreurs 422 du serveur. */
  errors: FieldErrors;
}

interface FormModalProps<Input> {
  resource: Resource;
  title: string;
  id?: number;
  onClose: () => void;
  /** Construit le corps de la requête, ou renvoie les erreurs de saisie. */
  build: () => { body: Input } | { errors: FieldErrors };
  /** Bloque l'envoi même sans erreur de champ (somme des tranches, par exemple). */
  blocked?: boolean;
  children: (state: FormState) => ReactNode;
}

export function FormModal<Input>({ resource, title, id, onClose, build, blocked = false, children }: FormModalProps<Input>) {
  const save = useSave<Input>(resource);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [message, setMessage] = useState<string | null>(null);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    setMessage(null);
    const result = build();
    if ('errors' in result) return setErrors(result.errors);
    setErrors({});
    save.mutate(
      { id, body: result.body },
      {
        onSuccess: onClose,
        onError: (error) => {
          const described = describeError(error);
          setErrors(described.fields);
          setMessage(described.message);
        },
      },
    );
  };

  return (
    <Modal title={title} onClose={onClose}>
      <form onSubmit={submit} noValidate style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
        {message && <Alert>{message}</Alert>}
        {children({ errors })}
        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
          <button type="button" onClick={onClose}>
            Annuler
          </button>
          <button type="submit" disabled={blocked || save.isPending}>
            Enregistrer
          </button>
        </div>
      </form>
    </Modal>
  );
}

export const required = (value: string | number | undefined | null, message = 'Ce champ est obligatoire.') =>
  value === undefined || value === null || String(value).trim() === '' ? message : undefined;

/** Entier positif écrit en chiffres, ou null. */
export const toInteger = (value: string): number | null => (/^\d+$/.test(value.trim()) ? Number(value.trim()) : null);

export function compact(errors: Record<string, string | undefined>): FieldErrors {
  return Object.fromEntries(Object.entries(errors).filter((entry): entry is [string, string] => Boolean(entry[1])));
}
