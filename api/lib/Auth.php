<?php
declare(strict_types=1);

final class Auth
{
    /** The acting user of a role inside one sandbox: owner = first owner, tech = first technician. */
    public static function actor(PDO $db, string $role): array
    {
        $u = $db->prepare('SELECT id, name FROM users WHERE role = ? ORDER BY id LIMIT 1');
        $u->execute([$role]);
        $r = $u->fetch();
        if (!$r) throw new HttpError(403, 'forbidden');
        return ['role' => $role, 'user_id' => (int)$r['id'], 'name' => $r['name']];
    }

    public static function require(array $actor, string ...$roles): void
    {
        if (!in_array($actor['role'], $roles, true)) throw new HttpError(403, 'forbidden');
    }
}
