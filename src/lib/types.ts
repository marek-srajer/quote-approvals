import type { Totals } from './money';

export type Status = 'draft' | 'sent' | 'viewed' | 'approved' | 'changes' | 'rejected' | 'expired';

export interface Line { name: string; unit: string; qty: number; price: number; amount: number }

export interface Version {
  id: number; no: number; discount_pct: number; discount_state: 'none' | 'pending' | 'approved' | 'rejected'; discount_note: string;
  sent_at: number | null; viewed_at: number | null; valid_until: number | null; state: string; status: Status;
  customer_comment: string; approved_name: string; decided_at: number | null;
  lines: Line[]; totals: Totals; is_current?: boolean; is_draft?: boolean;
}

export interface HistoryRow { at: number; actor: 'owner' | 'tech' | 'customer'; actor_name: string; action: string; detail: string }

export interface QuoteFull {
  id: number; number: string; author_id: number; author_name: string;
  customer_name: string; customer_email: string; customer_phone: string; site_address: string; note: string; created_at: number;
  status: Status; has_draft: boolean; customer_url_key: string | null;
  current_version: Version | null; draft_version: Version | null; versions: Version[]; vat_pct: number; history: HistoryRow[];
}

export interface QuoteRow {
  id: number; number: string; customer_name: string; author_name: string; status: Status; total: number; has_draft: boolean;
  discount_pending: boolean; discount_pct: number; updated_at: number; created_at: number;
}

export interface Settings { company_name: string; vat_pct: number; valid_days: number; tech_discount_limit: number; lang: string }
export interface PriceItem { id?: number; name: string; unit: string; price: number }
export interface Dashboard { waiting: number; to_edit: number; approved_count: number; approved_total: number; discounts_pending: number }

export interface SendResult { customer_url_key: string; email_preview: { to: string; subject: string; body: string } }

export const customerUrl = (key: string) => `${location.origin}${location.pathname}#/c/${key}`;
