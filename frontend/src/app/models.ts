export interface User {
  id: number;
  email: string;
  name: string;
}

export interface LoginResponse {
  token: string;
  token_type: string;
  expires_in: number;
  user: User;
}

export interface BookingRecord {
  id: number;
  hotel: string;
  lead_time: number;
  arrival_date: string;
  adr: number;
  is_canceled: number | null;
}

export interface BookingRecordDetail extends BookingRecord {
  features: Record<string, string | number>;
}

export interface RecordPage {
  items: BookingRecord[];
  page: number;
  per_page: number;
  total: number;
}

/** The paper's value-aware rule: each booking has its own probability threshold. */
export interface ValueDecision {
  act: boolean;
  threshold: number;
  booking_value: number;
  revenue_at_risk: number;
  constant_rule: { act: boolean; threshold: number } | null;
  r: number;
  k: number;
}

export interface PredictionResult {
  id: number;
  record_id: number | null;
  prediction: number;
  label: string;
  decision: ValueDecision;
  probabilities: { not_canceled: number; canceled: number };
  disclaimer: string;
}

export interface PredictionHistoryItem {
  id: number;
  record_id: number | null;
  prediction: number;
  probabilities: { not_canceled: number; canceled: number };
  created_at: string;
}
