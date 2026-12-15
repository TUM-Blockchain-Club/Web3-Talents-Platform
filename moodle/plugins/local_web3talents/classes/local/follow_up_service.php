<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_web3talents\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Read-only participant follow-up for the organising team.
 *
 * Counts unexcused absences and flags participants who reach the agreed threshold.
 * A flag is only a marker for the team: nothing here unenrols, suspends or emails anyone.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class follow_up_service {
    /** Unexcused absences at which a participant is flagged for the team to review. */
    public const ABSENCE_FLAG_THRESHOLD = 3;

    /** Only an explicit Absent counts; Excused, Late and unrecorded sessions never do. */
    public const UNEXCUSED_STATUS = 'absent';

    /** Recorded excused absences, shown for context but never counted towards the flag. */
    public const EXCUSED_STATUS = 'excused';

    /**
     * Load absence counts for every enrolled participant of the configured course.
     *
     * @param \stdClass $course Course.
     * @return array ['sessions' => array, 'rows' => array]
     */
    public static function load(\stdClass $course): array {
        global $USER;

        mentor_room_access::require_admin((int)$course->id, (int)$USER->id);
        $sessions = participation_service::get_sessions((int)$course->id);
        $students = participation_service::get_students($course);
        return [
            'sessions' => $sessions,
            'rows' => self::absences($students, $sessions, self::attendance_records((int)$course->id)),
        ];
    }

    /**
     * User ids of enrolled participants who have reached the absence threshold.
     *
     * Callers must already have checked local/web3talents:manage on the course.
     *
     * @param \stdClass $course Course.
     * @return int[] Flagged user ids.
     */
    public static function flagged_user_ids(\stdClass $course): array {
        $sessions = participation_service::get_sessions((int)$course->id);
        $students = participation_service::get_students($course);
        $rows = self::absences($students, $sessions, self::attendance_records((int)$course->id));
        return array_keys(array_filter($rows, static fn(array $row): bool => $row['flagged']));
    }

    /**
     * Count unexcused and excused absences per participant.
     *
     * Records for people who are no longer enrolled, or for sessions of another course,
     * are ignored. A missing record is "not recorded", never an absence.
     *
     * @param array $students Enrolled participants keyed by user id.
     * @param array $sessions Sessions keyed by id.
     * @param array $attendance Attendance records with sessionid, userid and status.
     * @return array Rows keyed by user id, most unexcused absences first.
     */
    public static function absences(array $students, array $sessions, array $attendance): array {
        $rows = [];
        foreach ($students as $student) {
            $rows[(int)$student->id] = [
                'student' => $student,
                'unexcused' => [],
                'excused' => [],
                'flagged' => false,
            ];
        }
        foreach ($attendance as $record) {
            $userid = (int)$record->userid;
            $sessionid = (int)$record->sessionid;
            if (!isset($rows[$userid], $sessions[$sessionid])) {
                continue;
            }
            if ($record->status === self::UNEXCUSED_STATUS) {
                $rows[$userid]['unexcused'][$sessionid] = $sessions[$sessionid];
            } else if ($record->status === self::EXCUSED_STATUS) {
                $rows[$userid]['excused'][$sessionid] = $sessions[$sessionid];
            }
        }
        $bydate = static fn($a, $b): int => [(int)$a->sessiondate, (int)$a->id] <=> [(int)$b->sessiondate, (int)$b->id];
        foreach ($rows as &$row) {
            uasort($row['unexcused'], $bydate);
            uasort($row['excused'], $bydate);
            $row['flagged'] = count($row['unexcused']) >= self::ABSENCE_FLAG_THRESHOLD;
        }
        unset($row);
        // Stable sort keeps the roster's name order within the same count.
        uasort($rows, static fn(array $a, array $b): int => count($b['unexcused']) <=> count($a['unexcused']));
        return $rows;
    }

    /**
     * Attendance records of the course, reduced to the fields the count needs.
     *
     * @param int $courseid Course id.
     * @return array
     */
    private static function attendance_records(int $courseid): array {
        global $DB;

        return $DB->get_records_sql('SELECT a.id, a.sessionid, a.userid, a.status
              FROM {local_w3t_attendance} a
              JOIN {local_w3t_session} s ON s.id = a.sessionid
             WHERE s.courseid = :courseid', ['courseid' => $courseid]);
    }
}
