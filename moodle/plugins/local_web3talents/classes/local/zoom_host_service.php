<?php
namespace local_web3talents\local;

defined('MOODLE_INTERNAL') || die();

/** Site-admin delegation to one configured host, disabled unless explicitly enabled. */
class zoom_host_service {
    public static function configuration(): array {
        $config = [];
        foreach (['account_id', 'client_id', 'client_secret', 'host_id', 'meeting_id'] as $key) {
            $config[$key] = trim((string)getenv('WEB3T_ZOOM_' . strtoupper($key)));
        }
        // Keep a complete environment override for existing deployments. Never mix credential sets.
        if (count(array_filter($config)) > 0) {
            return $config;
        }
        // Reuse the private Zoom connection; host delegation has its own enable switch.
        $private = zoom_attendance_config::read();
        foreach (array_keys($config) as $key) {
            $config[$key] = trim((string)($private[$key] ?? ''));
        }
        return $config;
    }

    public static function enabled(): bool {
        $override = getenv('WEB3T_ZOOM_HOST_ENABLED');
        return $override !== false && $override !== '' ? $override === '1'
            : (bool)get_config('local_web3talents', 'zoom_host_enabled');
    }

    public static function authorised(): bool {
        global $USER;
        // All site administrators, but never teachers, mentors or delegated course managers.
        return isloggedin() && !isguestuser() && empty($USER->suspended) && empty($USER->deleted) &&
            is_siteadmin($USER);
    }

    /** A safe UI string key, never credentials or upstream response details. */
    public static function blocker(): ?string {
        global $CFG;
        $secure = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || !empty($CFG->sslproxy);
        if (!is_https() || !$secure || empty($CFG->cookiesecure)) {
            return 'zoom_httpsrequired';
        }
        if (!self::enabled()) {
            return 'zoom_disabled';
        }
        foreach (self::configuration() as $value) {
            if ($value === '') {
                return 'zoom_notconfigured';
            }
        }
        if (!preg_match('/^[0-9]{9,11}$/D', self::configuration()['meeting_id'])) {
            return 'zoom_notconfigured';
        }
        return null;
    }

    /** Per-user throttle across browser sessions, plus a lock against parallel requests. */
    public static function launch(?zoom_client $client = null): string {
        global $USER, $DB;
        if (!self::authorised()) {
            throw new \moodle_exception('zoom_forbidden', 'local_web3talents');
        }
        if ($blocker = self::blocker()) {
            throw new \moodle_exception($blocker, 'local_web3talents');
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_web3talents')->get_lock('zoomhost:' . $USER->id, 0);
        if (!$lock) {
            throw new \moodle_exception('zoom_wait', 'local_web3talents');
        }
        try {
            $now = time();
            if ((int)get_user_preferences('local_web3talents_zoom_lastlaunch', 0) > $now - 30) {
                throw new \moodle_exception('zoom_wait', 'local_web3talents');
            }
            set_user_preference('local_web3talents_zoom_lastlaunch', $now);
            $course = \local_web3talents_get_configured_course();
            // Only audit the request. Never store the host URL, credentials or API response.
            $DB->insert_record('local_web3talents_log', (object)[
                'userid' => $USER->id, 'courseid' => $course ? $course->id : null,
                'eventtype' => 'zoom_host_link_requested', 'metadata' => '{}', 'timecreated' => $now,
            ]);
            try {
                return ($client ?? new zoom_client(self::configuration()))->start_url();
            } catch (\RuntimeException $e) {
                $code = in_array($e->getMessage(), ['zoom_wronghost', 'zoom_notconfigured'], true)
                    ? $e->getMessage() : 'zoom_unavailable';
                throw new \moodle_exception($code, 'local_web3talents');
            }
        } finally {
            $lock->release();
        }
    }
}
