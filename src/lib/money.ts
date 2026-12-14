export interface Totals {
  lines: number[];
  subtotal: number;
  discount: number;
  base: number;
  vat: number;
  total: number;
}

/** Integer division rounded half up (non-negative values). */
const div = (n: number, d: number) => Math.floor((2 * n + d) / (2 * d));

/** "1,5" -> 150 (hundredths); null when invalid (max 2 decimals, 0 < x <= 99999). */
export function parseQty(s: string): number | null {
  const m = /^(\d{1,6})(?:[.,](\d{1,2}))?$/.exec(s.trim());
  if (!m) return null;
  const v = Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0'));
  return v > 0 && v <= 9999900 ? v : null;
}

/** qty in hundredths, price in CZK; subtotal/discount/lines in haléře, base/vat/total in CZK. */
export function totals(lines: { qty: number; price: number }[], discountPct: number, vatPct: number): Totals {
  const out = lines.map((l) => l.qty * l.price);
  const subtotal = out.reduce((a, b) => a + b, 0);
  const discount = div(subtotal * discountPct, 100);
  const base = div(subtotal - discount, 100);
  const vat = div(base * vatPct, 100);
  return { lines: out, subtotal, discount, base, vat, total: base + vat };
}
