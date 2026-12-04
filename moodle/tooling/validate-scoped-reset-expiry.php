<?php
/** Isolated expiry routing checks. No email, password changes, or persistent fixtures. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
use local_web3talents\local\scoped_reset_expiry as expiry;
function expirycheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
$tx = $DB->start_delegated_transaction();
$rollback = new RuntimeException('Intentional rollback');
try {
    $CFG->pwresettime = 604800;
    $token = bin2hex(random_bytes(24));
    expiry::restrict($token, 86400);
    $hook = new \core\hook\after_config();
    $SCRIPT = '/login/forgot_password.php';
    unset($SESSION->password_reset_token);
    $_GET['token'] = $token;
    \core\di::get(\core\hook\manager::class)->dispatch($hook);
    expirycheck($CFG->pwresettime === 86400, 'Registered hook applies 24-hour expiry on initial link');
    $CFG->pwresettime = 604800;
    unset($_GET['token']);
    $SESSION->password_reset_token = $token;
    expiry::after_config($hook);
    expirycheck($CFG->pwresettime === 86400, 'Redirected session token retains short expiry');
    $CFG->pwresettime = 604800;
    unset($SESSION->password_reset_token);
    $_POST['token'] = $token;
    expiry::after_config($hook);
    expirycheck($CFG->pwresettime === 86400, 'Password submission independently enforces short expiry');
    $now = time();
    expirycheck($now - 86399 >= $now - $CFG->pwresettime && $now - 86401 < $now - $CFG->pwresettime,
        'Core expiry comparison accepts before 24h and rejects after 24h');
    $CFG->pwresettime = 604800;
    $_POST['token'] = bin2hex(random_bytes(24));
    expiry::after_config($hook);
    expirycheck($CFG->pwresettime === 604800, 'Unrelated tokens keep 7-day lifetime');
    $_POST['token'] = $token;
    $SCRIPT = '/login/index.php';
    expiry::after_config($hook);
    expirycheck($CFG->pwresettime === 604800, 'Other routes unaffected');
    $SCRIPT = '/login/forgot_password.php';
    $CFG->pwresettime = 3600;
    expiry::after_config($hook);
    expirycheck($CFG->pwresettime === 3600, 'Restriction cannot lengthen a stricter global policy');
    $rejected = false;
    try { expiry::restrict($token, 604800); } catch (coding_exception $e) { $rejected = true; }
    expirycheck($rejected, 'Issuance cannot extend global expiry');
    $stored = $DB->get_record('config_plugins', ['plugin' => 'local_web3talents', 'name' => 'resetttl_' . hash('sha256', $token)]);
    expirycheck($stored && $stored->value === '86400' && !str_contains($stored->name, $token), 'Only token fingerprint and TTL persisted');
} finally {
    try { $tx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
echo "All expiry fixtures rolled back. No emails sent.\n";
