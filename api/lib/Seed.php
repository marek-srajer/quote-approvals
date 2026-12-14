<?php
declare(strict_types=1);

/** Builds the clean template database: 8 quotes in different states over the last six weeks. */
final class Seed
{
    private const DAY = 86400;

    // [author(0=owner,1=tech Jan,2=tech Eva), createdDaysAgo, versions, history]
    // version: lines [[priceIdx, qty]], disc %, dstate, sent/viewed/decided days ago, state, comment key
    private static function quotes(): array
    {
        $v = fn(array $lines, string $state, array $o = []) => $o + ['lines' => $lines, 'state' => $state, 'disc' => 0, 'dstate' => 'none'];
        return [
            0 => [2, 1, [$v([[0, '3'], [7, '6'], [6, '3'], [4, '2,4']], 'draft')],
                [[1, 't2', 'created', '']]],
            1 => [1, 3, [$v([[1, '4'], [2, '1'], [7, '12'], [8, '40']], 'draft', ['disc' => 15, 'dstate' => 'pending'])],
                [[3, 't1', 'created', ''], [2.5, 't1', 'edited', ''], [2, 't1', 'discount_requested', '15 %']]],
            2 => [1, 4, [$v([[0, '5'], [4, '6'], [7, '8'], [6, '5']], 'sent', ['sent' => 3])],
                [[4, 't1', 'created', ''], [3, 't1', 'sent', '']]],
            3 => [2, 7, [$v([[1, '2'], [5, '3,5'], [7, '5'], [9, '2']], 'viewed', ['disc' => 5, 'sent' => 6, 'viewed' => 5])],
                [[7, 't2', 'created', ''], [6, 't2', 'sent', ''], [5, 'c', 'viewed', '']]],
            4 => [1, 40, [
                $v([[1, '3'], [2, '1'], [6, '4'], [7, '10']], 'changes', ['sent' => 38, 'viewed' => 37, 'decided' => 36, 'comment' => 'changes1']),
                $v([[1, '3'], [2, '1'], [6, '4'], [7, '10'], [4, '1,8'], [9, '3']], 'changes', ['sent' => 21, 'viewed' => 20, 'decided' => 18, 'comment' => 'changes2']),
            ], [[40, 't1', 'created', ''], [38, 't1', 'sent', ''], [37, 'c', 'viewed', ''], [36, 'c', 'changes', '@changes1'],
                [33, 't1', 'edited', 'v2'], [21, 't1', 'sent', 'v2'], [20, 'c', 'viewed', 'v2'], [18, 'c', 'changes', '@changes2']]],
            5 => [0, 17, [$v([[3, '1'], [1, '2'], [6, '3'], [7, '9'], [8, '60']], 'approved', ['sent' => 15, 'viewed' => 14, 'decided' => 12, 'approved' => true])],
                [[17, 'o', 'created', ''], [15, 'o', 'sent', ''], [14, 'c', 'viewed', ''], [12, 'c', 'approved', '=name']]],
            6 => [2, 13, [$v([[1, '5'], [7, '14'], [6, '5'], [4, '4']], 'rejected', ['sent' => 11, 'viewed' => 10, 'decided' => 9, 'comment' => 'reject'])],
                [[13, 't2', 'created', ''], [11, 't2', 'sent', ''], [10, 'c', 'viewed', ''], [9, 'c', 'rejected', '@reject']]],
            7 => [1, 36, [$v([[0, '4'], [4, '3'], [7, '6']], 'sent', ['sent' => 35])],
                [[36, 't1', 'created', ''], [35, 't1', 'sent', '']]],
        ];
    }

    public static function build(string $lang, string $path): void
    {
        $T = require __DIR__ . '/seed-' . ($lang === 'en' ? 'en' : 'cs') . '.php';
        $now = time();
        $db = Db::open($path);
        Db::schema($db);
        $db->beginTransaction();
        $ins = fn(string $sql, array $p) => $db->prepare($sql)->execute($p);

        foreach (['company_name' => 'Okna Pod Lesem', 'vat_pct' => '21', 'valid_days' => '30', 'tech_discount_limit' => '10',
                  'lang' => $lang === 'en' ? 'en' : 'cs', 'created_at' => (string)$now] as $k => $val) {
            $ins('INSERT INTO settings(key,value) VALUES(?,?)', [$k, $val]);
        }
        $users = [[1, 'owner', $T['owner']], [2, 'tech', $T['techs'][0]], [3, 'tech', $T['techs'][1]]];
        foreach ($users as $u) $ins('INSERT INTO users(id,role,name) VALUES(?,?,?)', $u);
        foreach ($T['prices'] as $i => $p) $ins('INSERT INTO price_items(name,unit,price,sort) VALUES(?,?,?,?)', [$p[0], $p[1], $p[2], $i]);

        $quotes = self::quotes();
        $order = array_keys($quotes);
        usort($order, fn($a, $b) => $quotes[$b][1] <=> $quotes[$a][1]); // oldest gets the lowest number
        foreach ($order as $n => $i) {
            [$author, $age, $versions, $hist] = $quotes[$i];
            $c = $T['customers'][$i];
            $created = $now - (int)($age * self::DAY);
            $ins('INSERT INTO quotes(number,author_id,customer_name,customer_email,customer_phone,site_address,note,quote_key,created_at) VALUES(?,?,?,?,?,?,?,?,?)',
                [sprintf('N-2026-%03d', $n + 1), $author + 1, $c[0], $c[1], $c[2], $c[3], $c[4], bin2hex(random_bytes(16)), $created]);
            $qid = (int)$db->lastInsertId();
            $vid = 0;
            foreach ($versions as $no => $ver) {
                $day = fn(string $k) => isset($ver[$k]) ? $now - (int)($ver[$k] * self::DAY) : null;
                $sent = $day('sent');
                $ins('INSERT INTO versions(quote_id,no,discount_pct,discount_state,created_at,sent_at,viewed_at,valid_until,state,customer_comment,approved_name,decided_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$qid, $no + 1, $ver['disc'], $ver['dstate'], $created, $sent, $day('viewed'), $sent ? $sent + 30 * self::DAY : null, $ver['state'],
                     isset($ver['comment']) ? $T['text'][$ver['comment']] : '', !empty($ver['approved']) ? $c[0] : '', $day('decided')]);
                $vid = (int)$db->lastInsertId();
                foreach ($ver['lines'] as $s => [$pi, $qty]) {
                    $p = $T['prices'][$pi];
                    $ins('INSERT INTO version_lines(version_id,sort,name,unit,qty,price) VALUES(?,?,?,?,?,?)', [$vid, $s, $p[0], $p[1], Money::parseQty($qty), $p[2]]);
                }
            }
            $draft = $versions[count($versions) - 1]['state'] === 'draft';
            $db->prepare('UPDATE quotes SET current_version_id=?, draft_version_id=? WHERE id=?')
               ->execute([$draft ? null : $vid, $draft ? $vid : null, $qid]);
            foreach ($hist as [$d, $who, $action, $detail]) {
                $name = ['o' => $users[0][2], 't1' => $users[1][2], 't2' => $users[2][2], 'c' => $c[0]][$who];
                $detail = $detail === '=name' ? $c[0] : ($detail !== '' && $detail[0] === '@' ? $T['text'][substr($detail, 1)] : $detail);
                $ins('INSERT INTO history(quote_id,at,actor,actor_name,action,detail) VALUES(?,?,?,?,?,?)',
                    [$qid, $now - (int)($d * self::DAY), ['o' => 'owner', 't1' => 'tech', 't2' => 'tech', 'c' => 'customer'][$who], $name, $action, $detail]);
            }
        }
        $db->commit();
    }
}
