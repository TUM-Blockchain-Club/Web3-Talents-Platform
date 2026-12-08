<?php
/** Configure the support identity and English reset wording. Never sends email. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
$CFG->noemailever = true;

// Keep the wording tied to the configured seven-day expiry, not a new token policy.
if ((int)$CFG->pwresettime !== 7 * DAYSECS) {
    throw new RuntimeException('Expected an existing seven-day reset expiry; no changes made.');
}
$path = $CFG->dataroot . '/lang/en_local/moodle.php';
$original = is_file($path) ? file_get_contents($path) : "<?php\ndefined('MOODLE_INTERNAL') || die();\n";
$start = '// BEGIN WEB3 TALENTS RESET EMAIL';
$end = '// END WEB3 TALENTS RESET EMAIL';
$base = preg_replace('/\n?' . preg_quote($start, '/') . '.*?' . preg_quote($end, '/') . '\n?/s', "\n", $original);
if (preg_match('/\$string\[[\x22\x27]emailresetconfirmation[\x22\x27]\]/', $base)) {
    throw new RuntimeException('An unmanaged reset email override exists; review it before replacing.');
}
$template = <<<'MAIL'
Hi {$a->firstname},

A password reset was requested for your account '{$a->username}' at {$a->sitename}.

To confirm this request and set a new password, please click the link below:

<a href="{$a->link}">Reset password</a>

This link is valid for 7 days from the time this reset was first requested.

If you did not request this password reset, no action is needed.

If you need help, please contact web3talents@tum-blockchain.com.

The Web3 Talents Team
MAIL;
$updated = rtrim($base) . "\n\n" . $start . "\n\$string['emailresetconfirmation'] = "
    . var_export($template, true) . ";\n" . $end . "\n";
$settings = ['supportname' => 'Web3 Talents Support', 'supportemail' => 'web3talents@tum-blockchain.com'];
echo json_encode(['settings' => $settings, 'reset_days' => $CFG->pwresettime / DAYSECS,
    'language_file_changed' => $updated !== $original], JSON_PRETTY_PRINT) . PHP_EOL;
if (!in_array('--apply', $argv, true)) {
    exit;
}
if (!empty($CFG->supportuserid)) {
    throw new RuntimeException('An explicit support user is configured; review before changing identity.');
}
$backup = make_writable_directory($CFG->dataroot . '/web3talents-private/support-email');
$stamp = date('Ymd-His');
file_put_contents($backup . '/moodle-' . $stamp . '.php', $original);
file_put_contents($backup . '/settings-' . $stamp . '.json', json_encode([
    'supportname' => $CFG->supportname ?? null, 'supportemail' => $CFG->supportemail ?? null,
], JSON_PRETTY_PRINT));
make_writable_directory(dirname($path));
if (file_put_contents($path, $updated, LOCK_EX) === false) {
    throw new RuntimeException('Could not write language override.');
}
foreach ($settings as $key => $value) {
    set_config($key, $value);
}
get_string_manager()->reset_caches();
echo "Support identity and reset wording updated. No emails sent.\n";
