import { describe, expect, it } from 'vitest';
import type { FeeSchedule } from './api';
import { buildSummary, optionalSchedules } from './summary';

const schedule = (id: number, label: string, kind: 'registration' | 'tuition' | 'general', is_mandatory: boolean, amount: number): FeeSchedule => ({
  id,
  fee_type_id: id,
  level: '6e',
  academic_year_id: 1,
  amount,
  fee_type: { id, code: label.toUpperCase(), label, kind, is_mandatory },
});

const schedules = [
  schedule(4, 'Cantine', 'general', false, 45000),
  schedule(2, 'Scolarité', 'tuition', true, 235000),
  schedule(5, 'Transport', 'general', false, 30000),
  schedule(1, 'Inscription', 'registration', true, 35000),
  schedule(3, 'Assurance', 'general', true, 25000),
];

describe('US-20 — récapitulatif', () => {
  it('propose en cases à cocher les seuls frais généraux facultatifs', () => {
    expect(optionalSchedules(schedules).map((item) => item.fee_type?.label)).toEqual(['Cantine', 'Transport']);
  });

  it('compte les frais obligatoires sans aucun facultatif coché', () => {
    const { lines, total } = buildSummary(schedules, []);
    expect(lines.map((line) => line.label)).toEqual(['Inscription', 'Scolarité', 'Assurance']);
    expect(total).toBe(295000);
  });

  it('ajoute les facultatifs cochés, après les obligatoires', () => {
    const { lines, total } = buildSummary(schedules, [4]);
    expect(lines.map((line) => line.label)).toEqual(['Inscription', 'Scolarité', 'Assurance', 'Cantine']);
    expect(lines.at(-1)?.optional).toBe(true);
    expect(total).toBe(340000);
  });

  it('ignore un facultatif coché qui n’existe pas pour ce niveau', () => {
    expect(buildSummary(schedules, [99]).total).toBe(295000);
  });

  it('renvoie un total nul sans barème', () => {
    expect(buildSummary([], [4])).toEqual({ lines: [], total: 0 });
  });
});
