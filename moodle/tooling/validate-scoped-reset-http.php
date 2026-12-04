<?php
/** Exercise core's real HTTP reset flow against isolated Moodle only. Never submits a password. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || $CFG->wwwroot !== 'http://localhost'
        || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
$ids = [];
$keys = [];
$originalttl = (int)$CFG->pwresettime;
set_config('pwresettime', 604800);
try {
    foreach ([['fresh', 3600, true], ['expired', 90001, true], ['unrelated', 90001, false]] as [$label, $age, $scoped]) {
        $token = bin2hex(random_bytes(16));
        $ids[] = $DB->insert_record('user_password_resets', (object)['userid' => get_admin()->id, 'token' => $token,
            'timerequested' => time() - $age, 'timererequested' => 0]);
        if ($scoped) {
            \local_web3talents\local\scoped_reset_expiry::restrict($token, 86400);
            $keys[] = 'resetttl_' . hash('sha256', $token);
        }
        foreach (['GET', 'POST'] as $method) {
            $c = curl_init('http://localhost/login/forgot_password.php' . ($method === 'GET' ? '?token=' . $token : ''));
            curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 15]);
            if ($method === 'POST') { curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query(['token' => $token])); }
            $body = curl_exec($c);
            if ($body === false) { throw new RuntimeException('HTTP transport failed'); }
            $hasform = str_contains($body, 'name="password"');
            $expired = str_contains(strtolower($body), 'expired');
            curl_close($c);
            if (($label === 'expired' && (!$expired || $hasform)) || ($label !== 'expired' && !$hasform)) {
                throw new RuntimeException('Unexpected reset response: ' . $label . ' ' . $method);
            }
            echo 'PASS: ' . $label . ' ' . $method . ' through core HTTP reset endpoint' . PHP_EOL;
        }
    }
} finally {
    foreach ($ids as $id) { $DB->delete_records('user_password_resets', ['id' => $id]); }
    foreach ($keys as $key) { unset_config($key, 'local_web3talents'); }
    set_config('pwresettime', $originalttl);
}
echo "Synthetic reset tokens removed. No passwords changed or emails sent.\n";
