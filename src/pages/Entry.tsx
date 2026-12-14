import { useState } from 'react';
import { t } from '../i18n';
import { api } from '../lib/api';
import { errText } from '../lib/errors';
import { navigate } from '../lib/router';
import { startSession, type Role } from '../lib/session';

export default function Entry() {
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');

  const run = async (fn: () => Promise<void>) => {
    if (busy) return;
    setBusy(true);
    setErr('');
    try { await fn(); } catch (e) { setErr(errText(e)); } finally { setBusy(false); }
  };
  const enter = (role: Role) => run(async () => { await startSession(role); navigate('/quotes'); });
  const asCustomer = () => run(async () => {
    await startSession('owner');
    const r = await api.get<{ customer_url_key: string }>('demo/customer-link');
    navigate(`/c/${r.customer_url_key}`);
  });

  return (
    <section className="entry">
      <h1>{t('entry_title')}</h1>
      <p className="lead">{t('entry_lead')}</p>
      <p>{t('entry_data')}</p>
      <h2>{t('entry_pick')}</h2>
      <table className="roles">
        <tbody>
          <tr>
            <td><button type="button" className="btn primary" disabled={busy} onClick={() => enter('owner')}>{t('entry_owner')}</button></td>
            <td className="muted">{t('entry_owner_hint')}</td>
          </tr>
          <tr>
            <td><button type="button" className="btn" disabled={busy} onClick={() => enter('tech')}>{t('entry_tech')}</button></td>
            <td className="muted">{t('entry_tech_hint')}</td>
          </tr>
          <tr>
            <td><button type="button" className="btn" disabled={busy} onClick={asCustomer}>{t('entry_customer')}</button></td>
            <td className="muted">{t('entry_customer_hint')}</td>
          </tr>
        </tbody>
      </table>
      {err && <p className="error" role="alert">{err}</p>}
    </section>
  );
}
