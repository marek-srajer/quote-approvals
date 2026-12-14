<?php
declare(strict_types=1);

final class Http
{
    /**
     * @param array $r method, route, query, body, headers (lower-case names), cookies, host, data_dir
     * @return array status, body, cookie (sandbox id to (re)set, or null)
     */
    public static function handle(array $r): array
    {
        try {
            $out = self::route($r);
            return ['status' => $out[0], 'body' => $out[1], 'cookie' => $out[2] ?? null];
        } catch (HttpError $e) {
            return ['status' => $e->status, 'body' => ['error' => $e->err] + ($e->field !== null ? ['field' => $e->field] : []), 'cookie' => null];
        } catch (Throwable $e) {
            error_log('nabidky: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
            return ['status' => 500, 'body' => ['error' => 'server'], 'cookie' => null];
        }
    }

    private static function route(array $r): array
    {
        $m = $r['method'];
        $dir = $r['data_dir'];
        $p = array_values(array_filter(explode('/', (string)$r['route']), fn($s) => $s !== ''));
        $body = $r['body'];
        if ($m !== 'GET') {
            if (($r['headers']['x-nabidky'] ?? '') !== '1') throw new HttpError(403, 'csrf');
            $origin = $r['headers']['origin'] ?? null;
            if ($origin !== null && (parse_url($origin, PHP_URL_HOST) . (($port = parse_url($origin, PHP_URL_PORT)) ? ":$port" : '')) !== $r['host']) throw new HttpError(403, 'csrf');
        }
        self::sweep($dir);
        $head = $p[0] ?? '';

        // customer: no session, the key carries the sandbox id
        if ($head === 'customer') {
            if (!preg_match('/^([0-9a-f]{16})\.([0-9a-f]{32})$/', $p[1] ?? '', $k)) throw new HttpError(404, 'link_invalid');
            $db = Sandbox::open($k[1], $dir) ?? throw new HttpError(404, 'link_invalid');
            Sandbox::touch($k[1], $dir);
            if ($m === 'GET' && count($p) === 2) return [200, Quotes::customerView($db, $k[2])];
            if ($m === 'POST' && ($p[2] ?? '') === 'decide' && count($p) === 3) {
                Quotes::customerDecide($db, $k[2], (string)($body['decision'] ?? ''), is_string($body['text'] ?? '') ? ($body['text'] ?? '') : throw new HttpError(422, 'invalid', 'text'));
                return [200, ['ok' => true]];
            }
            throw new HttpError(404, 'not_found');
        }

        if ($head === 'session' && $m === 'POST' && ($p[1] ?? '') === 'start') {
            $role = $body['role'] ?? '';
            if (!in_array($role, ['owner', 'tech'], true)) throw new HttpError(422, 'invalid', 'role');
            $id = (string)($r['cookies']['nab_sb'] ?? '');
            $db = Sandbox::open($id, $dir);
            if (!$db) { $id = Sandbox::create(($body['lang'] ?? '') === 'en' ? 'en' : 'cs', $dir); $db = Sandbox::open($id, $dir); }
            return [200, self::setRole($db, $role), $id];
        }
        if ($head === 'session' && $m === 'POST' && ($p[1] ?? '') === 'reset') {
            $old = (string)($r['cookies']['nab_sb'] ?? '');
            $odb = Sandbox::open($old, $dir);
            $role = $odb ? ($odb->query("SELECT value FROM settings WHERE key='role'")->fetchColumn() ?: 'owner') : 'owner';
            if ($odb) { $odb = null; @unlink(Sandbox::path($old, $dir)); }
            $id = Sandbox::create(($body['lang'] ?? '') === 'en' ? 'en' : 'cs', $dir);
            return [200, self::setRole(Sandbox::open($id, $dir), $role), $id];
        }

        // everything else needs a sandbox and a role
        $id = (string)($r['cookies']['nab_sb'] ?? '');
        $db = Sandbox::open($id, $dir);
        if ($head === 'session' && $m === 'GET') {
            if (!$db) return [200, ['role' => null, 'lang' => null, 'user' => null]];
            Sandbox::touch($id, $dir);
            $role = $db->query("SELECT value FROM settings WHERE key='role'")->fetchColumn() ?: null;
            return [200, $role ? self::sessionInfo($db, $role) : ['role' => null, 'lang' => Sandbox::lang($db), 'user' => null], $id];
        }
        if (!$db) throw new HttpError(401, 'no_session');
        Sandbox::touch($id, $dir);
        $role = $db->query("SELECT value FROM settings WHERE key='role'")->fetchColumn();
        if (!$role) throw new HttpError(401, 'no_session');
        $actor = Auth::actor($db, (string)$role);
        $key = fn(array $q) => ['customer_url_key' => $q['quote_key'] === null ? null : "$id.{$q['quote_key']}"];

        $res = match (true) {
            $head === 'quotes' && count($p) === 1 && $m === 'GET' => Quotes::list($db, $actor, $r['query']['state'] ?? null, $r['query']['q'] ?? null),
            $head === 'quotes' && count($p) === 1 && $m === 'POST' => ['id' => Quotes::create($db, $actor, self::obj($body))],
            $head === 'quotes' && count($p) === 2 && $m === 'GET' => (function () use ($db, $actor, $p, $key) { $q = Quotes::get($db, $actor, (int)$p[1]); $k = $key($q); unset($q['quote_key']); return $q + $k; })(),
            $head === 'quotes' && count($p) === 2 && $m === 'PUT' => (function () use ($db, $actor, $p, $body) { Quotes::saveDraft($db, $actor, (int)$p[1], self::obj($body)); return ['ok' => true]; })(),
            $head === 'quotes' && count($p) === 3 && $m === 'POST' && $p[2] === 'send' => (function () use ($db, $actor, $p, $id) {
                $s = Quotes::send($db, $actor, (int)$p[1]);
                return ['customer_url_key' => "$id.{$s['quote_key']}", 'email_preview' => $s['email_preview']];
            })(),
            $head === 'quotes' && count($p) === 3 && $m === 'POST' && $p[2] === 'copy' => ['id' => Quotes::copy($db, $actor, (int)$p[1])],
            $head === 'quotes' && count($p) === 3 && $m === 'POST' && $p[2] === 'discount' => (function () use ($db, $actor, $p, $body) {
                $b = self::obj($body);
                Quotes::decideDiscount($db, $actor, (int)$p[1], ($b['approve'] ?? null) === true, is_string($b['note'] ?? '') ? ($b['note'] ?? '') : '');
                return ['ok' => true];
            })(),
            $head === 'prices' && $m === 'GET' => Quotes::prices($db),
            $head === 'prices' && $m === 'PUT' => (function () use ($db, $actor, $body) { Quotes::savePrices($db, $actor, $body); return Quotes::prices($db); })(),
            $head === 'settings' && $m === 'GET' => Quotes::settings($db),
            $head === 'settings' && $m === 'PUT' => (function () use ($db, $actor, $body) { Quotes::saveSettings($db, $actor, $body); return Quotes::settings($db); })(),
            $head === 'dashboard' && $m === 'GET' => Quotes::dashboard($db, $actor),
            $head === 'demo' && ($p[1] ?? '') === 'customer-link' && $m === 'GET' => (function () use ($db, $id) {
                $row = $db->query("SELECT q.quote_key FROM quotes q JOIN versions v ON v.id = q.current_version_id
                                   WHERE v.state IN ('sent','viewed') AND v.valid_until > " . time() . ' ORDER BY v.state, q.id LIMIT 1')->fetch();
                if (!$row) throw new HttpError(404, 'not_found');
                return ['customer_url_key' => "$id.{$row['quote_key']}"];
            })(),
            default => throw new HttpError(404, 'not_found'),
        };
        return [200, $res, $id];
    }

    private static function obj($b): array
    {
        if (!is_array($b)) throw new HttpError(422, 'invalid');
        return $b;
    }

    private static function setRole(PDO $db, string $role): array
    {
        $db->prepare("INSERT OR REPLACE INTO settings(key, value) VALUES('role', ?)")->execute([$role]);
        return self::sessionInfo($db, $role);
    }

    private static function sessionInfo(PDO $db, string $role): array
    {
        $u = Auth::actor($db, $role);
        return ['role' => $role, 'lang' => Sandbox::lang($db), 'user' => ['id' => $u['user_id'], 'name' => $u['name']]];
    }

    /** Old copies are removed during normal requests, at most every 10 minutes (marker file). */
    private static function sweep(string $dir): void
    {
        $mark = rtrim($dir, '/') . '/.cleanup';
        if (is_file($mark) && filemtime($mark) > time() - 600) return;
        @touch($mark);
        Sandbox::cleanup($dir);
    }
}
