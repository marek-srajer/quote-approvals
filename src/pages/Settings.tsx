import { useEffect, useState } from 'react';
import Async from '../components/Async';
import { t } from '../i18n';
import { api, ApiError } from '../lib/api';
import { errText, fieldText } from '../lib/errors';
import { useSession } from '../lib/session';
import type { Settings as S } from '../lib/types';
import { useApi } from '../lib/useApi';

export default function Settings() {
  const { role } = useSession();
  const s = useApi<S>('settings');
  const [f, setF] = useState({ company_name: '', vat_pct: '', valid_days: '', tech_discount_limit: '' });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (s.data) setF({ company_name: s.data.company_name, vat_pct: String(s.data.vat_pct), valid_days: String(s.data.valid_days), tech_discount_limit: String(s.data.tech_discount_limit) });
  }, [s.data]);

  if (role !== 'owner') return <p className="notice">{t('e_forbidden')}</p>;

  const save = async () => {
    if (busy) return;
    setBusy(true);
    setErrors({});
    try { await api.send('PUT', 'settings', f); setMsg({ ok: true, text: t('saved') }); }
    catch (e) {
      if (e instanceof ApiError && e.status === 422 && e.field) setErrors({ [e.field]: fieldText(e) });
      else setMsg({ ok: false, text: errText(e) });
    } finally { setBusy(false); }
  };
  const field = (k: keyof typeof f, label: string, numeric = true) => (
    <label className="field"><span>{label}</span>
      <input value={f[k]} inputMode={numeric ? 'numeric' : undefined} className={errors[k] ? 'invalid' : ''} onChange={(e) => { setF({ ...f, [k]: e.target.value }); setMsg(null); }} />
      {errors[k] && <span className="fielderr">{errors[k]}</span>}
    </label>
  );
  return (
    <>
      <h1>{t('s_title')}</h1>
      <Async loading={s.loading && !s.data} error={s.error} reload={s.reload}>
        <div className="panel" style={{ maxWidth: 520 }}>
          <div className="grid">
            <div className="wide">{field('company_name', t('s_company'), false)}</div>
            {field('vat_pct', t('s_vat'))}
            {field('valid_days', t('s_valid'))}
            {field('tech_discount_limit', t('s_limit'))}
          </div>
        </div>
        {msg && <p className={msg.ok ? 'ok-text' : 'error'} role={msg.ok ? 'status' : 'alert'}>{msg.text}</p>}
        <div className="actions"><button type="button" className="btn primary" disabled={busy} onClick={save}>{t('save')}</button></div>
      </Async>
    </>
  );
}
