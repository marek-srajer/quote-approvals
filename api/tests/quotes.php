<?php
// Quote, role, version and history tests, loaded by api/tests.php
return function () {
    $dir = sys_get_temp_dir() . '/nab-test-' . bin2hex(random_bytes(4));
    mkdir($dir);
    $fresh = function () use ($dir) {
        $id = Sandbox::create('cs', $dir);
        $db = Sandbox::open($id, $dir);
        return [$db, Auth::actor($db, 'owner'), Auth::actor($db, 'tech')];
    };
    $find = fn(PDO $db, string $name) => (int)$db->query("SELECT id FROM quotes WHERE customer_name = " . $db->quote($name))->fetchColumn();
    $count = fn(PDO $db, int $qid, string $action) => (int)$db->query("SELECT COUNT(*) FROM history WHERE quote_id=$qid AND action='$action'")->fetchColumn();
    $key = fn(PDO $db, int $qid) => (string)$db->query("SELECT quote_key FROM quotes WHERE id=$qid")->fetchColumn();
    $input = fn(array $o = []) => $o + ['customer_name' => 'Test Zákazník 😀', 'customer_email' => 'a@example.com', 'customer_phone' => '', 'site_address' => 'Ulice 1',
        'note' => '', 'discount_pct' => 0, 'lines' => [['name' => 'Okno', 'unit' => 'ks', 'qty' => '1,5', 'price' => 6900]]];

    // visibility by role
    [$db, $owner, $tech] = $fresh();
    same(count(Quotes::list($db, $owner, null, null)), 8, 'owner sees all 8');
    same(count(Quotes::list($db, $tech, null, null)), 4, 'tech sees only own 4');
    $eva = $find($db, 'Tomáš Krejčí'); // authored by the second technician
    expectErr(fn() => Quotes::get($db, $tech, $eva), 403, 'forbidden', null, 'tech reads foreign quote');
    expectErr(fn() => Quotes::saveDraft($db, $tech, $eva, $input()), 403, 'forbidden', null, 'tech edits foreign quote');
    expectErr(fn() => Quotes::decideDiscount($db, $tech, $find($db, 'Karel Dostál'), true, ''), 403, 'forbidden', null, 'tech decides discount');
    expectErr(fn() => Quotes::get($db, $owner, 9999), 404, 'not_found', null, 'missing quote');
    same(count(Quotes::list($db, $owner, 'expired', null)), 1, 'filter expired');
    same(count(Quotes::list($db, $owner, null, 'krejč')), 1, 'search by name');
    $st = array_column(Quotes::list($db, $owner, null, null), 'status', 'customer_name');
    same([$st['Lenka Veselá'], $st['Marie Pospíšilová'], $st['Tomáš Krejčí'], $st['Alena Marková'], $st['Roman Beneš'], $st['Zdeněk Fiala'], $st['Hana Šimková']],
        ['draft', 'sent', 'viewed', 'changes', 'approved', 'rejected', 'expired'], 'derived statuses');

    // validation
    expectErr(fn() => Quotes::create($db, $tech, $input(['lines' => [['name' => 'X', 'unit' => 'ks', 'qty' => 'abc', 'price' => 1]]])), 422, null, 'lines.0.qty', 'qty abc');
    foreach (['-3', '1e9', '0,005', '100000'] as $bad) {
        expectErr(fn() => Quotes::create($db, $tech, $input(['lines' => [['name' => 'X', 'unit' => 'ks', 'qty' => $bad, 'price' => 1]]])), 422, null, 'lines.0.qty', "qty $bad");
    }
    expectErr(fn() => Quotes::create($db, $tech, $input(['lines' => [['name' => 'X', 'unit' => 'ks', 'qty' => '1', 'price' => '1,5']]])), 422, null, 'lines.0.price', 'price with decimals');
    expectErr(fn() => Quotes::create($db, $tech, $input(['customer_name' => str_repeat('a', 121)])), 422, null, 'customer_name', 'name 121 chars');
    expectErr(fn() => Quotes::create($db, $tech, $input(['customer_email' => 'nope'])), 422, null, 'customer_email', 'bad email');
    $id = Quotes::create($db, $tech, $input(['customer_name' => str_repeat('ž😀', 60), 'lines' => [['name' => str_repeat('č', 160), 'unit' => 'ks', 'qty' => '1,5', 'price' => 350]]]));
    $q = Quotes::get($db, $tech, $id);
    same(Validate::len($q['customer_name']), 120, 'name of exactly 120 chars stored whole');
    same($q['status'], 'draft', 'new quote is a draft');
    same($q['draft_version']['lines'][0]['qty'], 150, '1,5 stored as 150');
    same($count($db, $id, 'created'), 1, 'created in history');

    // totals match Money
    $q = Quotes::get($db, $owner, $find($db, 'Alena Marková'));
    $v = $q['current_version'];
    $want = Money::totals(array_map(fn($l) => ['qty' => $l['qty'], 'price' => $l['price']], $v['lines']), $v['discount_pct'], 21);
    same($v['totals'], $want, 'get totals equal Money::totals');
    same(count($q['versions']), 2, 'older version kept');

    // discount approval flow
    $d = Quotes::create($db, $tech, $input(['discount_pct' => 15]));
    expectErr(fn() => Quotes::send($db, $tech, $d), 409, 'discount_needs_approval', null, 'send with 15% as tech');
    same(Quotes::get($db, $tech, $d)['draft_version']['discount_state'], 'pending', 'state pending');
    same($count($db, $d, 'discount_requested'), 1, 'discount_requested logged');
    expectErr(fn() => Quotes::send($db, $tech, $d), 409, 'discount_pending', null, 'send while pending');
    same($count($db, $d, 'discount_requested'), 1, 'not logged twice');
    Quotes::decideDiscount($db, $owner, $d, false, 'Příliš vysoká');
    expectErr(fn() => Quotes::send($db, $tech, $d), 409, 'discount_rejected', null, 'send after rejection');
    expectErr(fn() => Quotes::decideDiscount($db, $owner, $d, true, ''), 409, 'not_pending', null, 'decide twice');
    Quotes::saveDraft($db, $tech, $d, $input(['discount_pct' => 10]));
    same(Quotes::get($db, $tech, $d)['draft_version']['discount_state'], 'none', 'discount change resets state');
    $d2 = Quotes::create($db, $tech, $input(['discount_pct' => 12]));
    try { Quotes::send($db, $tech, $d2); } catch (HttpError $e) {}
    Quotes::decideDiscount($db, $owner, $d2, true, 'OK');
    $r = Quotes::send($db, $tech, $d2);
    same(strlen($r['quote_key']), 32, 'send returns quote key');
    check(isset($r['email_preview']['to'], $r['email_preview']['subject'], $r['email_preview']['body']), 'email preview');
    same($count($db, $d2, 'discount_approved'), 1, 'discount_approved logged');
    // owner discount is never reviewed
    $o = Quotes::create($db, $owner, $input(['discount_pct' => 30]));
    $r = Quotes::send($db, $owner, $o);
    same(Quotes::get($db, $owner, $o)['status'], 'sent', 'owner discount needs no approval');
    // double send writes one history row
    expectErr(fn() => Quotes::send($db, $owner, $o), 409, null, null, 'second send');
    same($count($db, $o, 'sent'), 1, 'one sent row');
    // limit change applies to pending versions
    $lim = Quotes::create($db, $tech, $input(['discount_pct' => 14]));
    try { Quotes::send($db, $tech, $lim); } catch (HttpError $e) {}
    Quotes::saveSettings($db, $owner, ['company_name' => 'Okna Pod Lesem', 'vat_pct' => 21, 'valid_days' => 30, 'tech_discount_limit' => 20]);
    Quotes::send($db, $tech, $lim);
    same(Quotes::get($db, $tech, $lim)['status'], 'sent', 'raised limit lets pending version go');

    // editing a sent quote creates a draft, customer still sees the sent one
    [$db, $owner, $tech] = $fresh();
    $m = $find($db, 'Marie Pospíšilová');
    $k = $key($db, $m);
    $before = Quotes::customerView($db, $k);
    $edit = $input(['customer_name' => 'Marie Pospíšilová', 'lines' => [['name' => 'Jiné okno', 'unit' => 'ks', 'qty' => '2', 'price' => 5000]]]);
    Quotes::saveDraft($db, $tech, $m, $edit);
    $g = Quotes::get($db, $tech, $m);
    check($g['has_draft'] && $g['draft_version'] !== null && $g['draft_version']['no'] === 2, 'draft v2 created');
    same(Quotes::customerView($db, $k)['version']['lines'], $before['version']['lines'], 'customer still sees v1');
    Quotes::saveDraft($db, $tech, $m, $edit);
    same(count(Quotes::get($db, $tech, $m)['versions']), 2, 'second save updates the same draft');
    $r = Quotes::send($db, $tech, $m);
    $g = Quotes::get($db, $tech, $m);
    check(abs($g['current_version']['valid_until'] - (time() + 30 * 86400)) < 5, 'valid_until = now + 30 days');
    same($g['current_version']['no'], 2, 'v2 is current');
    $cv = Quotes::customerView($db, $k);
    same($cv['version']['lines'][0]['name'], 'Jiné okno', 'customer sees v2 after re-send');
    same(count($cv['previous']), 1, 'v1 listed as previous');
    same($cv['version']['status'], 'viewed', 'first view marks viewed');
    same($count($db, $m, 'viewed'), 2, 'viewed logged once per sent version');
    Quotes::customerView($db, $k);
    same($count($db, $m, 'viewed'), 2, 'second view does not log again');

    // customer decisions
    expectErr(fn() => Quotes::customerDecide($db, $k, 'approve', '  '), 422, 'required', 'text', 'approve without name');
    expectErr(fn() => Quotes::customerDecide($db, $k, 'maybe', 'x'), 422, null, 'decision', 'bad decision');
    expectErr(fn() => Quotes::customerDecide($db, $k, 'changes', ''), 422, 'required', 'text', 'changes without text');
    Quotes::customerDecide($db, $k, 'approve', 'Marie P.');
    expectErr(fn() => Quotes::customerDecide($db, $k, 'approve', 'Marie P.'), 409, null, null, 'approve twice');
    expectErr(fn() => Quotes::customerDecide($db, $k, 'reject', ''), 409, null, null, 'reject after approve');
    same($count($db, $m, 'approved'), 1, 'one approved row');
    expectErr(fn() => Quotes::saveDraft($db, $tech, $m, $edit), 409, null, null, 'edit approved');
    same(Quotes::get($db, $tech, $m)['status'], 'approved', 'status approved');
    same(Quotes::customerView($db, $k)['version']['approved_name'], 'Marie P.', 'approved name shown');
    $ro = $find($db, 'Zdeněk Fiala');
    expectErr(fn() => Quotes::saveDraft($db, $owner, $ro, $input()), 409, null, null, 'edit rejected');
    $copy = Quotes::copy($db, $tech, $m);
    $cg = Quotes::get($db, $tech, $copy);
    same([$cg['status'], $cg['draft_version']['lines'][0]['name']], ['draft', 'Jiné okno'], 'copy is a fresh draft with lines');
    check($cg['number'] !== Quotes::get($db, $tech, $m)['number'], 'copy has new number');
    check($key($db, $copy) !== $k, 'copy has new key');

    // expired and invalid links
    $ex = $find($db, 'Hana Šimková');
    expectErr(fn() => Quotes::customerDecide($db, $key($db, $ex), 'approve', 'Hana'), 409, 'expired', null, 'decide expired');
    $ev = Quotes::customerView($db, $key($db, $ex));
    same($ev['status'], 'expired', 'expired quote viewable as expired');
    same($count($db, $ex, 'viewed'), 0, 'expired view not logged as viewed');
    expectErr(fn() => Quotes::customerView($db, 'abc'), 404, 'link_invalid', null, 'short key');
    expectErr(fn() => Quotes::customerView($db, str_repeat('0', 32)), 404, 'link_invalid', null, 'unknown key');
    $concept = $find($db, 'Lenka Veselá');
    expectErr(fn() => Quotes::customerView($db, $key($db, $concept)), 404, 'link_invalid', null, 'never-sent quote has no customer page');

    // settings and prices are owner-write
    expectErr(fn() => Quotes::saveSettings($db, $tech, ['company_name' => 'X', 'vat_pct' => 21, 'valid_days' => 30, 'tech_discount_limit' => 10]), 403, 'forbidden', null, 'tech saves settings');
    expectErr(fn() => Quotes::savePrices($db, $tech, []), 403, 'forbidden', null, 'tech saves prices');
    expectErr(fn() => Quotes::saveSettings($db, $owner, ['company_name' => 'X', 'vat_pct' => 'abc', 'valid_days' => 30, 'tech_discount_limit' => 10]), 422, null, 'vat_pct', 'bad vat');
    same(count(Quotes::prices($db)), 10, 'prices readable');
    Quotes::savePrices($db, $owner, [['name' => 'Test', 'unit' => 'ks', 'price' => 5]]);
    same(count(Quotes::prices($db)), 1, 'prices replaced');

    // dashboard
    [$db, $owner, $tech] = $fresh();
    $dash = Quotes::dashboard($db, $owner);
    same($dash['waiting'], 2, 'waiting for customer (sent + viewed)');
    same($dash['discounts_pending'], 1, 'one discount waiting');

    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
};
