<?php
declare(strict_types=1);

final class Sandbox
{
    public static function validId(string $id): bool
    {
        return (bool)preg_match('/^[0-9a-f]{16}$/', $id);
    }

    public static function path(string $id, string $dataDir): string
    {
        return rtrim($dataDir, '/') . "/sb-$id.sqlite";
    }

    public static function create(string $lang, string $dataDir): string
    {
        $lang = $lang === 'en' ? 'en' : 'cs';
        $dataDir = rtrim($dataDir, '/');
        if (!is_dir($dataDir)) mkdir($dataDir, 0775, true);
        $tpl = "$dataDir/template-$lang.sqlite";
        if (!is_file($tpl)) {
            $tmp = $tpl . '.' . bin2hex(random_bytes(4)) . '.tmp';
            Seed::build($lang, $tmp);
            rename($tmp, $tpl); // atomic, concurrent builders are harmless
        }
        $id = bin2hex(random_bytes(8));
        $dst = self::path($id, $dataDir);
        if (!copy($tpl, $dst)) throw new RuntimeException('copy failed');
        $db = Db::open($dst);
        $delta = time() - (int)$db->query("SELECT value FROM settings WHERE key='created_at'")->fetchColumn();
        $db->beginTransaction();
        foreach ([['quotes', 'created_at'], ['history', 'at'], ['versions', 'created_at'], ['versions', 'sent_at'],
                  ['versions', 'viewed_at'], ['versions', 'valid_until'], ['versions', 'decided_at']] as [$t, $c]) {
            $db->exec("UPDATE $t SET $c = $c + $delta WHERE $c IS NOT NULL");
        }
        $db->exec("UPDATE quotes SET quote_key = lower(hex(randomblob(16)))");
        $db->exec("UPDATE settings SET value = '" . time() . "' WHERE key='created_at'");
        $db->commit();
        return $id;
    }

    public static function open(string $id, string $dataDir): ?PDO
    {
        if (!self::validId($id)) return null;
        $p = self::path($id, $dataDir);
        return is_file($p) ? Db::open($p) : null;
    }

    public static function touch(string $id, string $dataDir): void
    {
        if (self::validId($id)) @touch(self::path($id, $dataDir));
    }

    /** Deletes copies idle longer than $ttl, then the least recently active ones above $cap. Returns deleted count. */
    public static function cleanup(string $dataDir, int $ttl = 86400, int $cap = 300): int
    {
        $files = [];
        foreach (glob(rtrim($dataDir, '/') . '/sb-*.sqlite') ?: [] as $f) $files[$f] = (int)filemtime($f);
        asort($files);
        $n = 0;
        $left = count($files);
        foreach ($files as $f => $m) {
            if ($m < time() - $ttl || $left > $cap) { @unlink($f); $n++; $left--; }
        }
        return $n;
    }

    public static function lang(PDO $db): string
    {
        return (string)$db->query("SELECT value FROM settings WHERE key='lang'")->fetchColumn() ?: 'cs';
    }
}
