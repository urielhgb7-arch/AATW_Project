import type { FeeSchedule } from './api';

export interface SummaryLine {
  key: number;
  label: string;
  amount: number;
  kind: 'registration' | 'tuition' | 'general';
  optional: boolean;
}

/** Frais généraux facultatifs proposés en cases à cocher (kind = general, is_mandatory = false). */
export function optionalSchedules(schedules: FeeSchedule[]): FeeSchedule[] {
  return schedules.filter((schedule) => schedule.fee_type?.kind === 'general' && !schedule.fee_type.is_mandatory);
}

const ORDER = { registration: 0, tuition: 1, general: 2 } as const;

/** Frais de l'inscription : tout ce qui est obligatoire, plus les facultatifs cochés. Le total est en FCFA entiers. */
export function buildSummary(schedules: FeeSchedule[], chosenFeeTypeIds: number[]): { lines: SummaryLine[]; total: number } {
  const lines: SummaryLine[] = [];
  for (const schedule of schedules) {
    const type = schedule.fee_type;
    if (!type) continue;
    const optional = type.kind === 'general' && !type.is_mandatory;
    if (optional && !chosenFeeTypeIds.includes(schedule.fee_type_id)) continue;
    lines.push({ key: schedule.id ?? schedule.fee_type_id, label: type.label, amount: schedule.amount, kind: type.kind, optional });
  }
  lines.sort((a, b) => ORDER[a.kind] - ORDER[b.kind] || Number(a.optional) - Number(b.optional) || a.label.localeCompare(b.label, 'fr'));
  return { lines, total: lines.reduce((sum, line) => sum + line.amount, 0) };
}
