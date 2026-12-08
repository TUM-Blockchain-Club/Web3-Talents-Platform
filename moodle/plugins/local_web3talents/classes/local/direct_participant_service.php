<?php
namespace local_web3talents\local;

defined('MOODLE_INTERNAL') || die();

/** Explicit administrator invitation, separate from application review. */
final class direct_participant_service {
    public static function require_admin(int $courseid = 0): \stdClass {
        global $DB;
        $course = $courseid ? $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST)
            : participation_service::get_configured_course();
        if ((int)$course->id === SITEID) {
            throw new \invalid_parameter_exception('Select a teaching course, not the site home page.');
        }
        $context = \context_course::instance($course->id);
        require_capability('local/web3talents:manage', $context);
        require_capability('enrol/manual:enrol', $context);
        return $course;
    }

    /** Real courses with an enabled manual enrolment method and adequate permissions. */
    public static function available_courses(): array {
        global $CFG, $DB;
        self::require_admin();
        require_once($CFG->libdir . '/enrollib.php');
        if (!enrol_is_enabled('manual')) { return []; }
        $courses = $DB->get_records_sql('SELECT c.id,c.fullname,c.shortname,c.visible FROM {course} c
            WHERE c.id <> ? AND EXISTS (SELECT 1 FROM {enrol} e WHERE e.courseid=c.id AND e.enrol=? AND e.status=?)
            ORDER BY c.fullname,c.id', [SITEID, 'manual', ENROL_INSTANCE_ENABLED]);
        $options = [];
        foreach ($courses as $course) {
            $context = \context_course::instance($course->id);
            if (has_capability('local/web3talents:manage', $context) && has_capability('enrol/manual:enrol', $context)) {
                $options[$course->id] = $course->fullname . ' (' . $course->shortname . ')'
                    . ($course->visible ? '' : ' [' . get_string('hidden') . ']');
            }
        }
        return $options;
    }

    /** Read-only preview; never creates a user, enrolment or application. */
    public static function preview(string $firstname, string $lastname, string $email, int $courseid = 0): array {
        global $CFG, $DB;
        $course = self::require_admin($courseid);
        require_once($CFG->libdir . '/enrollib.php');
        if (!enrol_is_enabled('manual') || !$DB->record_exists('enrol', ['courseid' => $course->id,
                'enrol' => 'manual', 'status' => ENROL_INSTANCE_ENABLED])) {
            throw new \moodle_exception('error_enrol_failed', 'local_web3talents');
        }
        $firstname = trim(clean_param($firstname, PARAM_NOTAGS));
        $lastname = trim(clean_param($lastname, PARAM_NOTAGS));
        $email = \core_text::strtolower(trim($email));
        if ($firstname === '' || $lastname === '' || \core_text::strlen($firstname) > 100 ||
                \core_text::strlen($lastname) > 100 || strlen($email) > 100 || !validate_email($email)) {
            throw new \invalid_parameter_exception('Enter a valid first name, last name and email address (maximum 100 characters each).');
        }
        if ($DB->record_exists_select('local_web3talents_app', 'LOWER(email) = ?', [$email])) {
            throw new \moodle_exception('direct_existing_application', 'local_web3talents');
        }
        $users = $DB->get_records_select('user', 'LOWER(email) = ? AND deleted = 0', [$email]);
        if (count($users) > 1) {
            throw new \moodle_exception('direct_duplicate_email', 'local_web3talents');
        }
        $user = $users ? reset($users) : null;
        if ($user && get_user_preferences('w3t_cohort_removal_' . $course->id, '', $user->id)) {
            throw new \invalid_parameter_exception('This participant was removed from this cohort. Use Manage participants → Removed from cohort → Restore access instead.');
        }
        $context = \context_course::instance($course->id);
        if ($user && ($user->suspended || !$user->confirmed || $user->auth !== 'manual' || is_siteadmin($user) ||
                has_capability('local/web3talents:manage', $context, $user->id) ||
                has_capability('local/web3talents:viewmentorrooms', $context, $user->id))) {
            throw new \moodle_exception('direct_ineligible_account', 'local_web3talents');
        }
        $role = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        return ['firstname' => $user ? $user->firstname : $firstname, 'lastname' => $user ? $user->lastname : $lastname,
            'email' => $email, 'userid' => $user ? (int)$user->id : 0, 'courseid' => (int)$course->id,
            'coursename' => $course->fullname, 'coursevisible' => (bool)$course->visible,
            'alreadyenrolled' => $user && is_enrolled($context, $user, '', true)
                && user_has_role_assignment($user->id, $role->id, $context->id)];
    }

    /** Commit exactly the reviewed identity; preserve existing passwords and profile fields. */
    public static function add(array $preview, bool $sendemail = false): array {
        global $CFG, $DB, $USER;
        $course = self::require_admin((int)($preview['courseid'] ?? 0));
        require_once($CFG->dirroot . '/user/lib.php');
        $lock = application_review_service::lock($preview['email']);
        try {
            $current = self::preview($preview['firstname'], $preview['lastname'], $preview['email'], $course->id);
            if ($current !== $preview) {
                throw new \moodle_exception('direct_preview_changed', 'local_web3talents');
            }
            if ($current['alreadyenrolled']) {
                return ['userid' => $current['userid'], 'created' => false, 'alreadyenrolled' => true, 'mail' => 'notrequested'];
            }
            if ($sendemail && (!applicant_service::activation_emails_enabled() || !empty($CFG->noemailever))) {
                throw new \moodle_exception('direct_email_disabled', 'local_web3talents');
            }
            $instances = $DB->get_records('enrol', ['courseid' => $current['courseid'], 'enrol' => 'manual',
                'status' => ENROL_INSTANCE_ENABLED], 'sortorder,id ASC');
            $plugin = enrol_get_plugin('manual');
            if (!$instances || !$plugin || !enrol_is_enabled('manual')) {
                throw new \moodle_exception('error_enrol_failed', 'local_web3talents');
            }
            $instance = clone reset($instances);
            $instance->customint1 = ENROL_DO_NOT_SEND_EMAIL;
            $role = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
            $created = !$current['userid'];
            $tx = $DB->start_delegated_transaction();
            try {
                if ($created) {
                    // Auto-generated username; no password is displayed or emailed in plain text.
                    $username = clean_param($current['email'], PARAM_USERNAME);
                    if ($username === '' || $DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id])) {
                        $username = 'w3t_' . bin2hex(random_bytes(12));
                    }
                    $userid = user_create_user((object)['auth' => 'manual', 'confirmed' => 1,
                        'mnethostid' => $CFG->mnet_localhost_id, 'username' => $username,
                        'firstname' => $current['firstname'], 'lastname' => $current['lastname'],
                        'email' => $current['email'], 'password' => bin2hex(random_bytes(32)), 'lang' => 'en'], true, true);
                    set_user_preference('auth_forcepasswordchange', 1, $userid);
                } else {
                    $userid = $current['userid'];
                }
                $plugin->enrol_user($instance, $userid, $role->id, 0, 0, ENROL_USER_ACTIVE);
                self::log('participant_added_directly', $userid, $current['courseid'], ['created' => $created]);
                $tx->allow_commit();
            } catch (\Throwable $e) {
                $tx->rollback($e);
            }
            // Only after enrolment commits; mail failure must never undo a valid account.
            $mail = 'notrequested';
            if ($sendemail) {
                try {
                    $mail = invitation_mailer::send($DB->get_record('user', ['id' => $userid], '*', MUST_EXIST), $course) ? 'sent' : 'failed';
                } catch (\Throwable $e) {
                    $mail = 'failed';
                }
                self::log('direct_participant_setup_email', $userid, $current['courseid'], ['result' => $mail]);
            }
            return ['userid' => (int)$userid, 'created' => $created, 'alreadyenrolled' => false, 'mail' => $mail];
        } finally {
            $lock->release();
        }
    }

    private static function log(string $event, int $userid, int $courseid, array $metadata): void {
        global $DB, $USER;
        $DB->insert_record('local_web3talents_log', (object)['eventtype' => $event, 'userid' => $USER->id,
            'courseid' => $courseid, 'metadata' => json_encode(['participantid' => $userid] + $metadata), 'timecreated' => time()]);
    }
}
