import { useState } from 'react';
import { t } from '../i18n';
import { customerUrl, type SendResult } from '../lib/types';

export default function SendDialog({ result, onClose }: { result: SendResult; onClose: () => void }) {
  const [copied, setCopied] = useState(false);
  const url = customerUrl(result.customer_url_key);
  const copy = async () => {
    try { await navigator.clipboard.writeText(url); } catch {
      const el = document.getElementById('send-link') as HTMLInputElement | null;
      el?.select();
      document.execCommand('copy');
    }
    setCopied(true);
  };
  const m = result.email_preview;
  return (
    <div className="overlay" role="dialog" aria-modal="true" aria-labelledby="sd-h">
      <div className="dialog">
        <h2 id="sd-h">{t('sd_title')}</h2>
        <p className="muted">{t('sd_note')}</p>
        <dl className="dl">
          <dt>{t('sd_to')}</dt><dd>{m.to}</dd>
          <dt>{t('sd_subject')}</dt><dd>{m.subject}</dd>
        </dl>
        <div className="mail">{m.body.split('{link}').join(url)}</div>
        <label className="field"><span>{t('sd_link')}</span>
          <div className="linkbox">
            <input id="send-link" readOnly value={url} onFocus={(e) => e.currentTarget.select()} />
            <button type="button" className="btn" onClick={copy}>{copied ? t('sd_copied') : t('sd_copy')}</button>
          </div>
        </label>
        <div className="actions">
          <a className="btn primary" href={url} target="_blank" rel="noopener">{t('sd_open')}</a>
          <button type="button" className="btn" onClick={onClose}>{t('sd_close')}</button>
        </div>
      </div>
    </div>
  );
}
