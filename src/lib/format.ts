import type { Lang } from '../i18n';

const group = (n: number, sep: string) => String(Math.trunc(n)).replace(/\B(?=(\d{3})+(?!\d))/g, sep);

/** Whole crowns: cs "12 400 Kč" (non-breaking spaces), en "CZK 12,400". */
export function formatMoney(kc: number, lang: Lang): string {
  const neg = kc < 0 ? '-' : '';
  const a = Math.abs(kc);
  return lang === 'cs' ? `${neg}${group(a, ' ')} Kč` : `${neg}CZK ${group(a, ',')}`;
}

/** Amount in haléře; shows the decimals only when they are not zero. */
export function formatAmount(halere: number, lang: Lang): string {
  if (halere % 100 === 0) return formatMoney(halere / 100, lang);
  const a = Math.abs(halere);
  const dec = String(a % 100).padStart(2, '0');
  const whole = group(Math.floor(a / 100), lang === 'cs' ? ' ' : ',');
  const neg = halere < 0 ? '-' : '';
  return lang === 'cs' ? `${neg}${whole},${dec} Kč` : `${neg}CZK ${whole}.${dec}`;
}

/** Quantity in hundredths -> "1,5" / "1.5". */
export function formatQty(hundredths: number, lang: Lang): string {
  const s = (hundredths / 100).toFixed(2).replace(/\.?0+$/, '');
  return lang === 'cs' ? s.replace('.', ',') : s;
}

export function formatDate(ts: number | null, lang: Lang): string {
  if (!ts) return '';
  const d = new Date(ts * 1000);
  return lang === 'cs'
    ? d.toLocaleDateString('cs-CZ', { day: 'numeric', month: 'numeric', year: 'numeric' })
    : d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
}

export function formatDateTime(ts: number, lang: Lang): string {
  const d = new Date(ts * 1000);
  return `${formatDate(ts, lang)} ${d.toLocaleTimeString(lang === 'cs' ? 'cs-CZ' : 'en-GB', { hour: '2-digit', minute: '2-digit' })}`;
}
