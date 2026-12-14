import { useState } from 'react';
import Async from '../components/Async';
import { t, useLang } from '../i18n';
import { api } from '../lib/api';
import { errText } from '../lib/errors';
import { formatMoney } from '../lib/format';
import { useSession } from '../lib/session';
import type { QuoteRow, Settings } from '../lib/types';
import { useApi } from '../lib/useApi';

export default function Discounts() {
  const [lang] = useLang();
  const { role } = useSession();
  const list = useApi<QuoteRow[]>('quotes?state=discount_pending');
  const settings = useApi<Settings>('settings');
  const [notes, setNotes] = useState<Record<number, string>>({});
  const [busy, setBusy] = useState(0);
  const [err, setErr] = useState('');

  if (role !== 'owner') return <p className="notice">{t('e_forbidden')}</p>;

  const decide = async (id: number, approve: boolean) => {
    if (busy) return;
    setBusy(id);
    setErr('');
    try { await api.send('POST', `quotes/${id}/discount`, { approve, note: notes[id] ?? '' }); }
    catch (e) { setErr(errText(e)); }
    finally { setBusy(0); list.reload(); }
  };

  return (
    <>
      <h1>{t('x_title')}</h1>
      <p className="muted">{t('x_lead')}</p>
      {err && <p className="error" role="alert">{err}</p>}
      <Async loading={list.loading && !list.data} error={list.error} reload={list.reload}>
        {list.data && list.data.length === 0 && <p className="info">{t('x_empty')}</p>}
        {(list.data ?? []).map((r) => (
          <div className="panel" key={r.id}>
            <div className="twocol">
              <div>
                <strong><a href={`#/quotes/${r.id}`}>{r.number}</a></strong> – {r.customer_name}
                <dl className="dl" style={{ marginTop: 8 }}>
                  <dt>{t('col_author')}</dt><dd>{r.author_name}</dd>
                  <dt>{t('x_discount')}</dt><dd>{r.discount_pct} % ({t('x_limit')} {settings.data?.tech_discount_limit ?? '–'} %)</dd>
                  <dt>{t('col_amount')}</dt><dd>{formatMoney(r.total, lang)}</dd>
                </dl>
              </div>
              <div>
                <label className="field"><span>{t('x_note')}</span>
                  <textarea maxLength={2000} value={notes[r.id] ?? ''} onChange={(e) => setNotes({ ...notes, [r.id]: e.target.value })} />
                </label>
                <div className="actions">
                  <button type="button" className="btn primary" disabled={busy !== 0} onClick={() => decide(r.id, true)}>{t('x_approve')}</button>
                  <button type="button" className="btn danger" disabled={busy !== 0} onClick={() => decide(r.id, false)}>{t('x_reject')}</button>
                </div>
              </div>
            </div>
          </div>
        ))}
      </Async>
    </>
  );
}
