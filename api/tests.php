<?php
// Usage: php api/tests.php [money|sandbox|quotes|http]   (no argument = all)
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(function ($no, $str, $file, $line) { if (!(error_reporting() & $no)) return false; throw new ErrorException($str, 0, $no, $file, $line); });

$GLOBALS['fails'] = 0;
$GLOBALS['count'] = 0;
function check(bool $ok, string $msg): void
{
    $GLOBALS['count']++;
    if (!$ok) { $GLOBALS['fails']++; echo "FAIL: $msg\n"; }
}
function same($a, $b, string $msg): void
{
    check($a === $b, $msg . ' (got ' . json_encode($a) . ', want ' . json_encode($b) . ')');
}
function expectErr(callable $fn, int $status, ?string $err, ?string $field, string $msg): void
{
    try { $fn(); check(false, "$msg: no error thrown"); }
    catch (HttpError $e) {
        check($e->status === $status && ($err === null || $e->err === $err) && ($field === null || $e->field === $field),
            "$msg: got {$e->status} {$e->err} " . json_encode($e->field) . ", want $status " . json_encode($err) . ' ' . json_encode($field));
    }
}
function run(string $name, callable $fn): void
{
    try { $fn(); } catch (Throwable $e) { check(false, "$name threw " . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()); }
}

$lib = __DIR__ . '/lib/';
foreach (['Money', 'Db', 'Sandbox', 'Seed', 'Validate', 'Auth', 'Quotes', 'Http'] as $c) {
    if (is_file($lib . $c . '.php')) require_once $lib . $c . '.php';
}

$only = $argv[1] ?? 'all';
$sections = [];
$sections['money'] = function () {
    $cases = json_decode(file_get_contents(__DIR__ . '/../shared/money-cases.json'), true);
    foreach ($cases['parse'] as [$in, $want]) same(Money::parseQty($in), $want, "parseQty('$in')");
    foreach ($cases['totals'] as $c) {
        $lines = array_map(fn($l) => ['qty' => Money::parseQty($l['qty']), 'price' => $l['price']], $c['lines']);
        $r = Money::totals($lines, $c['discount'], $c['vat']);
        foreach ($c['expect'] as $k => $v) same($r[$k], $v, $c['name'] . ": $k");
    }
};
foreach (['sandbox', 'quotes', 'http'] as $s) {
    if (is_file(__DIR__ . "/tests/$s.php")) $sections[$s] = require __DIR__ . "/tests/$s.php";
}

foreach ($sections as $name => $fn) {
    if ($only === 'all' || $only === $name) run($name, $fn);
}
echo $GLOBALS['fails'] ? "{$GLOBALS['fails']} FAILED of {$GLOBALS['count']}\n" : "OK: {$GLOBALS['count']} checks\n";
exit($GLOBALS['fails'] ? 1 : 0);
