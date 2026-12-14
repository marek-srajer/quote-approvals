import { describe, expect, it } from 'vitest';
import cases from '../../shared/money-cases.json';
import { parseQty, totals } from './money';

describe('parseQty', () => {
  for (const [input, want] of cases.parse as [string, number | null][]) {
    it(`'${input}' -> ${want}`, () => expect(parseQty(input)).toBe(want));
  }
});

describe('totals', () => {
  for (const c of cases.totals) {
    it(c.name, () => {
      const lines = c.lines.map((l) => ({ qty: parseQty(l.qty)!, price: l.price }));
      expect(totals(lines, c.discount, c.vat)).toMatchObject(c.expect);
    });
  }
});
