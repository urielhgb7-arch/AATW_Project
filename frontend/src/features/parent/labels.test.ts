import { describe, expect, it } from 'vitest';
import type { Payment, StudentFee } from './api';
import { childName, hasReceipt, isOpen, nextDue } from './labels';

const fee = (id: number, due_date: string | null, remaining: number, status: StudentFee['status']): StudentFee => ({
  id,
  enrollment_id: 12,
  label: `Frais ${id}`,
  due_date,
  amount_due: 100000,
  amount_paid: 100000 - remaining,
  remaining,
  status,
});

describe('US-31 — prochaine échéance', () => {
  it('prend la ligne à régler dont la date est la plus proche', () => {
    const lines = [fee(3, '2027-01-05', 100000, 'pending'), fee(2, '2026-10-05', 100000, 'overdue'), fee(1, '2026-09-07', 0, 'paid')];
    expect(nextDue(lines)?.id).toBe(2);
  });

  it('ignore les frais réglés, exonérés ou sans date', () => {
    const lines = [fee(1, '2026-09-07', 0, 'paid'), fee(2, '2026-10-05', 5000, 'waived'), fee(3, null, 5000, 'pending')];
    expect(nextDue(lines)).toBeUndefined();
  });

  it('renvoie rien sans ligne', () => {
    expect(nextDue([])).toBeUndefined();
  });

  it('un frais est à régler s’il reste un montant, sauf exonération', () => {
    expect(isOpen(fee(1, null, 1, 'partial'))).toBe(true);
    expect(isOpen(fee(2, null, 0, 'paid'))).toBe(false);
    expect(isOpen(fee(3, null, 10, 'waived'))).toBe(false);
  });
});

describe('US-31 — reçus et noms', () => {
  const payment = (status: Payment['status'], receipt_number: string | null): Payment => ({ uuid: 'u', status, receipt_number });

  it('un reçu n’existe que pour un paiement réussi qui porte un numéro', () => {
    expect(hasReceipt(payment('succeeded', '2026-000154'))).toBe(true);
    expect(hasReceipt(payment('succeeded', null))).toBe(false);
    expect(hasReceipt(payment('pending', null))).toBe(false);
    expect(hasReceipt(payment('failed', null))).toBe(false);
  });

  it('nomme l’enfant, ou à défaut l’inscription', () => {
    expect(childName({ id: 12, student: { first_name: 'Sènami', last_name: 'Houénou', birth_date: '2013-01-01', gender: 'F' } })).toBe('Sènami Houénou');
    expect(childName({ id: 12 })).toBe('Élève n° 12');
  });
});
