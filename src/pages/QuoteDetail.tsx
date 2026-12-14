import { useState } from 'react';
import Async from '../components/Async';
import SendDialog from '../components/SendDialog';
import StatusBadge from '../components/StatusBadge';
import LinesTable from '../components/VersionTable';
import { t, useLang, type Dict } from '../i18n';
import { api } from '../lib/api';
import { errText } from '../lib/errors';
import { formatDate, formatDateTime, formatMoney } from '../lib/format';
import { navigate } from '../lib/router';
import { customerUrl, type QuoteFull, type SendResult } from '../lib/types';
import { useApi } from '../lib/useApi';

export default function QuoteDetail({ id }: { id: number }) {
  const [lang] = useLang();
  const q = useApi<QuoteFull>(`quotes/${id}`);
  const [shown, setShown] = useState<number | null>(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const [sent, setSent] = useState<SendResult | null>(null);

  const act = async (fn: () => Promise<void>) => {
    if (busy) return;
    setBusy(true);
    setErr('');
    try { await fn(); } catch (e) { setErr(errText(e)); q.reload(); } finally { setBusy(false); }
  };

  const d = q.data;
  const locked = d ? d.status === 'approved' || d.status === 'rejected' : false;
  const view = d ? (d.versions.find((v) => v.id === shown) ?? d.current_version ?? d.draft_version) : null;
  const url = d?.customer_url_key ? customerUrl(d.customer_url_key) : '';

  return (
    <Async loading={q.loading && !d} error={q.error} reload={q.reload}>
      {d && view && (
        <>
          <p><a href="#/quotes">← {t('d_back')}</a></p>
          <h1>{d.number} <StatusBadge status={d.status} /></h1>
          {d.has_draft && <p className="info">{t('has_draft')}</p>}
          <div className="actions">
            {!locked && <a className="btn primary" href={`#/quotes/${id}/edit`}>{d.current_version ? t('d_new_version') : t('d_edit')}</a>}
            {d.draft_version && !locked && (
              <button type="button" className="btn" disabled={busy}
                onClick={() => act(async () => { setSent(await api.send<SendResult>('POST', `quotes/${id}/send`)); })}>{t('send')}</button>
            )}
            <button type="button" className="btn" disabled={busy} onClick={() => act(async () => { const r = await api.send<{ id: number }>('POST', `quotes/${id}/copy`); navigate(`/quotes/${r.id}`); })}>{t('d_copy')}</button>
            <a className="btn" href={`#/quotes/${id}/print`}>{t('d_print')}</a>
          </div>
          {err && <p className="error" role="alert">{err}</p>}

          <div className="twocol">
            <div className="panel">
              <dl className="dl">
                <dt>{t('d_customer')}</dt><dd>{d.customer_name}</dd>
                <dt>{t('f_email')}</dt><dd>{d.customer_email || '–'}</dd>
                <dt>{t('f_phone')}</dt><dd>{d.customer_phone || '–'}</dd>
                <dt>{t('f_address')}</dt><dd>{d.site_address || '–'}</dd>
                {d.note && <><dt>{t('f_note')}</dt><dd>{d.note}</dd></>}
                <dt>{t('d_author')}</dt><dd>{d.author_name}</dd>
              </dl>
            </div>
            <div className="panel">
              <dl className="dl">
                <dt>{t('d_version')}</dt><dd>{view.no}{view.is_current ? ` (${t('d_current')})` : view.is_draft ? ` (${t('d_draft')})` : ` (${t('d_older')})`}</dd>
                {view.sent_at && <><dt>{t('d_sent_at')}</dt><dd>{formatDate(view.sent_at, lang)}</dd></>}
                {view.valid_until && <><dt>{t('d_valid_until')}</dt><dd>{formatDate(view.valid_until, lang)}</dd></>}
                {view.discount_pct > 0 && <><dt>{t('d_discount')}</dt><dd>{view.discount_pct} % – {t(`ds_${view.discount_state}` as keyof Dict)}{view.discount_note ? ` (${view.discount_note})` : ''}</dd></>}
                {view.approved_name && <><dt>{t('d_approved_by')}</dt><dd>{view.approved_name}</dd></>}
              </dl>
              {url && (
                <label className="field" style={{ marginTop: 12 }}><span>{t('d_link')}</span>
                  <div className="linkbox">
                    <input readOnly value={url} onFocus={(e) => e.currentTarget.select()} />
                    <a className="btn" href={url} target="_blank" rel="noopener">{t('d_open_customer')}</a>
                  </div>
                </label>
              )}
            </div>
          </div>

          {view.customer_comment && (
            <div className="panel"><strong>{t('d_comment')}</strong><div className="quote">{view.customer_comment}</div></div>
          )}

          <h2>{t('sec_lines')}</h2>
          <LinesTable v={view} vat={d.vat_pct} />

          <h2>{t('d_versions')}</h2>
          <div className="tablewrap">
            <table className="stack">
              <thead><tr><th>{t('d_version')}</th><th>{t('col_status')}</th><th>{t('d_sent_at')}</th><th className="num">{t('col_amount')}</th><th /></tr></thead>
              <tbody>
                {[...d.versions].reverse().map((v) => (
                  <tr key={v.id}>
                    <td data-label={t('d_version')}>{v.no} {v.is_current ? `(${t('d_current')})` : v.is_draft ? `(${t('d_draft')})` : ''}</td>
                    <td data-label={t('col_status')}><StatusBadge status={v.status} /></td>
                    <td data-label={t('d_sent_at')}>{formatDate(v.sent_at, lang) || '–'}</td>
                    <td className="num" data-label={t('col_amount')}>{formatMoney(v.totals.total, lang)}</td>
                    <td className="num"><button type="button" className="btn small" onClick={() => setShown(v.id)} disabled={v.id === view.id}>{t('d_open')}</button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <h2>{t('d_history')}</h2>
          <div className="tablewrap">
            <table className="stack">
              <thead><tr><th>{t('d_when')}</th><th>{t('d_who')}</th><th>{t('d_what')}</th></tr></thead>
              <tbody>
                {[...d.history].reverse().map((h, i) => (
                  <tr key={i}>
                    <td data-label={t('d_when')}>{formatDateTime(h.at, lang)}</td>
                    <td data-label={t('d_who')}>{h.actor_name} <span className="sub">{t(`role_${h.actor}` as keyof Dict)}</span></td>
                    <td data-label={t('d_what')}>{t(`h_${h.action}` as keyof Dict)}{h.detail && <span className="sub wide-text">{h.detail}</span>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {sent && <SendDialog result={sent} onClose={() => { setSent(null); q.reload(); }} />}
        </>
      )}
    </Async>
  );
}
