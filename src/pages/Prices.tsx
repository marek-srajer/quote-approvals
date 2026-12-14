import { useEffect, useState } from 'react';
import Async from '../components/Async';
import { t, useLang } from '../i18n';
import { api, ApiError } from '../lib/api';
import { errText, fieldText } from '../lib/errors';
import { formatMoney } from '../lib/format';
import { useSession } from '../lib/session';
import type { PriceItem } from '../lib/types';
import { useApi } from '../lib/useApi';

interface Row { name: string; unit: string; price: string }

export default function Prices() {
  const [lang] = useLang();
  const { role } = useSession();
  const owner = role === 'owner';
  const p = useApi<PriceItem[]>('prices');
  const [rows, setRows] = useState<Row[]>([]);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => { if (p.data) setRows(p.data.map((x) => ({ name: x.name, unit: x.unit, price: String(x.price) }))); }, [p.data]);

  const set = (i: number, patch: Partial<Row>) => { setRows(rows.map((r, j) => (j === i ? { ...r, ...patch } : r))); setMsg(null); };
  const save = async () => {
    if (busy) return;
    setBusy(true);
    setErrors({});
    try {
      await api.send('PUT', 'prices', rows.map((r) => ({ name: r.name, unit: r.unit, price: r.price.trim() })));
      setMsg({ ok: true, text: t('saved') });
      p.reload();
    } catch (e) {
      if (e instanceof ApiError && e.status === 422 && e.field) setErrors({ [e.field]: fieldText(e) });
      else setMsg({ ok: false, text: errText(e) });
    } finally { setBusy(false); }
  };

  return (
    <>
      <h1>{t('p_title')}</h1>
      <p className="muted">{owner ? t('p_lead_owner') : t('p_lead_tech')}</p>
      <Async loading={p.loading && !p.data} error={p.error} reload={p.reload}>
        <div className="tablewrap">
          <table className={owner ? 'stack lines' : 'stack'}>
            <thead><tr><th>{t('p_name')}</th><th>{t('p_unit')}</th><th className="num">{t('p_price')}</th>{owner && <th />}</tr></thead>
            <tbody>
              {owner ? rows.map((r, i) => (
                <tr key={i}>
                  <td data-label={t('p_name')}>
                    <input value={r.name} maxLength={160} aria-label={t('p_name')} className={errors[`prices.${i}.name`] ? 'invalid' : ''} onChange={(e) => set(i, { name: e.target.value })} />
                    {errors[`prices.${i}.name`] && <span className="fielderr">{errors[`prices.${i}.name`]}</span>}
                  </td>
                  <td data-label={t('p_unit')}><input value={r.unit} maxLength={20} aria-label={t('p_unit')} style={{ maxWidth: 90 }} onChange={(e) => set(i, { unit: e.target.value })} /></td>
                  <td className="num" data-label={t('p_price')}>
                    <input value={r.price} inputMode="numeric" aria-label={t('p_price')} style={{ maxWidth: 130 }} className={errors[`prices.${i}.price`] ? 'invalid' : ''} onChange={(e) => set(i, { price: e.target.value })} />
                    {errors[`prices.${i}.price`] && <span className="fielderr">{errors[`prices.${i}.price`]}</span>}
                  </td>
                  <td className="c-act"><button type="button" className="btn small danger" onClick={() => setRows(rows.filter((_, j) => j !== i))}>{t('remove')}</button></td>
                </tr>
              )) : (p.data ?? []).map((x, i) => (
                <tr key={i}>
                  <td data-label={t('p_name')}>{x.name}</td><td data-label={t('p_unit')}>{x.unit}</td>
                  <td className="num" data-label={t('p_price')}>{formatMoney(x.price, lang)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {owner && (
          <>
            {msg && <p className={msg.ok ? 'ok-text' : 'error'} role={msg.ok ? 'status' : 'alert'}>{msg.text}</p>}
            <div className="actions">
              <button type="button" className="btn" onClick={() => setRows([...rows, { name: '', unit: '', price: '0' }])}>{t('p_add')}</button>
              <button type="button" className="btn primary" disabled={busy} onClick={save}>{t('save')}</button>
            </div>
          </>
        )}
      </Async>
    </>
  );
}
