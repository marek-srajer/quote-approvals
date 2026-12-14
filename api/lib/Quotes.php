<?php
declare(strict_types=1);

final class Quotes
{
    // ---------- helpers ----------

    public static function settings(PDO $db): array
    {
        $s = $db->query('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
        return [
            'company_name' => $s['company_name'], 'vat_pct' => (int)$s['vat_pct'], 'valid_days' => (int)$s['valid_days'],
            'tech_discount_limit' => (int)$s['tech_discount_limit'], 'lang' => $s['lang'],
        ];
    }

    private static function one(PDO $db, string $sql, array $p): ?array
    {
        $st = $db->prepare($sql);
        $st->execute($p);
        return $st->fetch() ?: null;
    }

    private static function all(PDO $db, string $sql, array $p = []): array
    {
        $st = $db->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    private static function load(PDO $db, array $actor, int $id): array
    {
        $q = self::one($db, 'SELECT * FROM quotes WHERE id = ?', [$id]);
        if (!$q) throw new HttpError(404, 'not_found');
        if ($actor['role'] === 'tech' && (int)$q['author_id'] !== $actor['user_id']) throw new HttpError(403, 'forbidden');
        return $q;
    }

    private static function ver(PDO $db, ?int $id): ?array
    {
        return $id ? self::one($db, 'SELECT * FROM versions WHERE id = ?', [$id]) : null;
    }

    private static function status(?array $cur): string
    {
        if (!$cur) return 'draft';
        if (in_array($cur['state'], ['sent', 'viewed'], true) && (int)$cur['valid_until'] < time()) return 'expired';
        return $cur['state'];
    }

    private static function log(PDO $db, int $qid, array $actor, string $action, string $detail = ''): void
    {
        $db->prepare('INSERT INTO history(quote_id, at, actor, actor_name, action, detail) VALUES(?,?,?,?,?,?)')
           ->execute([$qid, time(), $actor['role'], $actor['name'], $action, $detail]);
    }

    private static function customerActor(array $q): array
    {
        return ['role' => 'customer', 'user_id' => null, 'name' => $q['customer_name']];
    }

    /** Version row + lines + totals. */
    private static function full(PDO $db, array $v, int $vat): array
    {
        $lines = self::all($db, 'SELECT name, unit, qty, price FROM version_lines WHERE version_id = ? ORDER BY sort', [$v['id']]);
        $t = Money::totals(array_map(fn($l) => ['qty' => (int)$l['qty'], 'price' => (int)$l['price']], $lines), (int)$v['discount_pct'], $vat);
        foreach ($lines as $i => &$l) { $l['qty'] = (int)$l['qty']; $l['price'] = (int)$l['price']; $l['amount'] = $t['lines'][$i]; }
        unset($l);
        $ints = ['id', 'no', 'discount_pct', 'sent_at', 'viewed_at', 'valid_until', 'decided_at'];
        foreach ($ints as $k) $v[$k] = $v[$k] === null ? null : (int)$v[$k];
        unset($v['quote_id'], $v['created_at']);
        return $v + ['status' => self::status($v), 'lines' => $lines, 'totals' => $t];
    }

    private static function replaceLines(PDO $db, int $vid, array $lines): void
    {
        $db->prepare('DELETE FROM version_lines WHERE version_id = ?')->execute([$vid]);
        $ins = $db->prepare('INSERT INTO version_lines(version_id, sort, name, unit, qty, price) VALUES(?,?,?,?,?,?)');
        foreach ($lines as $i => $l) $ins->execute([$vid, $i, $l['name'], $l['unit'], $l['qty'], $l['price']]);
    }

    private static function newQuote(PDO $db, array $actor, array $in, string $action, string $detail = ''): int
    {
        $n = (int)$db->query("SELECT COALESCE(MAX(CAST(substr(number, 8) AS INTEGER)), 0) FROM quotes")->fetchColumn() + 1;
        $now = time();
        $db->beginTransaction();
        $db->prepare('INSERT INTO quotes(number, author_id, customer_name, customer_email, customer_phone, site_address, note, quote_key, created_at) VALUES(?,?,?,?,?,?,?,?,?)')
           ->execute([sprintf('N-%s-%03d', date('Y'), $n), $actor['user_id'], $in['customer_name'], $in['customer_email'], $in['customer_phone'],
                      $in['site_address'], $in['note'], bin2hex(random_bytes(16)), $now]);
        $qid = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO versions(quote_id, no, discount_pct, created_at) VALUES(?,1,?,?)")->execute([$qid, $in['discount_pct'], $now]);
        $vid = (int)$db->lastInsertId();
        self::replaceLines($db, $vid, $in['lines']);
        $db->prepare('UPDATE quotes SET draft_version_id = ? WHERE id = ?')->execute([$vid, $qid]);
        self::log($db, $qid, $actor, $action, $detail);
        $db->commit();
        return $qid;
    }

    private static function summary(PDO $db, array $q, int $vat): array
    {
        $cur = self::ver($db, $q['current_version_id'] === null ? null : (int)$q['current_version_id']);
        $drf = self::ver($db, $q['draft_version_id'] === null ? null : (int)$q['draft_version_id']);
        $shown = $cur ?? $drf;
        $f = $shown ? self::full($db, $shown, $vat) : null;
        $work = $drf ?? $cur;
        $last = (int)self::one($db, 'SELECT MAX(at) m FROM history WHERE quote_id = ?', [$q['id']])['m'];
        return [
            'id' => (int)$q['id'], 'number' => $q['number'], 'customer_name' => $q['customer_name'], 'author_id' => (int)$q['author_id'],
            'status' => self::status($cur), 'total' => $f ? $f['totals']['total'] : 0,
            'has_draft' => $cur !== null && $drf !== null,
            'discount_pending' => $work !== null && $work['discount_state'] === 'pending',
            'discount_pct' => $work ? (int)$work['discount_pct'] : 0,
            'sent_at' => $cur && $cur['sent_at'] !== null ? (int)$cur['sent_at'] : null,
            'valid_until' => $cur && $cur['valid_until'] !== null ? (int)$cur['valid_until'] : null,
            'decided_at' => $cur && $cur['decided_at'] !== null ? (int)$cur['decided_at'] : null,
            'created_at' => (int)$q['created_at'], 'updated_at' => $last,
        ];
    }

    // ---------- quotes ----------

    public static function list(PDO $db, array $actor, ?string $state, ?string $q): array
    {
        Auth::require($actor, 'owner', 'tech');
        $vat = self::settings($db)['vat_pct'];
        $sql = 'SELECT q.*, u.name AS author_name FROM quotes q JOIN users u ON u.id = q.author_id WHERE 1=1';
        $p = [];
        if ($actor['role'] === 'tech') { $sql .= ' AND q.author_id = ?'; $p[] = $actor['user_id']; }
        if ($q !== null && trim($q) !== '') {
            $sql .= " AND (q.number LIKE ? ESCAPE '\\' OR q.customer_name LIKE ? ESCAPE '\\')";
            $like = '%' . addcslashes(trim($q), '%_\\') . '%';
            array_push($p, $like, $like);
        }
        $out = [];
        foreach (self::all($db, $sql, $p) as $row) {
            $s = self::summary($db, $row, $vat) + ['author_name' => $row['author_name']];
            if ($state === null || $state === '' || $state === 'all') { /* all */ }
            elseif ($state === 'discount_pending') { if (!$s['discount_pending']) continue; }
            elseif ($s['status'] !== $state) continue;
            $out[] = $s;
        }
        usort($out, fn($a, $b) => $b['updated_at'] <=> $a['updated_at']);
        return $out;
    }

    public static function get(PDO $db, array $actor, int $id): array
    {
        Auth::require($actor, 'owner', 'tech');
        $q = self::load($db, $actor, $id);
        $vat = self::settings($db)['vat_pct'];
        $versions = array_map(fn($v) => self::full($db, $v, $vat), self::all($db, 'SELECT * FROM versions WHERE quote_id = ? ORDER BY no', [$id]));
        $cur = $drf = null;
        foreach ($versions as &$v) {
            $v['is_current'] = $v['id'] === (int)$q['current_version_id'];
            $v['is_draft'] = $v['id'] === (int)$q['draft_version_id'];
            if ($v['is_current']) $cur = $v;
            if ($v['is_draft']) $drf = $v;
        }
        unset($v);
        $author = self::one($db, 'SELECT name FROM users WHERE id = ?', [$q['author_id']]);
        return [
            'id' => (int)$q['id'], 'number' => $q['number'], 'author_id' => (int)$q['author_id'], 'author_name' => $author['name'],
            'customer_name' => $q['customer_name'], 'customer_email' => $q['customer_email'], 'customer_phone' => $q['customer_phone'],
            'site_address' => $q['site_address'], 'note' => $q['note'], 'created_at' => (int)$q['created_at'],
            'status' => $cur ? $cur['status'] : 'draft', 'has_draft' => $cur !== null && $drf !== null,
            'quote_key' => $cur ? $q['quote_key'] : null,
            'current_version' => $cur, 'draft_version' => $drf, 'versions' => $versions, 'vat_pct' => $vat,
            'history' => array_map(fn($h) => ['at' => (int)$h['at']] + $h, self::all($db, 'SELECT at, actor, actor_name, action, detail FROM history WHERE quote_id = ? ORDER BY at, id', [$id])),
        ];
    }

    public static function create(PDO $db, array $actor, array $input): int
    {
        Auth::require($actor, 'owner', 'tech');
        return self::newQuote($db, $actor, Validate::quote($input), 'created');
    }

    public static function saveDraft(PDO $db, array $actor, int $id, array $input): void
    {
        Auth::require($actor, 'owner', 'tech');
        $q = self::load($db, $actor, $id);
        $in = Validate::quote($input);
        $cur = self::ver($db, $q['current_version_id'] === null ? null : (int)$q['current_version_id']);
        $drf = self::ver($db, $q['draft_version_id'] === null ? null : (int)$q['draft_version_id']);
        if ($cur && in_array($cur['state'], ['approved', 'rejected'], true)) throw new HttpError(409, 'locked');
        $db->beginTransaction();
        $db->prepare('UPDATE quotes SET customer_name=?, customer_email=?, customer_phone=?, site_address=?, note=? WHERE id=?')
           ->execute([$in['customer_name'], $in['customer_email'], $in['customer_phone'], $in['site_address'], $in['note'], $id]);
        if ($drf) {
            $prev = $drf;
        } else {
            $no = (int)self::one($db, 'SELECT MAX(no) m FROM versions WHERE quote_id = ?', [$id])['m'] + 1;
            $db->prepare('INSERT INTO versions(quote_id, no, discount_pct, discount_state, discount_note, created_at) VALUES(?,?,?,?,?,?)')
               ->execute([$id, $no, $cur['discount_pct'], $cur['discount_state'], $cur['discount_note'], time()]);
            $vid = (int)$db->lastInsertId();
            $db->prepare('UPDATE quotes SET draft_version_id = ? WHERE id = ?')->execute([$vid, $id]);
            $prev = self::ver($db, $vid);
        }
        $same = (int)$prev['discount_pct'] === $in['discount_pct']; // changing the discount voids any earlier decision
        $db->prepare('UPDATE versions SET discount_pct=?, discount_state=?, discount_note=? WHERE id=?')
           ->execute([$in['discount_pct'], $same ? $prev['discount_state'] : 'none', $same ? $prev['discount_note'] : '', $prev['id']]);
        self::replaceLines($db, (int)$prev['id'], $in['lines']);
        self::log($db, $id, $actor, 'edited', $cur ? 'v' . $prev['no'] : '');
        $db->commit();
    }

    public static function send(PDO $db, array $actor, int $id): array
    {
        Auth::require($actor, 'owner', 'tech');
        $q = self::load($db, $actor, $id);
        $set = self::settings($db);
        $drf = self::ver($db, $q['draft_version_id'] === null ? null : (int)$q['draft_version_id']);
        if (!$drf) throw new HttpError(409, 'nothing_to_send');
        if ((int)$db->query('SELECT COUNT(*) FROM version_lines WHERE version_id = ' . (int)$drf['id'])->fetchColumn() === 0) throw new HttpError(422, 'required', 'lines');
        if ($q['customer_email'] === '') throw new HttpError(422, 'required', 'customer_email');
        $pct = (int)$drf['discount_pct'];
        $ds = $drf['discount_state'];
        if ($actor['role'] === 'tech' && $pct > $set['tech_discount_limit'] && $ds !== 'approved') {
            if ($ds === 'pending') throw new HttpError(409, 'discount_pending');
            if ($ds === 'rejected') throw new HttpError(409, 'discount_rejected');
            $db->beginTransaction();
            $db->prepare("UPDATE versions SET discount_state='pending' WHERE id=? AND discount_state='none'")->execute([$drf['id']]);
            self::log($db, $id, $actor, 'discount_requested', $pct . ' %');
            $db->commit();
            throw new HttpError(409, 'discount_needs_approval');
        }
        $now = time();
        $db->beginTransaction();
        // guarded update: a second click finds no draft and changes nothing
        $n = $db->prepare('UPDATE quotes SET current_version_id = draft_version_id, draft_version_id = NULL WHERE id = ? AND draft_version_id = ?');
        $n->execute([$id, $drf['id']]);
        if ($n->rowCount() !== 1) { $db->rollBack(); throw new HttpError(409, 'nothing_to_send'); }
        $db->prepare("UPDATE versions SET state='sent', sent_at=?, valid_until=?, viewed_at=NULL, decided_at=NULL, customer_comment='', approved_name='',
                      discount_state = CASE WHEN discount_state = 'approved' THEN 'approved' ELSE 'none' END WHERE id=?")
           ->execute([$now, $now + $set['valid_days'] * 86400, $drf['id']]);
        self::log($db, $id, $actor, 'sent', (int)$drf['no'] > 1 ? 'v' . $drf['no'] : '');
        $db->commit();

        $cs = $set['lang'] === 'cs';
        $until = $cs ? date('j. n. Y', $now + $set['valid_days'] * 86400) : date('j M Y', $now + $set['valid_days'] * 86400);
        $subject = ($cs ? 'Cenová nabídka ' : 'Quote ') . $q['number'] . ' – ' . $set['company_name'];
        $body = $cs
            ? "Dobrý den, {$q['customer_name']},\n\nposíláme Vám cenovou nabídku {$q['number']}. Platí do $until.\n\nNabídku si můžete prohlédnout a schválit na odkazu:\n{link}\n\nS pozdravem\n{$actor['name']}\n{$set['company_name']}"
            : "Hello {$q['customer_name']},\n\nplease find quote {$q['number']} at the link below. It is valid until $until.\n\nYou can review and approve it here:\n{link}\n\nKind regards\n{$actor['name']}\n{$set['company_name']}";
        return ['quote_key' => $q['quote_key'], 'email_preview' => ['to' => $q['customer_email'], 'subject' => $subject, 'body' => $body]];
    }

    public static function decideDiscount(PDO $db, array $actor, int $id, bool $approve, string $note): void
    {
        Auth::require($actor, 'owner');
        $q = self::load($db, $actor, $id);
        $note = Validate::text($note, 2000, false, 'note');
        $work = self::ver($db, $q['draft_version_id'] !== null ? (int)$q['draft_version_id'] : ($q['current_version_id'] !== null ? (int)$q['current_version_id'] : null));
        if (!$work || $work['discount_state'] !== 'pending') throw new HttpError(409, 'not_pending');
        $db->beginTransaction();
        $u = $db->prepare("UPDATE versions SET discount_state=?, discount_note=? WHERE id=? AND discount_state='pending'");
        $u->execute([$approve ? 'approved' : 'rejected', $note, $work['id']]);
        if ($u->rowCount() !== 1) { $db->rollBack(); throw new HttpError(409, 'not_pending'); }
        self::log($db, $id, $actor, $approve ? 'discount_approved' : 'discount_rejected', $note);
        $db->commit();
    }

    public static function copy(PDO $db, array $actor, int $id): int
    {
        Auth::require($actor, 'owner', 'tech');
        $q = self::load($db, $actor, $id);
        $src = self::ver($db, (int)($q['current_version_id'] ?? $q['draft_version_id']));
        $f = self::full($db, $src, 21);
        $in = [
            'customer_name' => $q['customer_name'], 'customer_email' => $q['customer_email'], 'customer_phone' => $q['customer_phone'],
            'site_address' => $q['site_address'], 'note' => $q['note'], 'discount_pct' => (int)$src['discount_pct'],
            'lines' => array_map(fn($l) => ['name' => $l['name'], 'unit' => $l['unit'], 'qty' => $l['qty'], 'price' => $l['price']], $f['lines']),
        ];
        return self::newQuote($db, $actor, $in, 'copied', $q['number']);
    }

    // ---------- customer (by quote key, no session) ----------

    private static function byKey(PDO $db, string $key): array
    {
        $q = preg_match('/^[0-9a-f]{32}$/', $key) ? self::one($db, 'SELECT * FROM quotes WHERE quote_key = ?', [$key]) : null;
        if (!$q || $q['current_version_id'] === null) throw new HttpError(404, 'link_invalid');
        return $q;
    }

    public static function customerView(PDO $db, string $quoteKey): array
    {
        $q = self::byKey($db, $quoteKey);
        $set = self::settings($db);
        $cur = self::ver($db, (int)$q['current_version_id']);
        if ($cur['state'] === 'sent' && self::status($cur) === 'sent') {
            $db->beginTransaction();
            $u = $db->prepare("UPDATE versions SET state='viewed', viewed_at=? WHERE id=? AND state='sent'");
            $u->execute([time(), $cur['id']]);
            if ($u->rowCount() === 1) self::log($db, (int)$q['id'], self::customerActor($q), 'viewed', (int)$cur['no'] > 1 ? 'v' . $cur['no'] : '');
            $db->commit();
            $cur = self::ver($db, (int)$q['current_version_id']);
        }
        $version = self::full($db, $cur, $set['vat_pct']);
        $prev = self::all($db, 'SELECT * FROM versions WHERE quote_id = ? AND id != ? AND sent_at IS NOT NULL ORDER BY no DESC', [$q['id'], $cur['id']]);
        return [
            'company_name' => $set['company_name'], 'lang' => $set['lang'], 'number' => $q['number'], 'customer_name' => $q['customer_name'],
            'site_address' => $q['site_address'], 'status' => $version['status'], 'vat_pct' => $set['vat_pct'],
            'can_decide' => in_array($version['status'], ['sent', 'viewed'], true),
            'version' => $version, 'previous' => array_map(fn($v) => self::full($db, $v, $set['vat_pct']), $prev),
        ];
    }

    public static function customerDecide(PDO $db, string $quoteKey, string $decision, string $text): void
    {
        $q = self::byKey($db, $quoteKey);
        if (!in_array($decision, ['approve', 'changes', 'reject'], true)) throw new HttpError(422, 'invalid', 'decision');
        $text = Validate::text($text, $decision === 'approve' ? 120 : 2000, $decision !== 'reject', 'text');
        $cur = self::ver($db, (int)$q['current_version_id']);
        if (self::status($cur) === 'expired') throw new HttpError(409, 'expired');
        $state = ['approve' => 'approved', 'changes' => 'changes', 'reject' => 'rejected'][$decision];
        $db->beginTransaction();
        $u = $db->prepare("UPDATE versions SET state=?, customer_comment=?, approved_name=?, decided_at=? WHERE id=? AND state IN ('sent','viewed') AND valid_until >= ?");
        $u->execute([$state, $decision === 'approve' ? '' : $text, $decision === 'approve' ? $text : '', time(), $cur['id'], time()]);
        if ($u->rowCount() !== 1) { $db->rollBack(); throw new HttpError(409, 'already_decided'); }
        if ($decision !== 'changes' && $q['draft_version_id'] !== null) { // final decision: drop the work in progress
            $db->prepare('UPDATE quotes SET draft_version_id = NULL WHERE id = ?')->execute([$q['id']]);
            $db->prepare('DELETE FROM version_lines WHERE version_id = ?')->execute([$q['draft_version_id']]);
            $db->prepare('DELETE FROM versions WHERE id = ?')->execute([$q['draft_version_id']]);
        }
        self::log($db, (int)$q['id'], self::customerActor($q), $state === 'approved' ? 'approved' : $state, $text);
        $db->commit();
    }

    // ---------- price list, settings, dashboard ----------

    public static function prices(PDO $db): array
    {
        return array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'unit' => $r['unit'], 'price' => (int)$r['price']],
            self::all($db, 'SELECT id, name, unit, price FROM price_items WHERE active = 1 ORDER BY sort, id'));
    }

    public static function savePrices(PDO $db, array $actor, $items): void
    {
        Auth::require($actor, 'owner');
        if (!is_array($items) || count($items) > 200) throw new HttpError(422, 'invalid', 'prices');
        $rows = [];
        foreach (array_values($items) as $i => $it) {
            if (!is_array($it)) throw new HttpError(422, 'invalid', "prices.$i");
            $rows[] = [Validate::text($it['name'] ?? '', 160, true, "prices.$i.name"), Validate::text($it['unit'] ?? '', 20, false, "prices.$i.unit"),
                       Validate::int($it['price'] ?? null, 0, 10000000, "prices.$i.price"), $i];
        }
        $db->beginTransaction();
        $db->exec('DELETE FROM price_items');
        $ins = $db->prepare('INSERT INTO price_items(name, unit, price, sort) VALUES(?,?,?,?)');
        foreach ($rows as $r) $ins->execute($r);
        $db->commit();
    }

    public static function saveSettings(PDO $db, array $actor, $in): void
    {
        Auth::require($actor, 'owner');
        if (!is_array($in)) throw new HttpError(422, 'invalid');
        $v = [
            'company_name' => Validate::text($in['company_name'] ?? '', 120, true, 'company_name'),
            'vat_pct' => (string)Validate::int($in['vat_pct'] ?? null, 0, 100, 'vat_pct'),
            'valid_days' => (string)Validate::int($in['valid_days'] ?? null, 1, 365, 'valid_days'),
            'tech_discount_limit' => (string)Validate::int($in['tech_discount_limit'] ?? null, 0, 100, 'tech_discount_limit'),
        ];
        $db->beginTransaction();
        foreach ($v as $k => $val) $db->prepare('UPDATE settings SET value = ? WHERE key = ?')->execute([$val, $k]);
        $db->commit();
    }

    public static function dashboard(PDO $db, array $actor): array
    {
        $rows = self::list($db, $actor, null, null);
        $month = (int)strtotime(date('Y-m-01'));
        $ok = array_filter($rows, fn($r) => $r['status'] === 'approved' && $r['decided_at'] >= $month);
        return [
            'waiting' => count(array_filter($rows, fn($r) => in_array($r['status'], ['sent', 'viewed'], true))),
            'to_edit' => count(array_filter($rows, fn($r) => in_array($r['status'], ['draft', 'changes'], true))),
            'approved_count' => count($ok), 'approved_total' => array_sum(array_column($ok, 'total')),
            'discounts_pending' => count(array_filter($rows, fn($r) => $r['discount_pending'])),
        ];
    }
}
