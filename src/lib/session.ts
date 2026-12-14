import { useSyncExternalStore } from 'react';
import { api } from './api';
import { getLang } from '../i18n';

export type Role = 'owner' | 'tech';
export interface Session { loaded: boolean; role: Role | null; user: { id: number; name: string } | null }

let state: Session = { loaded: false, role: null, user: null };
const listeners = new Set<() => void>();
const set = (s: Session) => { state = s; listeners.forEach((f) => f()); };

interface Raw { role: Role | null; user: { id: number; name: string } | null }

export async function loadSession(): Promise<void> {
  try {
    const r = await api.get<Raw>('session');
    set({ loaded: true, role: r.role, user: r.user });
  } catch {
    set({ loaded: true, role: null, user: null });
  }
}

export async function startSession(role: Role): Promise<void> {
  const r = await api.send<Raw>('POST', 'session/start', { role, lang: getLang() });
  set({ loaded: true, role: r.role, user: r.user });
}

export async function resetSession(): Promise<void> {
  const r = await api.send<Raw>('POST', 'session/reset', { lang: getLang() });
  set({ loaded: true, role: r.role, user: r.user });
}

export function clearSession(): void {
  set({ loaded: true, role: null, user: null });
}

export function useSession(): Session {
  return useSyncExternalStore((f) => { listeners.add(f); return () => listeners.delete(f); }, () => state);
}
