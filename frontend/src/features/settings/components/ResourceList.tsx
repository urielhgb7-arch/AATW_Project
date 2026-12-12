import { useState, type ReactNode } from 'react';
import { deleteErrorMessage, useCanEdit, useRemove, type Resource } from '../api';
import { Alert } from './ui';

export interface Column<T> {
  header: string;
  render: (row: T) => ReactNode;
}

interface ResourceListProps<T extends { id?: number }> {
  resource: Resource;
  title: string;
  addLabel: string;
  rows: T[] | undefined;
  isLoading: boolean;
  isError: boolean;
  columns: Column<T>[];
  onAdd: () => void;
  onEdit?: (row: T) => void;
  /** Identifiant à supprimer ; par défaut celui de la ligne. */
  deleteId?: (row: T) => number | undefined;
  describe: (row: T) => string;
}

/** Liste d'un référentiel : modification et suppression pour l'administrateur, lecture seule sinon. */
export function ResourceList<T extends { id?: number }>(props: ResourceListProps<T>) {
  const { resource, title, addLabel, rows, isLoading, isError, columns, onAdd, onEdit, describe } = props;
  const canEdit = useCanEdit();
  const remove = useRemove(resource);
  const [confirming, setConfirming] = useState<number | null>(null);
  const [deleteError, setDeleteError] = useState<string | null>(null);
  const idOf = (row: T) => (props.deleteId ? props.deleteId(row) : row.id);

  const confirmDelete = (id: number) => {
    setDeleteError(null);
    remove.mutate(id, {
      onSuccess: () => setConfirming(null),
      onError: (error) => {
        setConfirming(null);
        setDeleteError(deleteErrorMessage(error));
      },
    });
  };

  return (
    <section aria-labelledby={`${resource}-title`}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12 }}>
        <h2 id={`${resource}-title`}>{title}</h2>
        {canEdit && (
          <button type="button" onClick={onAdd}>
            {addLabel}
          </button>
        )}
      </div>
      {deleteError && <Alert>{deleteError}</Alert>}
      {isError && <Alert>Impossible de charger la liste.</Alert>}
      <table style={{ width: '100%', borderCollapse: 'collapse' }}>
        <thead>
          <tr>
            {columns.map((column) => (
              <th key={column.header} scope="col" style={{ textAlign: 'left' }}>
                {column.header}
              </th>
            ))}
            {canEdit && <th scope="col">Actions</th>}
          </tr>
        </thead>
        <tbody>
          {isLoading && (
            <tr>
              <td colSpan={columns.length + 1}>Chargement…</td>
            </tr>
          )}
          {!isLoading && rows?.length === 0 && (
            <tr>
              <td colSpan={columns.length + 1}>Aucun élément.</td>
            </tr>
          )}
          {rows?.map((row, index) => {
            const id = idOf(row);
            return (
              <tr key={id ?? index}>
                {columns.map((column) => (
                  <td key={column.header}>{column.render(row)}</td>
                ))}
                {canEdit && (
                  <td style={{ whiteSpace: 'nowrap' }}>
                    {onEdit && (
                      <button type="button" onClick={() => onEdit(row)} aria-label={`Modifier ${describe(row)}`}>
                        Modifier
                      </button>
                    )}
                    {id !== undefined &&
                      (confirming === id ? (
                        <>
                          <button type="button" onClick={() => confirmDelete(id)} disabled={remove.isPending}>
                            Confirmer la suppression
                          </button>
                          <button type="button" onClick={() => setConfirming(null)}>
                            Annuler
                          </button>
                        </>
                      ) : (
                        <button type="button" onClick={() => setConfirming(id)} aria-label={`Supprimer ${describe(row)}`}>
                          Supprimer
                        </button>
                      ))}
                  </td>
                )}
              </tr>
            );
          })}
        </tbody>
      </table>
    </section>
  );
}
