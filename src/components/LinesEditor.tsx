import { t, useLang } from '../i18n';
import { formatAmount } from '../lib/format';
import { parseQty } from '../lib/money';
import type { PriceItem } from '../lib/types';

export interface EditLine { uid: number; name: string; unit: string; qty: string; price: string }

let counter = 0;
export const newLine = (p?: Partial<EditLine>): EditLine => ({ uid: ++counter, name: '', unit: '', qty: '1', price: '', ...p });

interface Props {
  lines: EditLine[];
  amounts: number[];
  prices: PriceItem[];
  errors: Record<string, string>;
  disabled: boolean;
  onChange: (l: EditLine[]) => void;
}

export default function LinesEditor({ lines, amounts, prices, errors, disabled, onChange }: Props) {
  const [lang] = useLang();
  const set = (i: number, patch: Partial<EditLine>) => onChange(lines.map((l, j) => (j === i ? { ...l, ...patch } : l)));
  const move = (i: number, d: number) => {
    const j = i + d;
    if (j < 0 || j >= lines.length) return;
    const c = [...lines];
    [c[i], c[j]] = [c[j], c[i]];
    onChange(c);
  };
  const qtyErr = (l: EditLine, i: number) => errors[`lines.${i}.qty`] || (parseQty(l.qty) === null ? t('err_qty') : '');
  const priceErr = (l: EditLine, i: number) => errors[`lines.${i}.price`] || (/^\d{1,8}$/.test(l.price.trim()) ? '' : t('err_price'));

  return (
    <div>
      <div className="tablewrap">
        <table className="lines stack">
          <thead>
            <tr>
              <th className="c-name">{t('col_item')}</th><th className="c-qty">{t('col_qty')}</th><th className="c-unit">{t('col_unit')}</th>
              <th className="c-price num">{t('col_price_short')}</th><th className="c-amt num">{t('col_line')}</th><th className="c-act" />
            </tr>
          </thead>
          <tbody>
            {lines.map((l, i) => (
              <tr key={l.uid}>
                <td className="c-name" data-label={t('col_item')}>
                  <input value={l.name} disabled={disabled} maxLength={160} aria-label={t('col_item')} className={errors[`lines.${i}.name`] ? 'invalid' : ''}
                    onChange={(e) => set(i, { name: e.target.value })} />
                  {errors[`lines.${i}.name`] && <span className="fielderr">{errors[`lines.${i}.name`]}</span>}
                </td>
                <td className="c-qty" data-label={t('col_qty')}>
                  <input value={l.qty} disabled={disabled} inputMode="decimal" aria-label={t('col_qty')} className={qtyErr(l, i) ? 'invalid' : ''}
                    onChange={(e) => set(i, { qty: e.target.value })} />
                  {qtyErr(l, i) && <span className="fielderr">{qtyErr(l, i)}</span>}
                </td>
                <td className="c-unit" data-label={t('col_unit')}>
                  <input value={l.unit} disabled={disabled} maxLength={20} aria-label={t('col_unit')} onChange={(e) => set(i, { unit: e.target.value })} />
                </td>
                <td className="c-price num" data-label={t('col_price_short')}>
                  <input value={l.price} disabled={disabled} inputMode="numeric" aria-label={t('col_price')} className={priceErr(l, i) ? 'invalid' : ''}
                    onChange={(e) => set(i, { price: e.target.value })} />
                  {priceErr(l, i) && <span className="fielderr">{priceErr(l, i)}</span>}
                </td>
                <td className="c-amt num" data-label={t('col_line')}>{formatAmount(amounts[i] ?? 0, lang)}</td>
                <td className="c-act">
                  <button type="button" className="btn small" disabled={disabled || i === 0} onClick={() => move(i, -1)} aria-label={t('move_up')}>↑</button>{' '}
                  <button type="button" className="btn small" disabled={disabled || i === lines.length - 1} onClick={() => move(i, 1)} aria-label={t('move_down')}>↓</button>{' '}
                  <button type="button" className="btn small danger" disabled={disabled} onClick={() => onChange(lines.filter((_, j) => j !== i))}>{t('remove')}</button>
                </td>
              </tr>
            ))}
            {lines.length === 0 && <tr><td colSpan={6} className="muted">{t('err_lines_required')}</td></tr>}
          </tbody>
        </table>
      </div>
      {errors.lines && <span className="fielderr">{errors.lines}</span>}
      <div className="addrow">
        <select aria-label={t('add_price')} value="" disabled={disabled}
          onChange={(e) => {
            const p = prices[Number(e.target.value)];
            if (p) onChange([...lines, newLine({ name: p.name, unit: p.unit, price: String(p.price) })]);
          }}>
          <option value="">{t('add_pick')}</option>
          {prices.map((p, i) => <option key={i} value={i}>{p.name} ({p.unit})</option>)}
        </select>
        <button type="button" className="btn" disabled={disabled} onClick={() => onChange([...lines, newLine()])}>{t('add_custom')}</button>
      </div>
    </div>
  );
}
