import { useState } from 'react';
import { MIN_SEARCH_LENGTH } from '../api';
import { Field } from './ui';

interface SearchResult<T> {
  data?: T[];
  isFetching: boolean;
  isError: boolean;
}

interface SearchPickerProps<T> {
  label: string;
  /** Hook de recherche (nom, matricule…) appelé avec le texte saisi. */
  search: (term: string) => SearchResult<T>;
  describe: (item: T) => string;
  onPick: (item: T) => void;
  error?: string;
}

/** Champ de recherche suivi de la liste des résultats ; un clic choisit l'élément. */
export function SearchPicker<T extends { id?: number }>({ label, search, describe, onPick, error }: SearchPickerProps<T>) {
  const [term, setTerm] = useState('');
  const { data, isFetching, isError } = search(term);
  const ready = term.trim().length >= MIN_SEARCH_LENGTH;

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
      <Field label={label} type="search" value={term} onChange={(event) => setTerm(event.target.value)} error={error} hint="Saisissez au moins 2 caractères." autoComplete="off" />
      {ready && isError && <p role="alert">La recherche a échoué. Réessayez.</p>}
      {ready && !isError && isFetching && !data && <p role="status">Recherche…</p>}
      {ready && !isError && data && data.length === 0 && <p role="status">Aucun résultat.</p>}
      {ready && data && data.length > 0 && (
        <ul aria-label="Résultats de la recherche" style={{ listStyle: 'none', margin: 0, padding: 0, display: 'flex', flexDirection: 'column', gap: 4 }}>
          {data.map((item) => (
            <li key={item.id ?? describe(item)}>
              <button type="button" onClick={() => onPick(item)} style={{ width: '100%', textAlign: 'left' }}>
                {describe(item)}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
