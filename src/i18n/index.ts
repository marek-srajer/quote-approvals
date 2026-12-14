import { useSyncExternalStore } from 'react';
import { cs, type Dict } from './cs';
import { en } from './en';

export type Lang = 'cs' | 'en';
export type { Dict };
const dicts: Record<Lang, Dict> = { cs, en };

function initial(): Lang {
  try {
    const s = localStorage.getItem('nab_lang');
    if (s === 'cs' || s === 'en') return s;
  } catch { /* storage unavailable */ }
  return /^(cs|sk)/i.test(navigator.language) ? 'cs' : 'en';
}

let current: Lang = initial();
const listeners = new Set<() => void>();
if (typeof document !== 'undefined') document.documentElement.lang = current;

export function getLang(): Lang { return current; }

export function setLang(l: Lang): void {
  current = l;
  try { localStorage.setItem('nab_lang', l); } catch { /* ignore */ }
  document.documentElement.lang = l;
  listeners.forEach((f) => f());
}

export function useLang(): [Lang, (l: Lang) => void] {
  const l = useSyncExternalStore((f) => { listeners.add(f); return () => listeners.delete(f); }, () => current);
  return [l, setLang];
}

/** Text in the current language; "{n}" style placeholders are replaced from vars. */
export function t(key: keyof Dict, vars?: Record<string, string | number>): string {
  let s = dicts[current][key];
  if (vars) for (const k of Object.keys(vars)) s = s.split(`{${k}}`).join(String(vars[k]));
  return s;
}
