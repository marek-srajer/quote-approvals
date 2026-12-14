<?php
// HTTP tests against a real php -S on 8773 (never 8765), loaded by api/tests.php
return function () {
    $dir = sys_get_temp_dir() . '/nab-http-' . bin2hex(random_bytes(4));
    mkdir($dir);
    $root = dirname(__DIR__, 2);
    $proc = proc_open(['php', '-S', '127.0.0.1:8773', '-t', $root], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $root,
        ['NAB_DATA' => $dir, 'PATH' => getenv('PATH')]);
    try {
        for ($i = 0; $i < 50; $i++) { if (@file_get_contents('http://127.0.0.1:8773/api/index.php?r=ping')) break; usleep(100000); }
        $call = function (string $method, string $route, ?array $body = null, array $h = [], string $cookie = '') {
            $headers = $h;
            if ($cookie !== '') $headers[] = "Cookie: nab_sb=$cookie";
            if ($body !== null) $headers[] = 'Content-Type: application/json';
            $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body !== null ? json_encode($body) : '', 'ignore_errors' => true]]);
            $txt = file_get_contents('http://127.0.0.1:8773/api/index.php?r=' . $route, false, $ctx);
            $hdr = http_get_last_response_headers(); // PHP 8.4+, only the test runner needs it
            $status = (int)substr($hdr[0], 9, 3);
            $set = '';
            foreach ($hdr as $line) if (stripos($line, 'Set-Cookie: nab_sb=') === 0) $set = $line;
            return [$status, json_decode((string)$txt, true), $set];
        };
        $X = ['X-Nabidky: 1'];

        same($call('GET', 'ping')[1], ['ok' => true], 'ping');
        same($call('POST', 'session/start', ['role' => 'owner', 'lang' => 'cs'])[0], 403, 'write without X-Nabidky');
        same($call('POST', 'session/start', ['role' => 'owner'], ['X-Nabidky: 1', 'Origin: https://evil.example'])[0], 403, 'foreign Origin');
        same($call('GET', 'quotes')[0], 401, 'no session');

        [$st, $b, $set] = $call('POST', 'session/start', ['role' => 'owner', 'lang' => 'cs'], ['X-Nabidky: 1', 'Origin: http://127.0.0.1:8773']);
        same($st, 200, 'start owner');
        check(str_contains($set, 'HttpOnly') && str_contains($set, 'SameSite=Lax') && !str_contains($set, 'Secure'), "cookie flags over http: $set");
        preg_match('/nab_sb=([0-9a-f]{16})/', $set, $m);
        $owner = $m[1] ?? '';
        same(strlen($owner), 16, 'cookie id');
        [$st, $b] = $call('GET', 'quotes', null, [], $owner);
        same([$st, count($b)], [200, 8], 'owner lists 8');
        $sent = array_values(array_filter($b, fn($q) => $q['status'] === 'sent'))[0]['id'];

        [$st, $b] = $call('POST', 'quotes', ['customer_name' => 'X', 'lines' => [['name' => 'a', 'unit' => '', 'qty' => 'abc', 'price' => 1]]], $X, $owner);
        same([$st, $b['error'], $b['field']], [422, 'invalid', 'lines.0.qty'], '422 carries the field');
        same($call('PUT', 'settings', ['company_name' => 'Okna Pod Lesem', 'vat_pct' => 15, 'valid_days' => 30, 'tech_discount_limit' => 10], $X, $owner)[0], 200, 'owner saves settings');

        // technician
        [, , $set] = $call('POST', 'session/start', ['role' => 'tech', 'lang' => 'cs'], $X);
        preg_match('/nab_sb=([0-9a-f]{16})/', $set, $m);
        $tech = $m[1];
        same($call('PUT', 'settings', ['company_name' => 'X', 'vat_pct' => 21, 'valid_days' => 30, 'tech_discount_limit' => 99], $X, $tech)[0], 403, 'tech PUT settings');
        same($call('PUT', 'prices', [['name' => 'x', 'unit' => '', 'price' => 1]], $X, $tech)[0], 403, 'tech PUT prices');
        same($call('GET', 'prices', null, [], $tech)[0], 200, 'tech reads prices');
        [, $tl] = $call('GET', 'quotes', null, [], $tech);
        same(count($tl), 4, 'tech lists 4');
        $foreign = array_values(array_filter($tl ?? [], fn($q) => false));
        same($call('POST', "quotes/$sent/discount", ['approve' => true], $X, $tech)[0], 403, 'tech approves discount');
        [, $ol] = $call('GET', 'quotes', null, [], $owner);
        $mine = array_column($tl, 'id');
        $other = array_values(array_filter(array_column($ol, 'id'), fn($i) => !in_array($i, $mine)))[0];
        same($call('GET', "quotes/$other", null, [], $tech)[0], 403, 'tech reads foreign quote');
        same($call('POST', "quotes/$other/send", [], $X, $tech)[0], 403, 'tech sends foreign quote');

        // customer link, no cookie
        [$st, $b] = $call('GET', 'demo/customer-link', null, [], $owner);
        same($st, 200, 'customer-link');
        $key = $b['customer_url_key'];
        [$st, $b] = $call('GET', "customer/$key");
        same([$st, $b['can_decide']], [200, true], 'customer opens link without cookie');
        same($call('GET', 'customer/0000000000000000.' . str_repeat('0', 32))[0], 404, 'unknown sandbox');
        [$st, $b] = $call('GET', 'customer/abc');
        same([$st, $b['error']], [404, 'link_invalid'], 'garbage key is 404 not 500');
        [$id16, $k32] = explode('.', $key);
        same($call('GET', "customer/$id16." . str_repeat('1', 32))[0], 404, 'changed key');
        same($call('GET', "customer/ffffffffffffffff.$k32")[0], 404, 'foreign copy id');
        same($call('POST', "customer/$key/decide", ['decision' => 'approve', 'text' => 'Jana'])[0], 403, 'decide without header');
        same($call('POST', "customer/$key/decide", ['decision' => 'approve', 'text' => 'Jana'], $X)[0], 200, 'approve');
        [$st, $b] = $call('POST', "customer/$key/decide", ['decision' => 'approve', 'text' => 'Jana'], $X);
        same([$st], [409], 'double click approve');
        [, $q] = $call('GET', "quotes/$sent", null, [], $owner);
        same(count(array_filter($q['history'], fn($h) => $h['action'] === 'approved')), 1, 'one approved row');

        // double send
        [, $b] = $call('POST', 'quotes', ['customer_name' => 'Nový', 'customer_email' => 'n@example.com', 'lines' => [['name' => 'a', 'unit' => 'ks', 'qty' => '1,5', 'price' => 100]]], $X, $owner);
        $nid = $b['id'];
        [$s1, $r1] = $call('POST', "quotes/$nid/send", [], $X, $owner);
        [$s2] = $call('POST', "quotes/$nid/send", [], $X, $owner);
        same([$s1, $s2], [200, 409], 'second send refused');
        check(isset($r1['customer_url_key']) && str_starts_with($r1['customer_url_key'], $owner . '.'), 'send returns prefixed key');
        same($call('POST', 'session/reset', ['lang' => 'en'], $X, $owner)[0], 200, 'reset');
        same($call('GET', 'session', null, [], $owner)[1]['role'], null, 'old copy gone after reset');
    } finally {
        proc_terminate($proc);
        proc_close($proc);
        array_map('unlink', glob("$dir/{*,.cleanup}", GLOB_BRACE) ?: []);
        @rmdir($dir);
    }
};
