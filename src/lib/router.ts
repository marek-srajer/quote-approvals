import { useSyncExternalStore } from 'react';

export type Route =
  | { name: 'entry' }
  | { name: 'quotes' }
  | { name: 'new' }
  | { name: 'quote'; id: number }
  | { name: 'edit'; id: number }
  | { name: 'print'; id: number }
  | { name: 'prices' }
  | { name: 'settings' }
  | { name: 'discounts' }
  | { name: 'customer'; key: string }
  | { name: 'customer-print'; key: string };

export function parse(hash: string): Route {
  const p = hash.replace(/^#\/?/, '').split('/').filter(Boolean);
  const id = Number(p[1]);
  if (p[0] === 'quotes') {
    if (p.length === 1) return { name: 'quotes' };
    if (p[1] === 'new') return { name: 'new' };
    if (Number.isInteger(id) && id > 0) {
      if (p.length === 2) return { name: 'quote', id };
      if (p[2] === 'edit') return { name: 'edit', id };
      if (p[2] === 'print') return { name: 'print', id };
    }
  }
  if (p[0] === 'prices') return { name: 'prices' };
  if (p[0] === 'settings') return { name: 'settings' };
  if (p[0] === 'discounts') return { name: 'discounts' };
  if (p[0] === 'c' && p[1]) return p[2] === 'print' ? { name: 'customer-print', key: p[1] } : { name: 'customer', key: p[1] };
  return { name: 'entry' };
}

export function navigate(path: string): void {
  location.hash = path;
}

export function useRoute(): Route {
  const hash = useSyncExternalStore((f) => { addEventListener('hashchange', f); return () => removeEventListener('hashchange', f); }, () => location.hash);
  return parse(hash);
}
