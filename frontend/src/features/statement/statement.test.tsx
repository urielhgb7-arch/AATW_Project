import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { StatementTable } from './StatementTable';
import type { StudentFeeLine } from './types';

const sampleLines: StudentFeeLine[] = [
  {
    id: 1,
    enrollment_id: 10,
    fee_type: { id: 1, code: 'SCOL', label: 'Scolarité', kind: 'tuition', is_mandatory: true },
    label: 'Scolarité – tranche 1',
    installment_rank: 1,
    amount_due: 125000,
    amount_paid: 0,
    remaining: 125000,
    due_date: '2026-10-15',
    status: 'overdue',
  },
  {
    id: 2,
    enrollment_id: 10,
    fee_type: { id: 2, code: 'INSC', label: 'Inscription', kind: 'registration', is_mandatory: true },
    label: 'Frais d’inscription',
    installment_rank: null,
    amount_due: 50000,
    amount_paid: 50000,
    remaining: 0,
    due_date: '2026-09-10',
    status: 'paid',
  },
  {
    id: 3,
    enrollment_id: 10,
    fee_type: { id: 3, code: 'CANT', label: 'Cantine', kind: 'general', is_mandatory: false },
    label: 'Cantine – exonération',
    installment_rank: null,
    amount_due: 30000,
    amount_paid: 0,
    remaining: 0,
    due_date: null,
    status: 'waived',
  },
];

describe('US-21 — StatementTable', () => {
  it('affiche les lignes, les montants en FCFA et désactive Payer si soldée', () => {
    const onPayLine = vi.fn();
    render(<StatementTable lines={sampleLines} onPayLine={onPayLine} />);

    expect(screen.getByText('Scolarité – tranche 1')).toBeInTheDocument();
    expect(screen.getAllByText('125 000 FCFA')).toHaveLength(2);
    expect(screen.getByText('En retard')).toBeInTheDocument();
    expect(screen.getAllByText('Payé')).toHaveLength(2);

    const payButtons = screen.getAllByRole('button', { name: 'Payer' });
    expect(payButtons[0]).toBeEnabled();
    expect(payButtons[1]).toBeDisabled();
    expect(payButtons[2]).toBeDisabled();

    fireEvent.click(payButtons[0]);
    expect(onPayLine).toHaveBeenCalledWith(sampleLines[0]);
  });
});