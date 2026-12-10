<?php
namespace local_web3talents\local;

/** Shared, server-side scope for mentor attendance and presentation grading. */
class mentor_room_access {
    public static function require_admin(int $courseid, int $actorid): void {
        require_capability('local/web3talents:manage', \context_course::instance($courseid), $actorid);
    }

    /** Use the newest allocation assigned to this session, not another week's rooms. */
    public static function session_result_id(int $sessionid): int {
        global $DB;
        return (int)$DB->get_field_sql('SELECT MAX(r.id)
              FROM {local_w3t_room_result} r
              JOIN {local_w3t_room_mentor} m ON m.resultid = r.id
              JOIN {local_w3t_session} s ON s.id = m.sessionid AND s.courseid = r.courseid
             WHERE s.id = :sessionid', ['sessionid' => $sessionid]);
    }

    public static function require_mentor(int $courseid, int $actorid, string $capability): void {
        $context = \context_course::instance($courseid);
        require_capability($capability, $context, $actorid);
        if (!is_enrolled($context, $actorid, '', true)) {
            throw new \moodle_exception('error_not_assigned_room', 'local_web3talents');
        }
    }

    /** Return only active students the actor may mark for this session. */
    public static function attendance_students(int $sessionid, int $actorid): array {
        global $DB;
        $session = participation_service::get_session($sessionid);
        $course = $DB->get_record('course', ['id' => $session->courseid], '*', MUST_EXIST);
        $context = \context_course::instance($course->id);
        $students = participation_service::get_students($course);
        if (has_capability('local/web3talents:manage', $context, $actorid)) {
            return $students;
        }
        self::require_mentor((int)$course->id, $actorid, 'local/web3talents:manageparticipation');
        $resultid = self::session_result_id($sessionid);
        if (!$resultid) {
            return [];
        }
        $state = room_assignment_service::get_result_state($resultid);
        $assignments = mentor_grading_service::get_assignments_by_room($sessionid, $resultid);
        $allowed = [];
        foreach (mentor_grading_service::rooms_for_mentor($state, $assignments, $actorid) as $room) {
            foreach ($room['assignments'] as $group) {
                foreach ($group['members'] as $member) {
                    $allowed[(int)$member->id] = true;
                }
            }
        }
        return array_intersect_key($students, $allowed);
    }

    /** Validate assignment and course boundaries even when called outside the page. */
    public static function require_grade_room(int $sessionid, int $resultid, int $roomid, int $actorid): void {
        global $DB;
        $session = participation_service::get_session($sessionid);
        if (participation_service::is_lecture_session($session)) {
            throw new \moodle_exception('lecture_attendance_only', 'local_web3talents');
        }
        $context = \context_course::instance($session->courseid);
        $result = $DB->get_record('local_w3t_room_result', ['id' => $resultid]);
        if ($result && !empty($result->sessionid) && (int)$result->sessionid !== $sessionid) {
            throw new \moodle_exception('room_mentor_wrong_session', 'local_web3talents');
        }
        if (!$DB->record_exists('local_w3t_room_result', ['id' => $resultid, 'courseid' => $session->courseid])
                || !$DB->record_exists('local_w3t_room', ['id' => $roomid, 'resultid' => $resultid])) {
            throw new \moodle_exception('error_not_assigned_room', 'local_web3talents');
        }
        if (has_capability('local/web3talents:manage', $context, $actorid)) {
            return;
        }
        self::require_mentor((int)$session->courseid, $actorid, 'local/web3talents:gradeassignedroom');
        if (self::session_result_id($sessionid) !== $resultid || !$DB->record_exists('local_w3t_room_mentor', [
                'sessionid' => $sessionid, 'resultid' => $resultid, 'roomid' => $roomid, 'mentorid' => $actorid])) {
            throw new \moodle_exception('error_not_assigned_room', 'local_web3talents');
        }
    }
}
