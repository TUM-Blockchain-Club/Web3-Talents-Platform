<?php
namespace local_web3talents\local;

/** Read-only, admin-only course-wide reporting of the custom mentor rubric. */
class participant_progress_service {
    public static function load(\stdClass $course): array {
        global $USER;
        mentor_room_access::require_admin((int)$course->id, (int)$USER->id);
        $sessions = participation_service::get_mentor_sessions((int)$course->id);
        $students = participation_service::get_students($course);
        $grades = [];
        foreach ($sessions as $session) {
            // Match the allocation used by the mentor grading workflow; ignore superseded allocations.
            $resultid = mentor_room_access::session_result_id((int)$session->id);
            if ($resultid) {
                $grades = array_merge($grades, array_values(mentor_grading_service::get_grades_by_user((int)$session->id, $resultid)));
            }
        }
        return ['sessions' => $sessions, 'rows' => self::summarise($students, $sessions, $grades)];
    }

    /** Total and average of recorded presentation grades; null means none recorded. */
    public static function summarise(array $students, array $sessions, array $grades): array {
        $rows = [];
        foreach ($students as $student) {
            $rows[$student->id] = ['student' => $student, 'grades' => [], 'total' => null, 'average' => null];
        }
        foreach ($grades as $record) {
            if (isset($rows[$record->userid], $sessions[$record->sessionid]) && $record->grade !== null
                    && !participation_service::is_lecture_session($sessions[$record->sessionid])) {
                $rows[$record->userid]['grades'][$record->sessionid] = (float)$record->grade;
            }
        }
        foreach ($rows as &$row) {
            if ($row['grades']) {
                $row['total'] = array_sum($row['grades']);
                $row['average'] = $row['total'] / count($row['grades']);
            }
        }
        unset($row);
        return $rows;
    }
}
