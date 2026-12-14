<?php
declare(strict_types=1);

final class HttpError extends Exception
{
    public function __construct(public int $status, public string $err, public ?string $field = null)
    {
        parent::__construct($err);
    }
}

final class Validate
{
    public static function len(string $s): int
    {
        $p = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
        if ($p === false) throw new HttpError(422, 'invalid');
        return count($p);
    }

    /** Trimmed string within the length limit; 422 with the field name otherwise. */
    public static function text($v, int $max, bool $required, string $field): string
    {
        if ($v === null) $v = '';
        if (!is_string($v)) throw new HttpError(422, 'invalid', $field);
        $v = trim($v);
        if ($v === '' && $required) throw new HttpError(422, 'required', $field);
        $n = @self::len($v);
        if ($n > $max) throw new HttpError(422, 'too_long', $field);
        return $v;
    }

    /** Whole number in [$min,$max] from int or digit string. */
    public static function int($v, int $min, int $max, string $field): int
    {
        if (is_string($v) && preg_match('/^\d{1,12}$/', trim($v))) $v = (int)trim($v);
        if (!is_int($v) || $v < $min || $v > $max) throw new HttpError(422, 'invalid', $field);
        return $v;
    }

    public static function qty($v, string $field): int
    {
        if (is_int($v) || is_float($v)) $v = (string)$v;
        $q = is_string($v) ? Money::parseQty($v) : null;
        if ($q === null) throw new HttpError(422, 'invalid', $field);
        return $q;
    }

    /** Normalised quote input: customer fields, discount_pct, lines. */
    public static function quote($in): array
    {
        if (!is_array($in)) throw new HttpError(422, 'invalid');
        $email = self::text($in['customer_email'] ?? '', 160, false, 'customer_email');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new HttpError(422, 'invalid', 'customer_email');
        $lines = $in['lines'] ?? [];
        if (!is_array($lines) || count($lines) > 100) throw new HttpError(422, 'invalid', 'lines');
        $out = [];
        foreach (array_values($lines) as $i => $l) {
            if (!is_array($l)) throw new HttpError(422, 'invalid', "lines.$i");
            $out[] = [
                'name' => self::text($l['name'] ?? '', 160, true, "lines.$i.name"),
                'unit' => self::text($l['unit'] ?? '', 20, false, "lines.$i.unit"),
                'qty' => self::qty($l['qty'] ?? null, "lines.$i.qty"),
                'price' => self::int($l['price'] ?? null, 0, 10000000, "lines.$i.price"),
            ];
        }
        return [
            'customer_name' => self::text($in['customer_name'] ?? '', 120, true, 'customer_name'),
            'customer_email' => $email,
            'customer_phone' => self::text($in['customer_phone'] ?? '', 40, false, 'customer_phone'),
            'site_address' => self::text($in['site_address'] ?? '', 240, false, 'site_address'),
            'note' => self::text($in['note'] ?? '', 2000, false, 'note'),
            'discount_pct' => self::int($in['discount_pct'] ?? 0, 0, 100, 'discount_pct'),
            'lines' => $out,
        ];
    }
}
