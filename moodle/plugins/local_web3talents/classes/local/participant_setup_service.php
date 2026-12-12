<?php
namespace local_web3talents\local;

defined('MOODLE_INTERNAL') || die();

/** Read-only account setup reporting for all current course students. */
class participant_setup_service {
    /** Roster exception only. This setting grants no capabilities or enrolments. */
    public static function participant_admin_ids(int $courseid): array {
        return array_filter(array_map('intval', explode(',',
            (string)get_config('local_web3talents', 'participantadmins_' . $courseid))));
    }

    public static function is_activated(?string $appstatus, int $firstaccess, bool $forcepasswordchange, bool $confirmed): bool {
        if ($appstatus !== null) {
            return $appstatus === applicant_service::STATUS_ACCOUNT_ACTIVATED;
        }
        return $confirmed && $firstaccess > 0 && !$forcepasswordchange;
    }

    /** Rows keyed by user id, never applicant id; manual users require no synthetic application. */
    public static function rows(?\stdClass $course = null): array {
        global $DB;
        $course = $course ?? participation_service::get_configured_course();
        $context = \context_course::instance($course->id);
        // This course-scoped exception only affects roster inclusion, never permissions.
        // get_students still requires the student role and an active enrolment.
        $participantadmins = self::participant_admin_ids($course->id);
        $students = array_filter(participation_service::get_students($course),
            static function($u) use ($context, $participantadmins): bool {
                if ($u->suspended) {
                    return false;
                }
                if (is_siteadmin($u)) {
                    return in_array((int)$u->id, $participantadmins, true);
                }
                return !has_capability('local/web3talents:viewmentorrooms', $context, $u->id)
                    && !has_capability('local/web3talents:manage', $context, $u->id);
            });
        if (!$students) { return []; }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($students), SQL_PARAMS_NAMED, 'setupstudent');
        $apps = $DB->get_records_sql("SELECT id, userid, status FROM {local_web3talents_app}
            WHERE userid $insql ORDER BY id ASC", $params);
        $byuser = [];
        foreach ($apps as $app) {
            if (!isset($byuser[$app->userid])) { $byuser[$app->userid] = $app; }
        }
        $prefs = $DB->get_records_sql("SELECT userid, value FROM {user_preferences}
            WHERE userid $insql AND name = :prefname", $params + ['prefname' => 'auth_forcepasswordchange']);
        $times = applicant_service::activation_times(array_keys($students));
        $rows = [];
        foreach ($students as $user) {
            $app = $byuser[$user->id] ?? null;
            $active = self::is_activated($app ? $app->status : null, (int)$user->firstaccess,
                !empty($prefs[$user->id]->value), !empty($user->confirmed));
            $rows[$user->id] = (object)[
                'userid' => (int)$user->id, 'firstname' => $user->firstname, 'lastname' => $user->lastname,
                'email' => $user->email, 'source' => $app ? 'applicant' : 'manual',
                'status' => $active ? 'activated' : 'pending',
                // For manual accounts this is first sign-in, not a fabricated agreement time.
                'activatedtime' => !$active ? 0 : ($app
                    ? (int)($times[$user->id]->activatedtime ?? 0) : (int)$user->firstaccess),
            ];
        }
        return $rows;
    }

    public static function overview(?array $rows = null): array {
        $rows = $rows ?? self::rows();
        $activated = array_filter($rows, fn($r) => $r->status === 'activated');
        return ['total' => count($rows), 'activated' => count($activated),
            'pending' => count($rows) - count($activated),
            'lastactivation' => $activated ? max(array_column($activated, 'activatedtime')) : 0];
    }
}
