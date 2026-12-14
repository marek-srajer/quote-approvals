export class ApiError extends Error {
  constructor(public status: number, public code: string, public field?: string) {
    super(code);
  }
}

async function call<T>(method: string, route: string, body?: unknown): Promise<T> {
  const [path, query] = route.split('?');
  const url = `api/index.php?r=${path}${query ? '&' + query : ''}`;
  let res: Response;
  try {
    res = await fetch(url, {
      method,
      headers: method === 'GET' ? {} : { 'X-Nabidky': '1', 'Content-Type': 'application/json' },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
  } catch {
    throw new ApiError(0, 'network');
  }
  let data: { error?: string; field?: string } | null = null;
  try { data = await res.json(); } catch { /* not json */ }
  if (!res.ok) throw new ApiError(res.status, data?.error ?? 'server', data?.field);
  return data as T;
}

export const api = {
  get: <T>(route: string) => call<T>('GET', route),
  send: <T>(method: 'POST' | 'PUT', route: string, body?: unknown) => call<T>(method, route, body ?? {}),
};
