<?php
declare(strict_types=1);

final class Money
{
    /** Integer division rounded half up (non-negative values). */
    public static function div(int $n, int $d): int
    {
        return intdiv(2 * $n + $d, 2 * $d);
    }

    /** "1,5" -> 150 (hundredths); null when not a valid quantity (max 2 decimals, 0 < x <= 99999). */
    public static function parseQty(string $s): ?int
    {
        $s = trim($s);
        if (!preg_match('/^(\d{1,6})(?:[.,](\d{1,2}))?$/', $s, $m)) return null;
        $v = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
        return ($v > 0 && $v <= 9999900) ? $v : null;
    }

    /** $lines = [['qty'=>hundredths,'price'=>CZK]]; subtotal/discount/lines in haléře, rest in CZK. */
    public static function totals(array $lines, int $discountPct, int $vatPct): array
    {
        $out = [];
        $sub = 0;
        foreach ($lines as $l) { $a = $l['qty'] * $l['price']; $out[] = $a; $sub += $a; }
        $disc = self::div($sub * $discountPct, 100);
        $base = self::div($sub - $disc, 100);
        $vat = self::div($base * $vatPct, 100);
        return ['lines' => $out, 'subtotal' => $sub, 'discount' => $disc, 'base' => $base, 'vat' => $vat, 'total' => $base + $vat];
    }
}
