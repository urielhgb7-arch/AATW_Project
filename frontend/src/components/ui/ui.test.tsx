import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { DataTable, FormField, Modal, MoneyAmount, StatusBadge } from './index';

describe('Composants UI partagés (US-09)', () => {
  it('affiche un montant en FCFA formaté avec espace', () => {
    render(<MoneyAmount amount={125000} />);
    expect(screen.getByText('125 000 FCFA')).toBeInTheDocument();
  });

  it('traduit les statuts anglais en libellés français', () => {
    const { rerender } = render(<StatusBadge status="paid" />);
    expect(screen.getByText('Payé')).toBeInTheDocument();

    rerender(<StatusBadge status="overdue" />);
    expect(screen.getByText('En retard')).toBeInTheDocument();
  });

  it('affiche un champ avec son message d’erreur', () => {
    render(<FormField label="Montant" name="amount" error="Le montant est obligatoire." />);
    expect(screen.getByLabelText('Montant')).toHaveAttribute('aria-invalid', 'true');
    expect(screen.getByRole('alert')).toHaveTextContent('Le montant est obligatoire.');
  });

  it('ouvre et ferme une fenêtre Modal sur Échap ou clic de fermeture', () => {
    const onClose = vi.fn();
    render(
      <Modal isOpen={true} onClose={onClose} title="Confirmation">
        <p>Contenu de la modale</p>
      </Modal>,
    );

    expect(screen.getByRole('dialog', { name: 'Confirmation' })).toBeInTheDocument();
    fireEvent.keyDown(window, { key: 'Escape' });
    expect(onClose).toHaveBeenCalledTimes(1);

    fireEvent.click(screen.getByRole('button', { name: 'Fermer' }));
    expect(onClose).toHaveBeenCalledTimes(2);
  });

  it('affiche les lignes d’un DataTable ou le message vide', () => {
    interface Row {
      id: string;
      label: string;
      amount: number;
    }

    const columns = [
      { key: 'label', header: 'Libellé', render: (r: Row) => r.label },
      { key: 'amount', header: 'Montant', render: (r: Row) => <MoneyAmount amount={r.amount} /> },
    ];

    const { rerender } = render(
      <DataTable columns={columns} data={[]} getRowKey={(r) => r.id} emptyMessage="Aucun frais" />,
    );
    expect(screen.getByText('Aucun frais')).toBeInTheDocument();

    rerender(
      <DataTable
        columns={columns}
        data={[{ id: '1', label: 'Scolarité T1', amount: 125000 }]}
        getRowKey={(r) => r.id}
      />,
    );
    expect(screen.getByText('Scolarité T1')).toBeInTheDocument();
    expect(screen.getByText('125 000 FCFA')).toBeInTheDocument();
  });
});