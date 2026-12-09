<?php
namespace local_web3talents\local;

/** Generate final allocations and their session-specific mentors as one operation. */
class room_mentor_service {
    /** Manually edit a saved room's mentor using its bound presentation session. */
    public static function assign(int $courseid, int $resultid, int $roundid, int $roomid,
            int $mentorid, int $actorid): void {
        global $DB;
        $context = \context_course::instance($courseid);
        require_capability('local/web3talents:manage', $context, $actorid);
        require_capability('local/web3talents:assignroommentors', $context, $actorid);
        $lock = \core\lock\lock_config::get_lock_factory('local_web3talents')
            ->get_lock('room-mentors-course-' . $courseid, 10);
        if (!$lock) { throw new \moodle_exception('team_draft_busy', 'local_web3talents'); }
        try {
            $result = $DB->get_record('local_w3t_room_result',
                ['id' => $resultid, 'courseid' => $courseid, 'roundid' => $roundid]);
            if (!$result) { throw new \moodle_exception('error_unknown_room_result', 'local_web3talents'); }
            $sessionid = self::session_id($result);
            self::validate_session($sessionid, $courseid);
            mentor_grading_service::assign_mentor($sessionid, $resultid, $roomid, $mentorid, $actorid);
        } finally { $lock->release(); }
    }

    /** Fill vacant rooms using their saved presentation session, never a submitted session ID. */
    public static function fill_available(int $courseid, int $resultid, int $roundid, int $actorid): array {
        global $DB;
        $context = \context_course::instance($courseid);
        require_capability('local/web3talents:manage', $context, $actorid);
        require_capability('local/web3talents:assignroommentors', $context, $actorid);
        $lock = \core\lock\lock_config::get_lock_factory('local_web3talents')
            ->get_lock('room-mentors-course-' . $courseid, 10);
        if (!$lock) { throw new \moodle_exception('team_draft_busy', 'local_web3talents'); }
        try {
            $result = $DB->get_record('local_w3t_room_result',
                ['id' => $resultid, 'courseid' => $courseid, 'roundid' => $roundid]);
            if (!$result) { throw new \moodle_exception('error_unknown_room_result', 'local_web3talents'); }
            $sessionid = self::session_id($result);
            self::validate_session($sessionid, $courseid);
            $tx = $DB->start_delegated_transaction();
            try {
                $counts = mentor_grading_service::auto_assign_available_mentors($sessionid, $resultid, $actorid);
                $tx->allow_commit();
                return $counts;
            } catch (\Throwable $e) { $tx->rollback($e); }
        } finally { $lock->release(); }
    }

    public static function generate(int $roundid, int $roomcount, int $sessionid, int $actorid,
            bool $confirmdiscardgrades = false): \stdClass {
        global $DB;
        $round = $DB->get_record('local_w3t_round', ['id' => $roundid], '*', MUST_EXIST);
        $context = \context_course::instance($round->courseid);
        foreach (['manage', 'managerooms', 'assignroommentors'] as $capability) {
            require_capability('local/web3talents:' . $capability, $context, $actorid);
        }
        self::validate_session($sessionid, (int)$round->courseid);
        $lock = \core\lock\lock_config::get_lock_factory('local_web3talents')
            ->get_lock('room-mentors-course-' . $round->courseid, 10);
        if (!$lock) { throw new \moodle_exception('team_draft_busy', 'local_web3talents'); }
        try {
            if ($DB->record_exists_select('local_w3t_room_result',
                    'sessionid = :sessionid AND roundid <> :roundid', ['sessionid' => $sessionid, 'roundid' => $roundid])
                    || $DB->record_exists_sql('SELECT 1 FROM {local_w3t_room_mentor} m
                        JOIN {local_w3t_room_result} r ON r.id = m.resultid
                        WHERE m.sessionid = :sessionid AND r.roundid <> :roundid',
                        ['sessionid' => $sessionid, 'roundid' => $roundid])) {
                throw new \moodle_exception('room_mentor_session_in_use', 'local_web3talents');
            }
            $tx = $DB->start_delegated_transaction();
            try {
                $result = room_assignment_service::generate($roundid, $roomcount, $actorid, $confirmdiscardgrades);
                $result->sessionid = $sessionid;
                $DB->update_record('local_w3t_room_result', $result);
                mentor_grading_service::auto_assign_available_mentors($sessionid, (int)$result->id, $actorid);
                $tx->allow_commit();
                return $result;
            } catch (\Throwable $e) { $tx->rollback($e); }
        } finally { $lock->release(); }
    }

    public static function validate_session(int $sessionid, int $courseid): \stdClass {
        global $DB;
        $session = $DB->get_record('local_w3t_session', ['id' => $sessionid, 'courseid' => $courseid]);
        if (!$session) { throw new \moodle_exception('error_unknown_session', 'local_web3talents'); }
        if (participation_service::is_lecture_session($session)) {
            throw new \moodle_exception('mentor_presentation_required', 'local_web3talents');
        }
        return $session;
    }

    /** Prefer the explicitly linked session; for legacy rooms use the round's selection deadline. */
    public static function default_session_id(int $courseid, ?\stdClass $result = null, ?int $now = null): int {
        global $DB;
        $sessions = participation_service::get_mentor_sessions($courseid);
        if (!$sessions) { return 0; }
        if ($result && (int)$result->courseid !== $courseid) {
            throw new \moodle_exception('error_unknown_room_result', 'local_web3talents');
        }
        if ($result && !empty($result->sessionid)) {
            return isset($sessions[$result->sessionid]) ? (int)$result->sessionid : 0;
        }
        if ($result) {
            $round = $DB->get_record('local_w3t_round', ['id' => $result->roundid, 'courseid' => $courseid], '*', MUST_EXIST);
            // The final allocation belongs to the first presentation after selection,
            // not the latest calendar date and not whichever session is upcoming today.
            $threshold = max((int)$round->opentime, (int)$round->closetime);
            foreach ($sessions as $session) {
                if ((int)$session->sessiondate >= $threshold) { return (int)$session->id; }
            }
            return 0;
        }
        foreach ($sessions as $session) {
            if ((int)$session->sessiondate >= ($now ?? time())) { return (int)$session->id; }
        }
        return (int)end($sessions)->id;
    }

    /** Legacy results may have one unambiguous session in their existing mentor assignments. */
    public static function session_id(\stdClass $result): int {
        global $DB;
        if (!empty($result->sessionid)) { return (int)$result->sessionid; }
        $ids = $DB->get_fieldset_sql('SELECT DISTINCT m.sessionid FROM {local_w3t_room_mentor} m
            JOIN {local_w3t_session} s ON s.id = m.sessionid AND s.courseid = :courseid
            WHERE m.resultid = :resultid', ['courseid' => $result->courseid, 'resultid' => $result->id]);
        return count($ids) === 1 ? (int)reset($ids) : 0;
    }

    /** Only active mentors in this course are suitable student contacts. */
    public static function contacts(\stdClass $result): array {
        global $DB;
        $sessionid = self::session_id($result);
        if (!$sessionid) { return []; }
        self::validate_session($sessionid, (int)$result->courseid);
        $course = $DB->get_record('course', ['id' => $result->courseid], '*', MUST_EXIST);
        $mentors = participation_service::get_mentors($course);
        $contacts = [];
        foreach (mentor_grading_service::get_assignments_by_room($sessionid, (int)$result->id) as $roomid => $assignment) {
            if (isset($mentors[$assignment->mentorid]) && empty($mentors[$assignment->mentorid]->suspended)) {
                $contacts[$roomid] = $mentors[$assignment->mentorid];
            }
        }
        return $contacts;
    }
}
