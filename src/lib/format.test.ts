import { describe, expect, it } from 'vitest';
import { formatAmount, formatMoney, formatQty } from './format';

describe('format', () => {
  it('money cs uses grouped non-breaking spaces', () => expect(formatMoney(12400, 'cs')).toBe('12 400 Kč'));
  it('money en', () => expect(formatMoney(12400, 'en')).toBe('CZK 12,400'));
  it('small and big amounts', () => {
    expect(formatMoney(0, 'cs')).toBe('0 Kč');
    expect(formatMoney(1234567, 'en')).toBe('CZK 1,234,567');
  });
  it('amount keeps haléře only when present', () => {
    expect(formatAmount(52500, 'cs')).toBe('525 Kč');
    expect(formatAmount(33033, 'cs')).toBe('330,33 Kč');
    expect(formatAmount(33033, 'en')).toBe('CZK 330.33');
  });
  it('quantity', () => {
    expect(formatQty(150, 'cs')).toBe('1,5');
    expect(formatQty(200, 'en')).toBe('2');
    expect(formatQty(33, 'en')).toBe('0.33');
  });
});
