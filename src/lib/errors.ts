import { ApiError } from './api';
import { t, type Dict } from '../i18n';

const FIELD: Record<string, keyof Dict> = { required: 'err_required', too_long: 'err_too_long', invalid: 'err_invalid' };

/** Message for a field-level validation error (422 with a field name). */
export function fieldText(e: ApiError): string {
  const f = e.field ?? '';
  if (/\.qty$/.test(f)) return t('err_qty');
  if (/\.price$/.test(f)) return t('err_price');
  if (f === 'discount_pct') return t('err_percent');
  if (f === 'customer_email') return e.code === 'required' ? t('err_email_required') : t('err_email');
  if (f === 'lines') return t('err_lines_required');
  return t(FIELD[e.code] ?? 'err_invalid');
}

/** Message for any failed request that is not a field error. */
export function errText(e: unknown): string {
  if (e instanceof ApiError) {
    if (e.status === 0) return t('e_network');
    const key = `e_${e.code}` as keyof Dict;
    try { const s = t(key); if (s) return s; } catch { /* fall through */ }
    if (e.field) return fieldText(e);
    return t('e_server');
  }
  return t('e_server');
}
