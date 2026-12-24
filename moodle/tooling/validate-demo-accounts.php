<?php
// In-memory fixtures only. No Moodle config, real users, network or email.
define('MOODLE_INTERNAL', true);
require __DIR__ . '/../plugins/local_web3talents/classes/local/demo_accounts.php';
use local_web3talents\local\demo_accounts as demo;

function democheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
democheck(demo::parse('') === [] && demo::parse(" \n , ") === [], 'An empty setting lists no demo accounts');
democheck(demo::parse("Demo@Example.invalid\r\nother@example.invalid, demo@example.invalid;third@example.invalid")
    === ['demo@example.invalid', 'other@example.invalid', 'third@example.invalid'],
    'Emails are split on lines, commas and semicolons, lowercased and deduplicated');
$users = [5 => (object)['id' => 5, 'email' => 'ana@example.invalid'], 9 => (object)['id' => 9, 'email' => 'DEMO@example.invalid'],
    7 => (object)['id' => 7, 'email' => 'demo@example.invalid.org']];
democheck(demo::without($users, []) === $users, 'Without demo accounts the roster is unchanged');
democheck(array_keys(demo::without($users, ['demo@example.invalid'])) === [5, 7],
    'Only exact emails are removed, ignoring case; keys and order are kept');
echo 'In-memory validation complete; no data changed.' . PHP_EOL;
