import Async from '../components/Async';
import TotalsTable from '../components/Totals';
import { t, useLang } from '../i18n';
import { formatAmount, formatDate, formatMoney, formatQty } from '../lib/format';
import type { QuoteFull, Settings } from '../lib/types';
import { useApi } from '../lib/useApi';
import { InvalidLink, type CustomerView } from './Customer';

export default function Print({ id, keyStr }: { id?: number; keyStr?: string }) {
  const [lang] = useLang();
  const staff = useApi<QuoteFull>(id ? `quotes/${id}` : null);
  const settings = useApi<Settings>(id ? 'settings' : null);
  const cust = useApi<CustomerView>(keyStr ? `customer/${encodeURIComponent(keyStr)}` : null);

  if (cust.error?.status === 404) return <InvalidLink />;
  const loading = id ? (staff.loading || settings.loading) : cust.loading;
  const error = id ? (staff.error ?? settings.error) : cust.error;
  const reload = id ? staff.reload : cust.reload;

  let doc: { company: string; number: string; name: string; email: string; site: string; vat: number; v: NonNullable<QuoteFull['current_version']> } | null = null;
  if (id && staff.data && settings.data) {
    const v = staff.data.current_version ?? staff.data.draft_version;
    if (v) doc = { company: settings.data.company_name, number: staff.data.number, name: staff.data.customer_name, email: staff.data.customer_email, site: staff.data.site_address, vat: staff.data.vat_pct, v };
  } else if (cust.data) {
    doc = { company: cust.data.company_name, number: cust.data.number, name: cust.data.customer_name, email: '', site: cust.data.site_address, vat: cust.data.vat_pct, v: cust.data.version };
  }
  const back = id ? `#/quotes/${id}` : `#/c/${keyStr}`;

  return (
    <Async loading={loading} error={error} reload={reload}>
      {doc && (
        <div className="sheet">
          <div className="actions noprint">
            <button type="button" className="btn primary" onClick={() => window.print()}>{t('pr_button')}</button>
            <a className="btn" href={back}>{t('pr_back')}</a>
          </div>
          <header className="sheet-head">
            <div className="sheet-company"><span className="mark" aria-hidden="true"><i /><i /><i /><i /></span><strong>{doc.company}</strong></div>
            <div className="muted">{t('app_sub')}</div>
          </header>
          <h1>{t('pr_offer')} {doc.number}</h1>
          <dl className="dl sheet-meta">
            <dt>{t('c_for')}</dt><dd>{doc.name}{doc.email && <><br />{doc.email}</>}</dd>
            {doc.site && <><dt>{t('c_site')}</dt><dd>{doc.site}</dd></>}
            {doc.v.valid_until && <><dt>{t('c_valid')}</dt><dd>{formatDate(doc.v.valid_until, lang)}</dd></>}
            <dt>{t('d_version')}</dt><dd>{doc.v.no}</dd>
          </dl>
          <table className="sheet-table">
            <thead><tr><th>{t('col_item')}</th><th className="num">{t('col_qty')}</th><th className="num">{t('col_price_short')}</th><th className="num">{t('col_line')}</th></tr></thead>
            <tbody>
              {doc.v.lines.map((l, i) => (
                <tr key={i}>
                  <td>{l.name}</td><td className="num">{formatQty(l.qty, lang)} {l.unit}</td>
                  <td className="num">{formatMoney(l.price, lang)}</td><td className="num">{formatAmount(l.amount, lang)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <div className="sheet-totals"><TotalsTable totals={doc.v.totals} vatPct={doc.vat} discountPct={doc.v.discount_pct} /></div>
          <p className="muted" style={{ fontSize: 12 }}>{t('pr_vat_note')}</p>
          <div className="signature">
            <div><span>{t('pr_date')}</span></div>
            <div><span>{t('pr_signature')}</span></div>
          </div>
        </div>
      )}
    </Async>
  );
}
