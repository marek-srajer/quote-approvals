<?php
declare(strict_types=1);

final class Db
{
    public static function open(string $path): PDO
    {
        $db = new PDO('sqlite:' . $path);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $db->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 3000');
        return $db;
    }

    public static function schema(PDO $db): void
    {
        $db->exec(<<<'SQL'
CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT NOT NULL, name TEXT NOT NULL);
CREATE TABLE price_items (id INTEGER PRIMARY KEY, name TEXT NOT NULL, unit TEXT NOT NULL, price INTEGER NOT NULL, sort INTEGER NOT NULL, active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE quotes (
  id INTEGER PRIMARY KEY, number TEXT NOT NULL UNIQUE, author_id INTEGER NOT NULL REFERENCES users(id),
  customer_name TEXT NOT NULL, customer_email TEXT NOT NULL DEFAULT '', customer_phone TEXT NOT NULL DEFAULT '',
  site_address TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', quote_key TEXT NOT NULL UNIQUE,
  created_at INTEGER NOT NULL, current_version_id INTEGER, draft_version_id INTEGER);
CREATE TABLE versions (
  id INTEGER PRIMARY KEY, quote_id INTEGER NOT NULL REFERENCES quotes(id), no INTEGER NOT NULL,
  discount_pct INTEGER NOT NULL DEFAULT 0, discount_state TEXT NOT NULL DEFAULT 'none', discount_note TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL, sent_at INTEGER, viewed_at INTEGER, valid_until INTEGER,
  state TEXT NOT NULL DEFAULT 'draft', customer_comment TEXT NOT NULL DEFAULT '', approved_name TEXT NOT NULL DEFAULT '', decided_at INTEGER);
CREATE TABLE version_lines (id INTEGER PRIMARY KEY, version_id INTEGER NOT NULL REFERENCES versions(id), sort INTEGER NOT NULL,
  name TEXT NOT NULL, unit TEXT NOT NULL DEFAULT '', qty INTEGER NOT NULL, price INTEGER NOT NULL);
CREATE TABLE history (id INTEGER PRIMARY KEY, quote_id INTEGER NOT NULL REFERENCES quotes(id), at INTEGER NOT NULL,
  actor TEXT NOT NULL, actor_name TEXT NOT NULL, action TEXT NOT NULL, detail TEXT NOT NULL DEFAULT '');
CREATE INDEX idx_versions_quote ON versions(quote_id);
CREATE INDEX idx_history_quote ON history(quote_id);
SQL);
    }
}
