import { useEffect, useState } from 'react';
import Async from '../components/Async';
import StatusBadge from '../components/StatusBadge';
import { t, useLang, type Dict } from '../i18n';
import { api, ApiError } from '../lib/api';
import { formatDate, formatMoney } from '../lib/format';
import { navigate } from '../lib/router';
import { useSession } from '../lib/session';
import type { Dashboard as Dash, QuoteRow, Status } from '../lib/types';
import { useApi } from '../lib/useApi';

const STATES: Status[] = ['draft', 'sent', 'viewed', 'changes', 'approved', 'rejected', 'expired'];

export default function Dashboard() {
  const [lang] = useLang();
  const { role } = useSession();
  const dash = useApi<Dash>('dashboard');
  const [state, setState] = useState('');
  const [search, setSearch] = useState('');
  const [rows, setRows] = useState<QuoteRow[] | null>(null);
  const [error, setError] = useState<ApiError | null>(null);

  useEffect(() => {
    let live = true;
    const qs = new URLSearchParams();
    if (state) qs.set('state', state);
    if (search.trim()) qs.set('q', search.trim());
    api.get<QuoteRow[]>(`quotes${qs.toString() ? '?' + qs : ''}`).then(
      (r) => { if (live) { setRows(r); setError(null); } },
      (e: ApiError) => { if (live) setError(e); },
    );
    return () => { live = false; };
  }, [state, search]);

  const d = dash.data;
  return (
    <>
      <h1>{t('nav_overview')}</h1>
      {d && (
        <div className="stats">
          <div><span className="v">{d.waiting}</span><span className="l">{t('dash_waiting')}</span></div>
          <div><span className="v">{d.to_edit}</span><span className="l">{t('dash_to_edit')}</span></div>
          <div><span className="v">{formatMoney(d.approved_total, lang)}</span><span className="l">{t('dash_approved')} ({d.approved_count})</span></div>
          {role === 'owner' && <div><span className="v">{d.discounts_pending}</span><span className="l"><a href="#/discounts">{t('dash_discounts')}</a></span></div>}
        </div>
      )}
      <div className="filters">
        <input type="search" placeholder={t('search_ph')} aria-label={t('search_ph')} value={search} onChange={(e) => setSearch(e.target.value)} />
        <select aria-label={t('col_status')} value={state} onChange={(e) => setState(e.target.value)}>
          <option value="">{t('status_all')}</option>
          {STATES.map((s) => <option key={s} value={s}>{t(`status_${s}` as keyof Dict)}</option>)}
        </select>
        <span className="grow" />
        <a className="btn primary" href="#/quotes/new">{t('nav_new')}</a>
      </div>
      <Async loading={rows === null && !error} error={error} reload={() => setSearch((s) => s + '')}>
        <div className="tablewrap">
          <table className="stack">
            <thead>
              <tr>
                <th>{t('col_number')}</th><th>{t('col_customer')}</th><th>{t('col_status')}</th>
                {role === 'owner' && <th>{t('col_author')}</th>}
                <th className="num">{t('col_amount')}</th><th className="num">{t('col_updated')}</th>
              </tr>
            </thead>
            <tbody>
              {(rows ?? []).map((r) => (
                <tr key={r.id} className="click" onClick={() => navigate(`/quotes/${r.id}`)}>
                  <td data-label={t('col_number')}><a className="rowlink" href={`#/quotes/${r.id}`}>{r.number}</a></td>
                  <td data-label={t('col_customer')}>{r.customer_name}</td>
                  <td data-label={t('col_status')}>
                    <StatusBadge status={r.status} />
                    {r.has_draft && <span className="sub">{t('has_draft')}</span>}
                    {r.discount_pending && <span className="sub">{t('discount_waiting')}</span>}
                  </td>
                  {role === 'owner' && <td data-label={t('col_author')}>{r.author_name}</td>}
                  <td className="num" data-label={t('col_amount')}>{formatMoney(r.total, lang)}</td>
                  <td className="num" data-label={t('col_updated')}>{formatDate(r.updated_at, lang)}</td>
                </tr>
              ))}
              {rows && rows.length === 0 && <tr><td colSpan={6} className="muted">{t('empty_list')}</td></tr>}
            </tbody>
          </table>
        </div>
      </Async>
    </>
  );
}
