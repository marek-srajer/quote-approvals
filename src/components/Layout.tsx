import type { ReactNode } from 'react';
import { t, useLang, type Lang } from '../i18n';
import { navigate, type Route } from '../lib/router';
import { clearSession, resetSession, useSession } from '../lib/session';

const ROLE_LABEL = { owner: 'role_owner', tech: 'role_tech' } as const;

function LangSwitch() {
  const [lang, setLang] = useLang();
  return (
    <div className="lang" role="group" aria-label={t('lang_label')}>
      {(['cs', 'en'] as Lang[]).map((l) => (
        <button key={l} type="button" aria-pressed={lang === l} onClick={() => setLang(l)}>{l.toUpperCase()}</button>
      ))}
    </div>
  );
}

export default function Layout({ route, children }: { route: Route; children: ReactNode }) {
  const s = useSession();
  const [lang] = useLang();
  const customer = route.name === 'customer' || route.name === 'customer-print';
  const entry = route.name === 'entry';
  const staff = s.role !== null && !customer && !entry;
  const link = (path: string, key: Parameters<typeof t>[0], names: Route['name'][]) => (
    <a href={`#/${path}`} className={names.includes(route.name) ? 'on' : ''} aria-current={names.includes(route.name) ? 'page' : undefined}>{t(key)}</a>
  );

  const restart = async () => {
    if (!confirm(t('restart_confirm'))) return;
    try { await resetSession(); } catch { /* entry page shows its own errors */ }
    navigate('/');
  };

  return (
    <>
      <header className="top noprint">
        <div className="top-row wrap">
          <a className="logo" href={staff ? '#/quotes' : '#/'}>
            <span className="mark" aria-hidden="true"><i /><i /><i /><i /></span>
            <span className="logo-text">{t('app_name')}</span>
          </a>
          {staff && s.user && <span className="who">{t(ROLE_LABEL[s.role!])}, {s.user.name}</span>}
          <LangSwitch />
        </div>
        {staff && (
          <nav className="nav wrap" aria-label="Menu">
            {link('quotes', 'nav_overview', ['quotes', 'quote'])}
            {link('quotes/new', 'nav_new', ['new', 'edit'])}
            {link('prices', 'nav_prices', ['prices'])}
            {s.role === 'owner' && link('discounts', 'nav_discounts', ['discounts'])}
            {s.role === 'owner' && link('settings', 'nav_settings', ['settings'])}
            <span className="grow" />
            <button type="button" className="linkbtn" onClick={restart}>{t('restart')}</button>
            <button type="button" className="linkbtn" onClick={() => { clearSession(); navigate('/'); }}>{t('change_role')}</button>
          </nav>
        )}
      </header>
      <main className="wrap">{children}</main>
      <footer className="foot noprint">
        <div className="wrap">
          {t('footer_pre')}
          <a href={lang === 'cs' ? 'https://mareksrajer.cz/' : 'https://mareksrajer.cz/en/'}>{t('footer_link')}</a>
          {t('footer_post')}
        </div>
      </footer>
    </>
  );
}
