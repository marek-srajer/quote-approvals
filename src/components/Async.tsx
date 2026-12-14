import type { ReactNode } from 'react';
import { t } from '../i18n';
import type { ApiError } from '../lib/api';
import { errText } from '../lib/errors';

/** Loading / error wrapper for a useApi result. */
export default function Async({ loading, error, reload, children }: { loading: boolean; error: ApiError | null; reload: () => void; children: ReactNode }) {
  if (error) return <div><p className="error" role="alert">{errText(error)}</p><button type="button" className="btn" onClick={reload}>{t('retry')}</button></div>;
  if (loading) return <p className="muted">{t('loading')}</p>;
  return <>{children}</>;
}
