<?php
// Sandbox tests, loaded by api/tests.php
return function () {
    $dir = sys_get_temp_dir() . '/nab-test-' . bin2hex(random_bytes(4));
    mkdir($dir);

    $id = Sandbox::create('cs', $dir);
    check(Sandbox::validId($id), 'id is 16 hex');
    check(is_file("$dir/sb-$id.sqlite"), 'copy file exists');
    $db = Sandbox::open($id, $dir);
    check($db instanceof PDO, 'open returns PDO');
    same((int)$db->query('SELECT COUNT(*) FROM quotes')->fetchColumn(), 8, '8 quotes');
    same(Sandbox::lang($db), 'cs', 'lang cs');
    same((int)$db->query("SELECT COUNT(*) FROM quotes WHERE length(quote_key)=32")->fetchColumn(), 8, 'quote keys 32 hex');
    same((int)$db->query("SELECT COUNT(DISTINCT state) FROM versions WHERE state IN ('draft','sent','viewed','changes','approved','rejected')")->fetchColumn(), 6, 'varied states');
    same((int)$db->query("SELECT COUNT(*) FROM versions WHERE discount_state='pending' AND discount_pct=15")->fetchColumn(), 1, 'one pending 15% discount');
    same((int)$db->query("SELECT COUNT(*) FROM versions WHERE state='sent' AND valid_until < " . time())->fetchColumn(), 1, 'one expired quote');
    same((int)$db->query("SELECT COUNT(*) FROM versions WHERE state='sent' AND valid_until > " . time())->fetchColumn(), 1, 'one live sent quote');
    same((int)$db->query("SELECT COUNT(*) FROM quotes q WHERE NOT EXISTS (SELECT 1 FROM history h WHERE h.quote_id=q.id)")->fetchColumn(), 0, 'history for every quote');
    check((int)$db->query('SELECT MIN(at) FROM history')->fetchColumn() > time() - 43 * 86400, 'history within about six weeks');
    check((int)$db->query('SELECT MAX(at) FROM history')->fetchColumn() <= time(), 'no future history');
    same((int)$db->query('SELECT COUNT(*) FROM version_lines')->fetchColumn() > 20, true, 'lines seeded');

    $en = Sandbox::create('en', $dir);
    same(Sandbox::lang(Sandbox::open($en, $dir)), 'en', 'lang en');
    check(is_file("$dir/template-en.sqlite") && is_file("$dir/template-cs.sqlite"), 'templates built');

    same(Sandbox::open('../x', $dir), null, 'path traversal id rejected');
    same(Sandbox::open('0000000000000000', $dir), null, 'unknown id');

    // cleanup: TTL
    touch("$dir/sb-$id.sqlite", time() - 90000);
    same(Sandbox::cleanup($dir), 1, 'cleanup deletes idle copy');
    check(!is_file("$dir/sb-$id.sqlite") && is_file("$dir/sb-$en.sqlite"), 'only idle copy gone');

    // cleanup: cap keeps the most recently active
    $ids = [$en];
    for ($i = 0; $i < 3; $i++) $ids[] = Sandbox::create('cs', $dir);
    foreach ($ids as $k => $x) touch("$dir/sb-$x.sqlite", time() - 100 * (4 - $k)); // $ids[3] newest
    Sandbox::touch($ids[0], $dir); // en copy becomes most recent
    same(Sandbox::cleanup($dir, 86400, 2), 2, 'cap deletes 2');
    $left = array_map('basename', glob("$dir/sb-*.sqlite"));
    sort($left);
    $want = ["sb-{$ids[0]}.sqlite", "sb-{$ids[3]}.sqlite"];
    sort($want);
    same($left, $want, 'two most recently active remain');

    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
};
