<?php
namespace local_web3talents\local;

defined('MOODLE_INTERNAL') || die();

/** Reversible course-only suspension. Never deletes accounts, grades, teams or applications. */
final class cohort_membership_service {
    public static function require_admin(int $courseid): \stdClass {
        $course = get_course($courseid);
        if ($courseid === SITEID) { throw new \invalid_parameter_exception('Select a teaching course.'); }
        $ctx = \context_course::instance($courseid);
        require_capability('local/web3talents:manage', $ctx);
        require_capability('enrol/manual:manage', $ctx);
        return $course;
    }

    private static function key(int $courseid): string { return 'w3t_cohort_removal_' . $courseid; }

    private static function record(int $courseid, int $userid): ?array {
        $value = get_user_preferences(self::key($courseid), '', $userid);
        return $value ? json_decode($value, true, 512, JSON_THROW_ON_ERROR) : null;
    }

    private static function enrolments(int $courseid, int $userid): array {
        global $DB;
        return $DB->get_records_sql('SELECT ue.id,ue.enrolid,ue.userid,ue.status,ue.timestart,ue.timeend,
                e.enrol,e.status AS instancestatus
            FROM {user_enrolments} ue JOIN {enrol} e ON e.id=ue.enrolid
            WHERE e.courseid=:courseid AND ue.userid=:userid ORDER BY ue.id',
            ['courseid' => $courseid, 'userid' => $userid]);
    }

    private static function fingerprint(array $rows): string { return hash('sha256', json_encode($rows)); }

    /** Only removals made here are restorable here; don't override unrelated suspensions. */
    public static function removed(int $courseid): array {
        global $DB;
        self::require_admin($courseid);
        return $DB->get_records_sql('SELECT u.id AS userid,u.firstname,u.lastname,u.email,p.value AS removal
            FROM {user_preferences} p JOIN {user} u ON u.id=p.userid
            WHERE p.name=:name AND u.deleted=0 ORDER BY u.lastname,u.firstname,u.id',
            ['name' => self::key($courseid)]);
    }

    public static function preview(int $courseid, int $userid, string $action): array {
        global $DB;
        $course = self::require_admin($courseid);
        if (!in_array($action, ['remove', 'restore'], true)) { throw new \invalid_parameter_exception('Invalid action.'); }
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', MUST_EXIST);
        $ctx = \context_course::instance($courseid);
        $role = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        if (is_siteadmin($user) || $user->suspended || !user_has_role_assignment($userid, $role, $ctx->id)
                || has_capability('local/web3talents:manage', $ctx, $userid)
                || has_capability('local/web3talents:viewmentorrooms', $ctx, $userid)) {
            throw new \invalid_parameter_exception('This action is for student course enrolments only. Review mentor, administrator or suspended accounts in Moodle user management.');
        }
        $rows = self::enrolments($courseid, $userid);
        $saved = self::record($courseid, $userid);
        if ($action === 'remove') {
            if ($saved || !is_enrolled($ctx, $user, '', true)) {
                throw new \invalid_parameter_exception('This student is not currently active, or was already removed. Refresh the participant list.');
            }
            $changed = [];
            foreach ($rows as $row) {
                if ((int)$row->status !== ENROL_USER_ACTIVE) { continue; }
                if ($row->enrol !== 'manual') {
                    throw new \invalid_parameter_exception('This student has a non-manual enrolment. Manage that enrolment method in Course → Participants first.');
                }
                $changed[] = (int)$row->id;
            }
            if (!$changed) { throw new \invalid_parameter_exception('No active manual enrolment found.'); }
        } else {
            if (!$saved || !hash_equals($saved['after'], self::fingerprint($rows))) {
                throw new \invalid_parameter_exception('Enrolments changed since removal. Review the student in Course → Participants before restoring.');
            }
            $changed = $saved['changed'];
            foreach ($changed as $id) {
                $row = $rows[$id] ?? null;
                if (!$row || $row->enrol !== 'manual' || (int)$row->status !== ENROL_USER_SUSPENDED
                        || (int)$row->instancestatus !== ENROL_INSTANCE_ENABLED
                        || ((int)$row->timeend && (int)$row->timeend <= time()) || (int)$row->timestart > time()) {
                    throw new \invalid_parameter_exception('The saved enrolment is no longer available for restoration. Review its dates and enrolment method.');
                }
            }
        }
        return ['courseid' => $courseid, 'userid' => $userid, 'action' => $action, 'name' => fullname($user),
            'email' => $user->email, 'course' => $course->fullname, 'fingerprint' => self::fingerprint($rows),
            'changed' => $changed, 'removalid' => $saved['id'] ?? null];
    }

    public static function apply(array $preview): void {
        global $DB, $USER;
        self::require_admin((int)$preview['courseid']);
        $lock = \core\lock\lock_config::get_lock_factory('local_web3talents')
            ->get_lock('cohort-membership-' . $preview['courseid'] . '-' . $preview['userid'], 10);
        if (!$lock) { throw new \moodle_exception('Unable to lock this participant. Try again.'); }
        try {
            $current = self::preview((int)$preview['courseid'], (int)$preview['userid'], $preview['action']);
            if ($current !== $preview) { throw new \invalid_parameter_exception('Participant details changed. Review again before confirming.'); }
            $rows = self::enrolments($preview['courseid'], $preview['userid']);
            $plugin = enrol_get_plugin('manual');
            if (!$plugin || !enrol_is_enabled('manual')) { throw new \invalid_parameter_exception('Manual enrolment is disabled.'); }
            $tx = $DB->start_delegated_transaction();
            try {
            $target = $preview['action'] === 'remove' ? ENROL_USER_SUSPENDED : ENROL_USER_ACTIVE;
            foreach ($preview['changed'] as $id) {
                $instance = $DB->get_record('enrol', ['id' => $rows[$id]->enrolid], '*', MUST_EXIST);
                $plugin->update_user_enrol($instance, $preview['userid'], $target);
            }
            if ($preview['action'] === 'remove') {
                set_user_preference(self::key($preview['courseid']), json_encode(['id' => bin2hex(random_bytes(16)),
                    'changed' => $preview['changed'], 'before' => $rows,
                    'after' => self::fingerprint(self::enrolments($preview['courseid'], $preview['userid'])),
                    'removedat' => time(), 'removedby' => (int)$USER->id]), $preview['userid']);
            } else {
                unset_user_preference(self::key($preview['courseid']), $preview['userid']);
            }
            $DB->insert_record('local_web3talents_log', (object)['userid' => $USER->id, 'courseid' => $preview['courseid'],
                'eventtype' => $preview['action'] === 'remove' ? 'participant_cohort_suspended' : 'participant_cohort_restored',
                'metadata' => json_encode(['participantid' => $preview['userid'], 'enrolmentids' => $preview['changed']]),
                'timecreated' => time()]);
            $tx->allow_commit();
            } catch (\Throwable $e) { $tx->rollback($e); }
        } finally { $lock->release(); }
    }
}
