import { useEffect, useState } from 'react';
import { api, ApiError } from './api';
import { navigate } from './router';
import { clearSession } from './session';

/** GET a route; a 401 sends the visitor back to the entry page. */
export function useApi<T>(route: string | null) {
  const [state, set] = useState<{ data: T | null; error: ApiError | null; loading: boolean }>({ data: null, error: null, loading: route !== null });
  const [n, setN] = useState(0);
  useEffect(() => {
    if (route === null) return;
    let live = true;
    set((s) => ({ ...s, loading: true }));
    api.get<T>(route).then(
      (data) => { if (live) set({ data, error: null, loading: false }); },
      (e: ApiError) => {
        if (!live) return;
        if (e.status === 401) { clearSession(); navigate('/'); }
        set({ data: null, error: e, loading: false });
      },
    );
    return () => { live = false; };
  }, [route, n]);
  return { ...state, reload: () => setN((x) => x + 1) };
}
