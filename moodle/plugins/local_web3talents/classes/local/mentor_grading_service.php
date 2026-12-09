<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_web3talents\local;

use moodle_exception;
use stdClass;

/**
 * Presentation-week mentor room grading workflow.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mentor_grading_service {
    public const MIN_GRADE = 0;
    public const MAX_GRADE = 6;

    /** Validate without truncating fractions or coercing malformed POST values to zero. */
    public static function normalise_grade($grade): ?float {
        if ($grade === null) {
            return null;
        }
        if ((!is_int($grade) && !is_float($grade) && !is_string($grade)) || !is_numeric($grade)) {
            throw new moodle_exception('error_invalid_room_grade', 'local_web3talents');
        }
        $value = (float)$grade;
        if (!is_finite($value) || $value < self::MIN_GRADE || $value > self::MAX_GRADE
                || $value * 2 !== floor($value * 2)) {
            throw new moodle_exception('error_invalid_room_grade', 'local_web3talents');
        }
        return $value;
    }

    /**
     * Get room mentor assignments keyed by room id.
     *
     * @param int $sessionid Session id.
     * @param int $resultid Room result id.
     * @return array
     */
    public static function get_assignments_by_room(int $sessionid, int $resultid): array {
        global $DB;

        $records = $DB->get_records('local_w3t_room_mentor', [
            'sessionid' => $sessionid,
            'resultid' => $resultid,
        ]);
        $byroom = [];
        foreach ($records as $record) {
            $byroom[(int)$record->roomid] = $record;
        }
        return $byroom;
    }

    /**
     * Get grade records keyed by student user id.
     *
     * @param int $sessionid Session id.
     * @param int $resultid Room result id.
     * @return array
     */
    public static function get_grades_by_user(int $sessionid, int $resultid): array {
        global $DB;

        $records = $DB->get_records('local_w3t_room_grade', [
            'sessionid' => $sessionid,
            'resultid' => $resultid,
        ]);
        $byuser = [];
        foreach ($records as $record) {
            $byuser[(int)$record->userid] = $record;
        }
        return $byuser;
    }

    /**
     * Auto-assign available mentors to currently unassigned rooms.
     *
     * Available mentors are used once. Extra available mentors are left unassigned.
     *
     * @param int $sessionid Session id.
     * @param int $resultid Room result id.
     * @param int $actorid Actor id.
     * @return array Counts.
     */
    public static function auto_assign_available_mentors(int $sessionid, int $resultid, int $actorid): array {
        global $DB;

        $state = room_assignment_service::get_result_state($resultid);
        self::require_assignment_admin((int)$state['result']->courseid, $actorid);
        room_mentor_service::validate_session($sessionid, (int)$state['result']->courseid);
        if (!empty($state['result']->sessionid) && (int)$state['result']->sessionid !== $sessionid) {
            throw new moodle_exception('room_mentor_wrong_session', 'local_web3talents');
        }
        $course = $DB->get_record('course', ['id' => $state['result']->courseid], '*', MUST_EXIST);
        $availablementors = self::get_available_mentors($course, $sessionid);
        $assignments = self::get_assignments_by_room($sessionid, $resultid);
        $assignedmentorids = [];
        foreach ($assignments as $assignment) {
            $assignedmentorids[(int)$assignment->mentorid] = true;
        }

        $created = 0;
        foreach ($state['rooms'] as $roomstate) {
            $roomid = (int)$roomstate['room']->id;
            if (isset($assignments[$roomid])) {
                continue;
            }

            $mentor = null;
            foreach ($availablementors as $candidate) {
                if (empty($assignedmentorids[(int)$candidate->id])) {
                    $mentor = $candidate;
                    break;
                }
            }
            if (!$mentor) {
                break;
            }

            self::assign_mentor($sessionid, $resultid, $roomid, (int)$mentor->id, $actorid, $state);
            $assignedmentorids[(int)$mentor->id] = true;
            $created++;
        }

        self::log_event('room_mentors_auto_assigned', $actorid, (int)$state['result']->courseid, [
            'sessionid' => $sessionid,
            'resultid' => $resultid,
            'created' => $created,
        ]);

        return [
            'created' => $created,
            'availablementors' => count($availablementors),
            'roomcount' => count($state['rooms']),
        ];
    }

    /**
     * Assign one official mentor to a room.
     *
     * @param int $sessionid Session id.
     * @param int $resultid Room result id.
     * @param int $roomid Room id.
     * @param int $mentorid Mentor user id, or zero to clear room assignment.
     * @param int $actorid Actor id.
     * @param array|null $state Preloaded result state, or null to load it.
     */
    public static function assign_mentor(
        int $sessionid,
        int $resultid,
        int $roomid,
        int $mentorid,
        int $actorid,
        ?array $state = null
    ): void {
        global $DB;

        $state = $state ?? room_assignment_service::get_result_state($resultid);
        self::require_assignment_admin((int)$state['result']->courseid, $actorid);
        room_mentor_service::validate_session($sessionid, (int)$state['result']->courseid);
        if (!empty($state['result']->sessionid) && (int)$state['result']->sessionid !== $sessionid) {
            throw new moodle_exception('room_mentor_wrong_session', 'local_web3talents');
        }
        if (!self::state_has_room($state, $roomid)) {
            throw new moodle_exception('error_room_missing', 'local_web3talents');
        }
        // Everything is validated up front: throwing inside the transaction below would
        // leave it open for the rest of the request.
        if ($mentorid > 0) {
            $course = $DB->get_record('course', ['id' => $state['result']->courseid], '*', MUST_EXIST);
            $mentorids = array_map('intval', array_keys(participation_service::get_mentors($course)));
            if (!in_array($mentorid, $mentorids, true)) {
                throw new moodle_exception('error_invalid_room_mentor', 'local_web3talents');
            }
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            $DB->delete_records('local_w3t_room_mentor', [
                'sessionid' => $sessionid,
                'resultid' => $resultid,
                'roomid' => $roomid,
            ]);

            if ($mentorid > 0) {
                $DB->delete_records('local_w3t_room_mentor', [
                    'sessionid' => $sessionid,
                    'resultid' => $resultid,
                    'mentorid' => $mentorid,
                ]);
                $now = time();
                $DB->insert_record('local_w3t_room_mentor', [
                    'sessionid' => $sessionid,
                    'resultid' => $resultid,
                    'roomid' => $roomid,
                    'mentorid' => $mentorid,
                    'assignedby' => $actorid,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ]);
            }
            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            $transaction->rollback($exception);
        }

        self::log_event('room_mentor_assigned', $actorid, (int)$state['result']->courseid, [
            'sessionid' => $sessionid,
            'resultid' => $resultid,
            'roomid' => $roomid,
            'mentorid' => $mentorid,
        ]);
    }

    /**
     * Save a whole room worth of presentation grades in one transaction.
     *
     * The payload is validated in full before the first write, so an invalid grade
     * halfway down the list cannot leave the earlier rows committed.
     *
     * @param int $sessionid Session id.
     * @param int $resultid Room result id.
     * @param int $roomid Room id.
     * @param array $rows Grades keyed by student user id: ['grade' => float|null, 'notes' => string].
     * @param int $gradedby Actor id.
     * @param array|null $state Preloaded result state, or null to load it.
     */
    public static function save_grades_bulk(
        int $sessionid,
        int $resultid,
        int $roomid,
        array $rows,
        int $gradedby,
        ?array $state = null
    ): void {
        global $DB;

        mentor_room_access::require_grade_room($sessionid, $resultid, $roomid, $gradedby);
        $state = room_assignment_service::get_result_state($resultid);
        foreach ($rows as $userid => $row) {
            if (!self::room_has_student($state, $roomid, (int)$userid)) {
                throw new moodle_exception('error_grade_student_not_in_room', 'local_web3talents');
            }
            $rows[$userid]['grade'] = self::normalise_grade($row['grade'] ?? null);
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($rows as $userid => $row) {
                self::save_grade(
                    $sessionid,
                    $resultid,
                    $roomid,
                    (int)$userid,
                    $row['grade'],
                    (string)($row['notes'] ?? ''),
                    $gradedby,
                    $state
                );
            }
            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            $transaction->rollback($exception);
        }
    }

    /** Save one room's grades and attendance together, retaining unchanged Zoom records and attendance notes. */
    public static function save_grades_and_attendance(int $sessionid, int $resultid, int $roomid,
            array $grades, array $statuses, int $actorid): void {
        global $DB;
        mentor_room_access::require_grade_room($sessionid, $resultid, $roomid, $actorid);
        $session = participation_service::get_session($sessionid);
        $context = \context_course::instance($session->courseid);
        require_capability('local/web3talents:gradeassignedroom', $context, $actorid);
        $state = room_assignment_service::get_result_state($resultid);
        $allowed = [];
        if ($statuses) {
            require_capability('local/web3talents:manageparticipation', $context, $actorid);
            $allowed = mentor_room_access::attendance_students($sessionid, $actorid);
        }
        foreach ($statuses as $userid => $status) {
            if (!self::room_has_student($state, $roomid, (int)$userid) || !isset($allowed[$userid])) {
                throw new moodle_exception('error_not_assigned_room', 'local_web3talents');
            }
            if ($status !== '' && !array_key_exists($status, participation_service::attendance_statuses())) {
                throw new moodle_exception('error_invalid_attendance_status', 'local_web3talents');
            }
        }
        // Validate scores before opening the transaction, so invalid requests cannot partially save.
        foreach ($grades as $userid => $row) {
            if (!self::room_has_student($state, $roomid, (int)$userid)) {
                throw new moodle_exception('error_grade_student_not_in_room', 'local_web3talents');
            }
            $grades[$userid]['grade'] = self::normalise_grade($row['grade'] ?? null);
        }
        $lock = zoom_attendance_service::session_lock($sessionid);
        $tx = $DB->start_delegated_transaction();
        try {
            self::save_grades_bulk($sessionid, $resultid, $roomid, $grades, $actorid);
            $existing = participation_service::get_attendance_by_user($sessionid);
            foreach ($statuses as $userid => $status) {
                $old = $existing[$userid] ?? null;
                // Unrecorded is not absent. Saving unchanged attendance must not override Zoom.
                if ($status === '' || ($old && $old->status === $status)) { continue; }
                participation_service::save_attendance($sessionid, (int)$userid, $status, 0,
                    (string)($old->notes ?? ''), $actorid);
            }
            $tx->allow_commit();
        } catch (\Throwable $e) { $tx->rollback($e); }
        finally { $lock->release(); }
    }

    /**
     * Save or clear one student presentation grade.
     *
     * @param int $sessionid Session id.
     * @param int $resultid Room result id.
     * @param int $roomid Room id.
     * @param int $userid Student user id.
     * @param float|null $grade Grade 0-6 in half-point increments, or null to clear.
     * @param string $notes Notes.
     * @param int $gradedby Actor id.
     * @param array|null $state Preloaded result state, or null to load it.
     */
    public static function save_grade(
        int $sessionid,
        int $resultid,
        int $roomid,
        int $userid,
        ?float $grade,
        string $notes,
        int $gradedby,
        ?array $state = null
    ): void {
        global $DB;

        mentor_room_access::require_grade_room($sessionid, $resultid, $roomid, $gradedby);
        $state = room_assignment_service::get_result_state($resultid);
        if (!self::room_has_student($state, $roomid, $userid)) {
            throw new moodle_exception('error_grade_student_not_in_room', 'local_web3talents');
        }

        $existing = $DB->get_record('local_w3t_room_grade', [
            'sessionid' => $sessionid,
            'resultid' => $resultid,
            'userid' => $userid,
        ]);

        if ($grade === null) {
            if ($existing) {
                $DB->delete_records('local_w3t_room_grade', ['id' => $existing->id]);
            }
            return;
        }

        $grade = self::normalise_grade($grade);

        $now = time();
        $record = (object)[
            'sessionid' => $sessionid,
            'resultid' => $resultid,
            'roomid' => $roomid,
            'userid' => $userid,
            'grade' => $grade,
            'notes' => trim($notes),
            'gradedby' => $gradedby,
            'timemodified' => $now,
        ];

        if ($existing) {
            $record->id = $existing->id;
            $record->timecreated = $existing->timecreated;
            $DB->update_record('local_w3t_room_grade', $record);
            return;
        }

        $record->timecreated = $now;
        $DB->insert_record('local_w3t_room_grade', $record);
    }

    /**
     * Return rooms assigned to one mentor.
     *
     * @param array $state Room result state.
     * @param array $assignments Assignments keyed by room id.
     * @param int $mentorid Mentor id.
     * @return array
     */
    public static function rooms_for_mentor(array $state, array $assignments, int $mentorid): array {
        return array_values(array_filter($state['rooms'], function(array $roomstate) use ($assignments, $mentorid): bool {
            $assignment = $assignments[(int)$roomstate['room']->id] ?? null;
            return $assignment && (int)$assignment->mentorid === $mentorid;
        }));
    }

    /**
     * Return available enrolled mentors for a session.
     *
     * @param stdClass $course Course.
     * @param int $sessionid Session id.
     * @return array
     */
    public static function get_available_mentors(stdClass $course, int $sessionid): array {
        $mentors = participation_service::get_mentors($course);
        $availability = participation_service::get_availability_by_user($sessionid);

        return array_values(array_filter($mentors, function(stdClass $mentor) use ($availability): bool {
            $record = $availability[(int)$mentor->id] ?? null;
            return empty($mentor->suspended) && $record
                && $record->availability === participation_service::AVAILABILITY_AVAILABLE;
        }));
    }

    /**
     * Return whether a room belongs to a result state.
     *
     * @param array $state Room result state.
     * @param int $roomid Room id.
     * @return bool
     */
    private static function state_has_room(array $state, int $roomid): bool {
        foreach ($state['rooms'] as $roomstate) {
            if ((int)$roomstate['room']->id === $roomid) {
                return true;
            }
        }
        return false;
    }

    /** Enforce room-assignment permissions in the service as well as the UI. */
    private static function require_assignment_admin(int $courseid, int $actorid): void {
        $context = \context_course::instance($courseid);
        require_capability('local/web3talents:manage', $context, $actorid);
        require_capability('local/web3talents:assignroommentors', $context, $actorid);
    }

    /**
     * Return whether a student is in a room.
     *
     * @param array $state Room result state.
     * @param int $roomid Room id.
     * @param int $userid Student id.
     * @return bool
     */
    private static function room_has_student(array $state, int $roomid, int $userid): bool {
        foreach ($state['rooms'] as $roomstate) {
            if ((int)$roomstate['room']->id !== $roomid) {
                continue;
            }
            foreach ($roomstate['assignments'] as $assignment) {
                foreach ($assignment['members'] as $member) {
                    if ((int)$member->id === $userid) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * Write an operational event.
     *
     * @param string $eventtype Event type.
     * @param int $userid Actor id.
     * @param int $courseid Course id.
     * @param array $metadata Metadata.
     */
    private static function log_event(string $eventtype, int $userid, int $courseid, array $metadata): void {
        global $DB;

        $DB->insert_record('local_web3talents_log', [
            'eventtype' => $eventtype,
            'userid' => $userid,
            'courseid' => $courseid,
            'metadata' => json_encode($metadata),
            'timecreated' => time(),
        ]);
    }
}
