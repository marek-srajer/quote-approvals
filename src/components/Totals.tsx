import { t, useLang } from '../i18n';
import { formatAmount, formatMoney } from '../lib/format';
import type { Totals } from '../lib/money';

export default function TotalsTable({ totals, vatPct, discountPct }: { totals: Totals; vatPct: number; discountPct: number }) {
  const [lang] = useLang();
  return (
    <table className="totals">
      <tbody>
        <tr><td>{t('t_subtotal')}</td><td className="num">{formatAmount(totals.subtotal, lang)}</td></tr>
        {discountPct > 0 && <tr><td>{t('t_discount')} {discountPct} %</td><td className="num">−{formatAmount(totals.discount, lang)}</td></tr>}
        <tr><td>{t('t_base')}</td><td className="num">{formatMoney(totals.base, lang)}</td></tr>
        <tr><td>{t('t_vat')} {vatPct} %</td><td className="num">{formatMoney(totals.vat, lang)}</td></tr>
        <tr className="sum"><td>{t('t_total')}</td><td className="num">{formatMoney(totals.total, lang)}</td></tr>
      </tbody>
    </table>
  );
}
