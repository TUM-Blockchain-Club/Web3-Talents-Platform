<?php
namespace local_web3talents\local;

/** Read-only, admin-only course-wide reporting of the custom mentor rubric. */
class participant_progress_service {
    public static function load(\stdClass $course): array {
        global $DB, $USER;
        mentor_room_access::require_admin((int)$course->id, (int)$USER->id);
        $sessions = $DB->get_records('local_w3t_session', ['courseid' => $course->id], 'sessiondate ASC, id ASC');
        $students = participation_service::get_students($course);
        $attendance = $DB->get_records_sql('SELECT a.* FROM {local_w3t_attendance} a
            JOIN {local_w3t_session} s ON s.id = a.sessionid WHERE s.courseid = ?', [$course->id]);
        $grades = [];
        foreach ($sessions as $session) {
            if (participation_service::is_lecture_session($session)) {
                continue;
            }
            // Match the allocation used by the mentor grading workflow; ignore superseded allocations.
            $resultid = mentor_room_access::session_result_id((int)$session->id);
            if ($resultid) {
                $grades = array_merge($grades, array_values(mentor_grading_service::get_grades_by_user((int)$session->id, $resultid)));
            }
        }
        $zoom = $DB->get_records_sql("SELECT s.id, COUNT(a.id) AS records,
            SUM(CASE WHEN a.decision = 'review' THEN 1 ELSE 0 END) AS pending
            FROM {local_w3t_session} s LEFT JOIN {local_w3t_zrun} r ON r.sessionid = s.id
            LEFT JOIN {local_w3t_zatt} a ON a.runid = r.id
            WHERE s.courseid = ? GROUP BY s.id", [$course->id]);
        return ['sessions' => $sessions, 'rows' => self::summarise($students, $sessions, $attendance, $grades), 'zoom' => $zoom];
    }

    /** Missing grades are not zeros; attendance is never inferred from missing records. */
    public static function summarise(array $students, array $sessions, array $attendance, array $grades): array {
        $rows = [];
        foreach ($students as $student) {
            $rows[$student->id] = ['student' => $student, 'attendance' => [], 'grades' => [], 'average' => null];
        }
        foreach ($attendance as $record) {
            if (isset($rows[$record->userid], $sessions[$record->sessionid])) {
                $rows[$record->userid]['attendance'][$record->sessionid] = $record->status;
            }
        }
        foreach ($grades as $record) {
            if (isset($rows[$record->userid], $sessions[$record->sessionid]) && $record->grade !== null
                    && !participation_service::is_lecture_session($sessions[$record->sessionid])) {
                $rows[$record->userid]['grades'][$record->sessionid] = (float)$record->grade;
            }
        }
        foreach ($rows as &$row) {
            if ($row['grades']) {
                $row['average'] = array_sum($row['grades']) / count($row['grades']);
            }
        }
        unset($row);
        return $rows;
    }
}
