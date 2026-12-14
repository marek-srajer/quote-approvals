import { useEffect, useState } from 'react';
import LinesTable from '../components/VersionTable';
import StatusBadge from '../components/StatusBadge';
import { t, useLang } from '../i18n';
import { api, ApiError } from '../lib/api';
import { errText, fieldText } from '../lib/errors';
import { formatDate, formatMoney } from '../lib/format';
import type { Status, Version } from '../lib/types';
import { useApi } from '../lib/useApi';

export interface CustomerView {
  company_name: string; lang: string; number: string; customer_name: string; site_address: string;
  status: Status; vat_pct: number; can_decide: boolean; version: Version; previous: Version[];
}

type Mode = 'approve' | 'changes' | 'reject' | null;

export function InvalidLink() {
  return (
    <section className="entry">
      <h1>{t('c_invalid_title')}</h1>
      <p className="lead">{t('c_invalid_text')}</p>
      <a className="btn primary" href="#/">{t('c_invalid_back')}</a>
    </section>
  );
}

export default function Customer({ keyStr }: { keyStr: string }) {
  const [lang] = useLang();
  const q = useApi<CustomerView>(`customer/${encodeURIComponent(keyStr)}`);
  const [mode, setMode] = useState<Mode>(null);
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const [prev, setPrev] = useState<number | null>(null);

  useEffect(() => {
    if (!mode) return;
    const f = (e: KeyboardEvent) => { if (e.key === 'Escape' && !busy) setMode(null); };
    addEventListener('keydown', f);
    return () => removeEventListener('keydown', f);
  }, [mode, busy]);

  if (q.error && q.error.status === 404) return <InvalidLink />;
  const d = q.data;
  if (!d) return q.error ? <p className="error" role="alert">{errText(q.error)}</p> : <p className="muted">{t('loading')}</p>;

  const open = (m: Mode) => { setMode(m); setText(''); setErr(''); };
  const decide = async () => {
    if (busy || !mode) return;
    setBusy(true);
    setErr('');
    try {
      await api.send('POST', `customer/${encodeURIComponent(keyStr)}/decide`, { decision: mode, text });
      setMode(null);
      q.reload();
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) setErr(mode === 'approve' ? t('err_required') : fieldText(e));
      else { setErr(errText(e)); if (e instanceof ApiError && e.status === 409) { setMode(null); q.reload(); } }
    } finally { setBusy(false); }
  };

  const old = prev !== null ? d.previous.find((v) => v.id === prev) : undefined;
  const v = old ?? d.version;
  const done = d.status === 'approved' ? t('c_done_approved') : d.status === 'changes' ? t('c_done_changes') : d.status === 'rejected' ? t('c_done_rejected') : '';

  return (
    <article>
      {old && (
        <div className="info">
          {t('c_previous_view')} <button type="button" className="linkbtn" style={{ color: 'var(--accent)', padding: 0 }} onClick={() => setPrev(null)}>{t('c_to_current')}</button>
        </div>
      )}
      <p className="muted" style={{ marginBottom: 2 }}>{d.company_name}</p>
      <h1>{t('pr_offer')} {d.number} <StatusBadge status={old ? old.status : d.status} /></h1>
      <div className="panel">
        <dl className="dl">
          <dt>{t('c_for')}</dt><dd>{d.customer_name}</dd>
          {d.site_address && <><dt>{t('c_site')}</dt><dd>{d.site_address}</dd></>}
          <dt>{t('d_version')}</dt><dd>{v.no}</dd>
          {v.valid_until && <><dt>{t('c_valid')}</dt><dd>{formatDate(v.valid_until, lang)}</dd></>}
        </dl>
      </div>
      <LinesTable v={v} vat={d.vat_pct} />

      {!old && (
        <>
          {d.can_decide && (
            <div className="actions">
              <button type="button" className="btn primary" onClick={() => open('approve')}>{t('c_approve')}</button>
              <button type="button" className="btn" onClick={() => open('changes')}>{t('c_changes')}</button>
              <button type="button" className="btn danger" onClick={() => open('reject')}>{t('c_reject')}</button>
            </div>
          )}
          {d.status === 'expired' && <p className="notice">{t('c_expired')}</p>}
          {done && <p className="info"><strong>{done}</strong>{d.version.approved_name && <><br />{t('c_approved_as')}: {d.version.approved_name}</>}
            {d.version.customer_comment && <><br />{t('c_your_comment')}:<span className="quote">{d.version.customer_comment}</span></>}</p>}
        </>
      )}
      <div className="actions"><a className="btn small" href={`#/c/${keyStr}/print`}>{t('d_print')}</a></div>

      {d.previous.length > 0 && (
        <>
          <h2>{t('c_previous')}</h2>
          <div className="tablewrap">
            <table className="stack">
              <tbody>
                {d.previous.map((p) => (
                  <tr key={p.id}>
                    <td data-label={t('d_version')}>{t('c_version_of', { n: p.no })}</td>
                    <td data-label={t('d_sent_at')}>{formatDate(p.sent_at, lang)}</td>
                    <td className="num" data-label={t('col_amount')}>{formatMoney(p.totals.total, lang)}</td>
                    <td className="num"><button type="button" className="btn small" disabled={p.id === prev} onClick={() => setPrev(p.id)}>{t('d_open')}</button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}

      {mode && (
        <div className="overlay" role="dialog" aria-modal="true" aria-labelledby="dlg-h">
          <div className="dialog">
            <h2 id="dlg-h">{t(mode === 'approve' ? 'c_approve_title' : mode === 'changes' ? 'c_changes_title' : 'c_reject_title')}</h2>
            <p className="muted">{mode === 'approve' ? t('c_approve_text') : mode === 'reject' ? t('c_reject_text') : ''}</p>
            {mode === 'approve' ? (
              <label className="field"><span>{t('c_name')}</span>
                <input autoFocus value={text} maxLength={120} className={err ? 'invalid' : ''} onChange={(e) => setText(e.target.value)} />
              </label>
            ) : (
              <label className="field"><span>{mode === 'changes' ? t('c_changes_ph') : t('c_your_comment')}</span>
                <textarea autoFocus value={text} maxLength={2000} className={err ? 'invalid' : ''} onChange={(e) => setText(e.target.value)} />
              </label>
            )}
            {err && <span className="fielderr" role="alert">{err}</span>}
            <div className="actions">
              <button type="button" className={`btn ${mode === 'reject' ? 'danger' : 'primary'}`} disabled={busy} onClick={decide}>
                {t(mode === 'approve' ? 'c_confirm' : mode === 'changes' ? 'c_changes_send' : 'c_reject_send')}
              </button>
              <button type="button" className="btn" disabled={busy} onClick={() => setMode(null)}>{t('c_back')}</button>
            </div>
          </div>
        </div>
      )}
    </article>
  );
}
