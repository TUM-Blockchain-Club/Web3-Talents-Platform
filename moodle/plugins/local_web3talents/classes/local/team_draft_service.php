<?php
namespace local_web3talents\local;

/** Private admin-session drafts. Only explicit activation writes actual team records. */
class team_draft_service {
    private static function require_admin(int $courseid): void {
        require_capability('local/web3talents:manage', \context_course::instance($courseid));
    }

    public static function participants(\stdClass $course): array {
        global $CFG;
        $context = \context_course::instance($course->id);
        $setup = participant_setup_service::rows($course);
        // Optional deployment-only exclusions; never put personal email addresses in source control.
        $excludedemails = array_map('strtolower', $CFG->web3talents_excluded_participant_emails ?? []);
        return array_filter(participation_service::get_students($course), static function($u) use ($context, $setup, $excludedemails): bool {
            return isset($setup[$u->id]) && $setup[$u->id]->status === 'activated'
                && !$u->suspended && !is_siteadmin($u)
                && !has_capability('local/web3talents:viewmentorrooms', $context, $u->id)
                && !has_capability('local/web3talents:manage', $context, $u->id)
                && !get_user_preferences('web3talents_internal_test', false, $u->id)
                && !preg_match('/\btest\b/i', $u->firstname . ' ' . $u->lastname)
                && !in_array(strtolower($u->email), $excludedemails, true);
        });
    }

    public static function history(int $courseid): array {
        global $DB;
        $rows = $DB->get_recordset_sql('SELECT a.id, a.userid AS a, b.userid AS b
            FROM {local_w3t_pmember} a JOIN {local_w3t_pmember} b ON a.pgroupid=b.pgroupid AND a.userid<b.userid
            JOIN {local_w3t_pgroup} g ON g.id=a.pgroupid
            JOIN {local_w3t_pset} s ON s.id=g.partnersetid WHERE s.courseid=:courseid', ['courseid' => $courseid]);
        $history = [];
        foreach ($rows as $row) {
            $key = team_generator::pair_key((int)$row->a, (int)$row->b);
            $history[$key] = ($history[$key] ?? 0) + 1;
        }
        $rows->close();
        ksort($history);
        return $history;
    }

    /** Snapshot catches roster changes and another admin activating a set during review. */
    public static function fingerprint(\stdClass $course): string {
        global $DB;
        $ids = array_map('intval', array_keys(self::participants($course)));
        sort($ids);
        $sets = $DB->get_records('local_w3t_pset', ['courseid' => $course->id], 'id ASC');
        return hash('sha256', json_encode([$ids, $sets, self::history((int)$course->id)]));
    }

    public static function get(int $courseid): ?array {
        global $SESSION;
        self::require_admin($courseid);
        return $SESSION->w3tteamdrafts[$courseid] ?? null;
    }

    public static function generate(\stdClass $course): array {
        global $SESSION;
        self::require_admin((int)$course->id);
        $students = self::participants($course);
        if (count($students) < 2) { throw new \moodle_exception('team_draft_too_few', 'local_web3talents'); }
        $draft = ['groups' => team_generator::generate(array_keys($students), self::history((int)$course->id)),
            'fingerprint' => self::fingerprint($course), 'revision' => bin2hex(random_bytes(16)),
            'name' => 'Teams ' . userdate(time(), '%Y-%m-%d'), 'created' => time()];
        $SESSION->w3tteamdrafts[$course->id] = $draft;
        return $draft;
    }

    public static function checked(\stdClass $course, string $revision): array {
        $draft = self::get((int)$course->id);
        if (!$draft || !hash_equals($draft['revision'], $revision)
                || !hash_equals($draft['fingerprint'], self::fingerprint($course))) {
            throw new \moodle_exception('team_draft_stale', 'local_web3talents');
        }
        return $draft;
    }

    public static function assignments(array $groups): array {
        $assignments = [];
        foreach ($groups as $index => $members) {
            foreach ($members as $userid) { $assignments[$userid] = $index; }
        }
        ksort($assignments);
        return $assignments;
    }

    public static function validate_assignments(\stdClass $course, array $draft, array $assignments): array {
        $students = self::participants($course);
        if (array_diff_key($students, $assignments) || array_diff_key($assignments, $students)) {
            throw new \moodle_exception('team_draft_roster_invalid', 'local_web3talents');
        }
        $groups = array_fill(0, count($draft['groups']), []);
        foreach ($assignments as $userid => $groupindex) {
            if (!is_int($groupindex) || !array_key_exists($groupindex, $groups)) {
                throw new \moodle_exception('team_draft_roster_invalid', 'local_web3talents');
            }
            $groups[$groupindex][] = (int)$userid;
        }
        foreach ($groups as $members) {
            if (count($members) < 2 || count($members) > 4) {
                throw new \moodle_exception('team_draft_size_invalid', 'local_web3talents');
            }
        }
        return $groups;
    }

    public static function save(\stdClass $course, string $revision, string $name, array $assignments): void {
        global $SESSION;
        $draft = self::checked($course, $revision);
        if (trim($name) === '' || \core_text::strlen($name) > 255) {
            throw new \moodle_exception('team_draft_name_invalid', 'local_web3talents');
        }
        $draft['groups'] = self::validate_assignments($course, $draft, $assignments);
        $draft['name'] = trim($name);
        $draft['revision'] = bin2hex(random_bytes(16));
        $SESSION->w3tteamdrafts[$course->id] = $draft;
    }

    public static function discard(int $courseid): void {
        global $SESSION;
        self::require_admin($courseid);
        unset($SESSION->w3tteamdrafts[$courseid]);
    }

    public static function activate(\stdClass $course, string $revision, string $name, array $assignments): \stdClass {
        self::require_admin((int)$course->id);
        $lock = \core\lock\lock_config::get_lock_factory('local_web3talents')->get_lock('team-activation-' . $course->id, 10);
        if (!$lock) { throw new \moodle_exception('team_draft_busy', 'local_web3talents'); }
        try {
            $draft = self::checked($course, $revision);
            $groups = self::validate_assignments($course, $draft, $assignments);
            if ($name !== $draft['name'] || self::assignments($groups) !== self::assignments($draft['groups'])) {
                throw new \moodle_exception('team_draft_save_first', 'local_web3talents');
            }
            if (topic_round_service::has_open_round((int)$course->id)) {
                throw new \moodle_exception('team_draft_open_round', 'local_web3talents');
            }
            $definitions = [];
            foreach ($groups as $index => $members) {
                $definitions[] = ['name' => 'Team ' . ($index + 1), 'userids' => $members];
            }
            $set = topic_round_service::create_partner_set_with_groups((int)$course->id, $draft['name'], $definitions);
            self::discard((int)$course->id);
            return $set;
        } finally { $lock->release(); }
    }
}
