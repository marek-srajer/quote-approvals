import TotalsTable from './Totals';
import { t, useLang } from '../i18n';
import { formatAmount, formatMoney, formatQty } from '../lib/format';
import type { Version } from '../lib/types';

export default function LinesTable({ v, vat }: { v: Version; vat: number }) {
  const [lang] = useLang();
  return (
    <>
      <div className="tablewrap">
        <table className="stack">
          <thead><tr><th>{t('col_item')}</th><th className="num">{t('col_qty')}</th><th className="num">{t('col_price_short')}</th><th className="num">{t('col_line')}</th></tr></thead>
          <tbody>
            {v.lines.map((l, i) => (
              <tr key={i}>
                <td data-label={t('col_item')}>{l.name}</td>
                <td className="num" data-label={t('col_qty')}>{formatQty(l.qty, lang)} {l.unit}</td>
                <td className="num" data-label={t('col_price_short')}>{formatMoney(l.price, lang)}</td>
                <td className="num" data-label={t('col_line')}>{formatAmount(l.amount, lang)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <div style={{ marginTop: 12 }}><TotalsTable totals={v.totals} vatPct={vat} discountPct={v.discount_pct} /></div>
    </>
  );
}
