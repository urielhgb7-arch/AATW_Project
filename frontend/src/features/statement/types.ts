export type StudentFeeStatus = 'pending' | 'partial' | 'paid' | 'overdue' | 'waived';

export interface FeeTypeInfo {
  id: number;
  code: string;
  label: string;
  kind: 'registration' | 'tuition' | 'general';
  is_mandatory: boolean;
}

export interface StudentFeeLine {
  id: number;
  enrollment_id: number;
  fee_type: FeeTypeInfo;
  label: string;
  installment_rank: number | null;
  amount_due: number;
  amount_paid: number;
  remaining: number;
  due_date: string | null;
  status: StudentFeeStatus;
}

export interface StatementTotals {
  due: number;
  paid: number;
  remaining: number;
  overdue: number;
}

export interface StatementEnrollmentSummary {
  id: number;
  status: 'pending' | 'confirmed' | 'cancelled';
  balance: number;
  student?: {
    first_name: string;
    last_name: string;
    matricule?: string;
  };
  class?: {
    name: string;
    level: string;
  };
}

export interface StatementResponse {
  enrollment: StatementEnrollmentSummary;
  lines: StudentFeeLine[];
  totals: StatementTotals;
}