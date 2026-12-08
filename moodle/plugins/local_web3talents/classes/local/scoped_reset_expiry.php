<?php
namespace local_web3talents\local;

defined('MOODLE_INTERNAL') || die();

/** Shorter expiry for explicitly issued tokens, without changing unrelated reset links. */
final class scoped_reset_expiry {
    private static function key(string $token): string {
        return 'resetttl_' . hash('sha256', $token);
    }

    /** Register before sending. Only token fingerprints, never bearer tokens, go in config. */
    public static function restrict(string $token, int $seconds): void {
        global $CFG;
        if ($token === '' || $seconds < 1 || $seconds > (int)$CFG->pwresettime) {
            throw new \coding_exception('Scoped reset expiry must shorten the configured lifetime');
        }
        set_config(self::key($token), $seconds, 'local_web3talents');
    }

    public static function after_config(\core\hook\after_config $hook): void {
        global $CFG, $SESSION, $SCRIPT;
        if ($SCRIPT !== '/login/forgot_password.php') {
            return;
        }
        // Match core's precedence on the initial GET, redirect, and password form POST.
        $token = !empty($SESSION->password_reset_token)
            ? $SESSION->password_reset_token : optional_param('token', '', PARAM_ALPHANUM);
        if (!is_string($token) || $token === '') {
            return;
        }
        $ttl = (int)get_config('local_web3talents', self::key($token));
        if ($ttl > 0) {
            // Request-local only: Moodle's own validation and single-use reset flow stay intact.
            $CFG->pwresettime = min((int)$CFG->pwresettime, $ttl);
        }
    }
}
