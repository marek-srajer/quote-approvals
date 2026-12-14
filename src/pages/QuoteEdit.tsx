import { useEffect, useMemo, useState } from 'react';
import Async from '../components/Async';
import LinesEditor, { newLine, type EditLine } from '../components/LinesEditor';
import SendDialog from '../components/SendDialog';
import TotalsTable from '../components/Totals';
import { t, useLang } from '../i18n';
import { api, ApiError } from '../lib/api';
import { errText, fieldText } from '../lib/errors';
import { formatQty } from '../lib/format';
import { parseQty, totals } from '../lib/money';
import { navigate } from '../lib/router';
import { useSession } from '../lib/session';
import type { PriceItem, QuoteFull, SendResult, Settings } from '../lib/types';
import { useApi } from '../lib/useApi';

interface Form { customer_name: string; customer_email: string; customer_phone: string; site_address: string; note: string; discount: string; lines: EditLine[] }
// message handed over to the next mounted editor (a new quote is re-opened under its id)
let flash: { ok: boolean; text: string } | null = null;
const EMPTY: Form = { customer_name: '', customer_email: '', customer_phone: '', site_address: '', note: '', discount: '0', lines: [] };

export default function QuoteEdit({ id }: { id: number | null }) {
  const [lang] = useLang();
  const session = useSession();
  const q = useApi<QuoteFull>(id ? `quotes/${id}` : null);
  const prices = useApi<PriceItem[]>('prices');
  const settings = useApi<Settings>('settings');
  const [form, setForm] = useState<Form>(EMPTY);
  const [loadedFor, setLoadedFor] = useState<string>('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(() => { const f = flash; flash = null; return f; });
  const [busy, setBusy] = useState(false);
  const [sent, setSent] = useState<SendResult | null>(null);
  const [sentId, setSentId] = useState(0);

  // fill the form once per loaded quote
  useEffect(() => {
    if (!q.data) return;
    const stamp = `${q.data.id}:${q.data.draft_version?.id ?? q.data.current_version?.id}:${lang}`;
    if (loadedFor === stamp) return;
    const v = q.data.draft_version ?? q.data.current_version;
    setForm({
      customer_name: q.data.customer_name, customer_email: q.data.customer_email, customer_phone: q.data.customer_phone,
      site_address: q.data.site_address, note: q.data.note, discount: String(v?.discount_pct ?? 0),
      lines: (v?.lines ?? []).map((l) => newLine({ name: l.name, unit: l.unit, qty: formatQty(l.qty, lang), price: String(l.price) })),
    });
    setLoadedFor(stamp);
  }, [q.data, lang, loadedFor]);

  const vat = settings.data?.vat_pct ?? 21;
  const limit = settings.data?.tech_discount_limit ?? 10;
  const pct = /^\d{1,3}$/.test(form.discount.trim()) ? Number(form.discount) : 0;
  const calc = useMemo(
    () => totals(form.lines.map((l) => ({ qty: parseQty(l.qty) ?? 0, price: /^\d{1,8}$/.test(l.price.trim()) ? Number(l.price) : 0 })), Math.min(pct, 100), vat),
    [form.lines, pct, vat],
  );
  const locked = q.data ? q.data.status === 'approved' || q.data.status === 'rejected' : false;
  const work = q.data?.draft_version ?? q.data?.current_version ?? null;
  const set = (patch: Partial<Form>) => { setForm({ ...form, ...patch }); setMsg(null); };

  const body = () => ({
    customer_name: form.customer_name, customer_email: form.customer_email, customer_phone: form.customer_phone, site_address: form.site_address, note: form.note,
    discount_pct: form.discount.trim() === '' ? 0 : form.discount.trim(),
    lines: form.lines.map((l) => ({ name: l.name, unit: l.unit, qty: l.qty, price: l.price.trim() })),
  });

  /** Saves and returns the quote id, or null when the server refused. */
  const save = async (): Promise<number | null> => {
    setErrors({});
    try {
      if (id) { await api.send('PUT', `quotes/${id}`, body()); return id; }
      return (await api.send<{ id: number }>('POST', 'quotes', body())).id;
    } catch (e) {
      if (e instanceof ApiError && e.status === 422 && e.field) setErrors({ [e.field]: fieldText(e) });
      else setMsg({ ok: false, text: errText(e) });
      return null;
    }
  };

  const onSave = async () => {
    if (busy) return;
    setBusy(true);
    const sid = await save();
    setBusy(false);
    if (sid === null) return;
    if (!id) navigate(`/quotes/${sid}/edit`);
    else { setLoadedFor(''); q.reload(); setMsg({ ok: true, text: t('saved') }); }
  };

  const onSend = async () => {
    if (busy) return;
    setBusy(true);
    const sid = await save();
    if (sid !== null) {
      try { const r = await api.send<SendResult>('POST', `quotes/${sid}/send`); setSentId(sid); setSent(r); }
      catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.field) setErrors({ [e.field]: fieldText(e) });
        else { const m = { ok: false, text: errText(e) }; setMsg(m); if (!id) flash = m; }
        if (!id) navigate(`/quotes/${sid}/edit`); else { setLoadedFor(''); q.reload(); }
      }
    }
    setBusy(false);
  };

  const err = (f: string) => errors[f] ? <span className="fielderr">{errors[f]}</span> : null;
  const text = (f: 'customer_name' | 'customer_email' | 'customer_phone' | 'site_address', label: string, max: number, wide = false, type = 'text') => (
    <label className={`field${wide ? ' wide' : ''}`}><span>{label}</span>
      <input type={type} value={form[f]} maxLength={max} disabled={busy || locked} className={errors[f] ? 'invalid' : ''} onChange={(e) => set({ [f]: e.target.value })} />
      {err(f)}
    </label>
  );

  const content = (
    <>
      <h1>{id ? `${t('edit_title')} ${q.data?.number ?? ''}` : t('new_title')}</h1>
      {locked && <p className="notice">{t('locked_note')}</p>}
      {q.data?.current_version && !locked && <p className="info">{t('editing_new_version')}</p>}
      <div className="panel">
        <h2 style={{ marginTop: 0 }}>{t('sec_customer')}</h2>
        <div className="grid">
          {text('customer_name', t('f_name'), 120)}
          {text('customer_email', t('f_email'), 160, false, 'email')}
          {text('customer_phone', t('f_phone'), 40)}
          {text('site_address', t('f_address'), 240)}
          <label className="field wide"><span>{t('f_note')}</span>
            <textarea value={form.note} maxLength={2000} disabled={busy || locked} onChange={(e) => set({ note: e.target.value })} />
            {err('note')}
          </label>
        </div>
      </div>
      <h2>{t('sec_lines')}</h2>
      <LinesEditor lines={form.lines} amounts={calc.lines} prices={prices.data ?? []} errors={errors} disabled={busy || locked} onChange={(lines) => set({ lines })} />
      <div className="panel">
        <div className="twocol">
          <div>
            <label className="field"><span>{t('discount')}</span>
              <input value={form.discount} inputMode="numeric" style={{ maxWidth: 120 }} disabled={busy || locked} className={errors.discount_pct ? 'invalid' : ''}
                onChange={(e) => set({ discount: e.target.value })} />
              {err('discount_pct')}
            </label>
            <p className="muted" style={{ marginTop: 8, fontSize: 13 }}>{t('discount_limit_note', { n: limit })}</p>
            {session.role === 'tech' && pct > limit && <p className="notice">{t('discount_needs', { pct, limit })}</p>}
            {work && work.discount_state !== 'none' && <p className="info">{t('d_discount')}: {t(`ds_${work.discount_state}` as 'ds_none')}{work.discount_note ? ` – ${work.discount_note}` : ''}</p>}
          </div>
          <TotalsTable totals={calc} vatPct={vat} discountPct={Math.min(pct, 100)} />
        </div>
      </div>
      {msg && <p className={msg.ok ? 'ok-text' : 'error'} role={msg.ok ? 'status' : 'alert'}>{msg.text}</p>}
      <div className="actions">
        <button type="button" className="btn" disabled={busy || locked} onClick={onSave}>{t('save_draft')}</button>
        <button type="button" className="btn primary" disabled={busy || locked} onClick={onSend}>{t('send')}</button>
        <a className="btn" href={id ? `#/quotes/${id}` : '#/quotes'}>{t('cancel')}</a>
      </div>
      {sent && <SendDialog result={sent} onClose={() => navigate(`/quotes/${sentId}`)} />}
    </>
  );
  return id ? <Async loading={q.loading && !q.data} error={q.error} reload={q.reload}>{content}</Async> : content;
}
