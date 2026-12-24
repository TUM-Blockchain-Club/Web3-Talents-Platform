<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_web3talents\local;

use context_course;
use moodle_exception;
use stdClass;

/**
 * Attendance, participation, and mentor availability workflow service.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class participation_service {
    public const ATTENDANCE_PRESENT = 'present';
    public const ATTENDANCE_LATE = 'late';
    public const ATTENDANCE_ABSENT = 'absent';
    public const ATTENDANCE_EXCUSED = 'excused';

    public const AVAILABILITY_AVAILABLE = 'available';
    public const AVAILABILITY_TENTATIVE = 'tentative';
    public const AVAILABILITY_UNAVAILABLE = 'unavailable';

    /**
     * Supported attendance statuses.
     *
     * @return array
     */
    public static function attendance_statuses(): array {
        return [
            self::ATTENDANCE_PRESENT => get_string('attendance_status_present', 'local_web3talents'),
            self::ATTENDANCE_LATE => get_string('attendance_status_late', 'local_web3talents'),
            self::ATTENDANCE_ABSENT => get_string('attendance_status_absent', 'local_web3talents'),
            self::ATTENDANCE_EXCUSED => get_string('attendance_status_excused', 'local_web3talents'),
        ];
    }

    /**
     * Supported mentor availability states.
     *
     * @return array
     */
    public static function availability_statuses(): array {
        return [
            self::AVAILABILITY_AVAILABLE => get_string('availability_status_available', 'local_web3talents'),
            self::AVAILABILITY_TENTATIVE => get_string('availability_status_tentative', 'local_web3talents'),
            self::AVAILABILITY_UNAVAILABLE => get_string('availability_status_unavailable', 'local_web3talents'),
        ];
    }

    /**
     * Return configured course.
     *
     * @return stdClass
     */
    public static function get_configured_course(): stdClass {
        return course_state_service::get_configured_course();
    }

    /**
     * Create or update a live session by course/name.
     *
     * @param int $courseid Course id.
     * @param string $name Session name.
     * @param int $sessiondate Session timestamp.
     * @param string $notes Admin notes.
     * @param int $actorid User id.
     * @return stdClass
     */
    public static function upsert_session(int $courseid, string $name, int $sessiondate, string $notes, int $actorid): stdClass {
        global $DB;

        mentor_room_access::require_admin($courseid, $actorid);

        $name = trim($name);
        if ($name === '') {
            throw new moodle_exception('error_session_name_required', 'local_web3talents');
        }
        if ($sessiondate <= 0) {
            throw new moodle_exception('error_session_date_required', 'local_web3talents');
        }

        $now = time();
        $record = $DB->get_record('local_w3t_session', ['courseid' => $courseid, 'name' => $name]);
        $values = (object)[
            'courseid' => $courseid,
            'name' => $name,
            'sessiondate' => $sessiondate,
            'notes' => trim($notes),
            'createdby' => $actorid,
            'timemodified' => $now,
        ];

        if ($record) {
            $values->id = $record->id;
            $values->createdby = $record->createdby;
            $values->timecreated = $record->timecreated;
            $DB->update_record('local_w3t_session', $values);
            self::log_event('participation_session_updated', $actorid, $courseid, ['sessionid' => (int)$record->id]);
            return $DB->get_record('local_w3t_session', ['id' => $record->id], '*', MUST_EXIST);
        }

        $values->timecreated = $now;
        $id = $DB->insert_record('local_w3t_session', $values);
        self::log_event('participation_session_created', $actorid, $courseid, ['sessionid' => (int)$id]);
        return $DB->get_record('local_w3t_session', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Create a live session, refusing to overwrite an existing one.
     *
     * The session name defaults to today's date on the admin form, so an upsert here
     * would silently re-date an existing session and its attendance.
     *
     * @param int $courseid Course id.
     * @param string $name Session name.
     * @param int $sessiondate Session timestamp.
     * @param string $notes Admin notes.
     * @param int $actorid User id.
     * @return stdClass
     */
    public static function create_session(int $courseid, string $name, int $sessiondate, string $notes, int $actorid): stdClass {
        global $DB;

        $name = trim($name);
        if ($name !== '' && $DB->record_exists('local_w3t_session', ['courseid' => $courseid, 'name' => $name])) {
            throw new moodle_exception('error_session_name_exists', 'local_web3talents', '', $name);
        }

        return self::upsert_session($courseid, $name, $sessiondate, $notes, $actorid);
    }

    /**
     * Update an existing live session in place.
     *
     * @param int $sessionid Session id.
     * @param string $name Session name.
     * @param int $sessiondate Session timestamp.
     * @param string $notes Admin notes.
     * @param int $actorid User id.
     * @return stdClass
     */
    public static function update_session(int $sessionid, string $name, int $sessiondate, string $notes, int $actorid): stdClass {
        global $DB;

        $session = $DB->get_record('local_w3t_session', ['id' => $sessionid], '*', MUST_EXIST);
        mentor_room_access::require_admin((int)$session->courseid, $actorid);
        $name = trim($name);
        if ($name === '') {
            throw new moodle_exception('error_session_name_required', 'local_web3talents');
        }
        if ($sessiondate <= 0) {
            throw new moodle_exception('error_session_date_required', 'local_web3talents');
        }
        $clash = $DB->get_record('local_w3t_session', ['courseid' => $session->courseid, 'name' => $name]);
        if ($clash && (int)$clash->id !== (int)$session->id) {
            throw new moodle_exception('error_session_name_exists', 'local_web3talents', '', $name);
        }

        $session->name = $name;
        $session->sessiondate = $sessiondate;
        $session->notes = trim($notes);
        $session->timemodified = time();
        $DB->update_record('local_w3t_session', $session);
        self::log_event('participation_session_updated', $actorid, (int)$session->courseid, ['sessionid' => $sessionid]);

        return $DB->get_record('local_w3t_session', ['id' => $sessionid], '*', MUST_EXIST);
    }

    /**
     * Return sessions for a course.
     *
     * @param int $courseid Course id.
     * @return array
     */
    public static function get_sessions(int $courseid): array {
        global $DB;

        return $DB->get_records('local_w3t_session', ['courseid' => $courseid], 'sessiondate DESC, id DESC');
    }

    /** Mentor scheduling excludes labelled lectures; retain custom/legacy presentation names. */
    public static function is_lecture_session(stdClass $session): bool {
        return (bool)preg_match('/\blectures?\b/i', $session->name);
    }

    /** Chronological mentor sessions, independent of the all-session attendance calendar. */
    public static function get_mentor_sessions(int $courseid): array {
        $sessions = array_filter(self::get_sessions($courseid),
            static fn($session) => !self::is_lecture_session($session));
        uasort($sessions, static fn($a, $b) => [(int)$a->sessiondate, (int)$a->id]
            <=> [(int)$b->sessiondate, (int)$b->id]);
        return $sessions;
    }

    /**
     * Return one session.
     *
     * @param int $sessionid Session id.
     * @return stdClass
     */
    public static function get_session(int $sessionid): stdClass {
        global $DB;

        return $DB->get_record('local_w3t_session', ['id' => $sessionid], '*', MUST_EXIST);
    }

    /**
     * Save attendance for an authorised student. The legacy score is read-only.
     *
     * @param int $sessionid Session id.
     * @param int $userid Student user id.
     * @param string $status Attendance status.
     * @param int $participation Deprecated compatibility argument; ignored.
     * @param string $notes Notes.
     * @param int $actorid Marker user id.
     * @return stdClass
     */
    public static function save_attendance(int $sessionid, int $userid, string $status, int $participation, string $notes, int $actorid): stdClass {
        global $DB;

        if (!isset(mentor_room_access::attendance_students($sessionid, $actorid)[$userid])) {
            throw new moodle_exception('error_not_assigned_room', 'local_web3talents');
        }

        if (!array_key_exists($status, self::attendance_statuses())) {
            throw new moodle_exception('error_invalid_attendance_status', 'local_web3talents');
        }
        $now = time();
        $record = $DB->get_record('local_w3t_attendance', ['sessionid' => $sessionid, 'userid' => $userid]);
        $values = (object)[
            'sessionid' => $sessionid,
            'userid' => $userid,
            'status' => $status,
            'source' => 'manual',
            // Legacy column retained for history only; this workflow no longer scores it.
            'participation' => $record ? (int)$record->participation : 0,
            'notes' => trim($notes),
            'markedby' => $actorid,
            'timemodified' => $now,
        ];

        if ($record) {
            $values->id = $record->id;
            $values->timecreated = $record->timecreated;
            $DB->update_record('local_w3t_attendance', $values);
            return $DB->get_record('local_w3t_attendance', ['id' => $record->id], '*', MUST_EXIST);
        }

        $values->timecreated = $now;
        $id = $DB->insert_record('local_w3t_attendance', $values);
        return $DB->get_record('local_w3t_attendance', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Save attendance for a whole session in one transaction.
     *
     * @param int $sessionid Session id.
     * @param array $rows Rows keyed by user id: ['status' => string, 'notes' => string].
     * @param int $actorid Marker user id.
     */
    public static function save_attendance_bulk(int $sessionid, array $rows, int $actorid): void {
        global $DB;

        $statuses = self::attendance_statuses();
        $allowed = mentor_room_access::attendance_students($sessionid, $actorid);
        foreach ($rows as $userid => $row) {
            if (!isset($allowed[$userid])) {
                throw new moodle_exception('error_not_assigned_room', 'local_web3talents');
            }
            if (!array_key_exists($row['status'] ?? '', $statuses)) {
                throw new moodle_exception('error_invalid_attendance_status', 'local_web3talents');
            }
        }

        $lock = zoom_attendance_service::session_lock($sessionid);
        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($rows as $userid => $row) {
                self::save_attendance(
                    $sessionid,
                    (int)$userid,
                    $row['status'],
                    (int)($row['participation'] ?? 0),
                    (string)($row['notes'] ?? ''),
                    $actorid
                );
            }
            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            $transaction->rollback($exception);
        } finally {
            $lock->release();
        }
    }

    /**
     * Save one mentor's availability across several sessions in one transaction.
     *
     * @param int $userid Mentor user id.
     * @param array $rows Rows keyed by session id: ['availability' => string, 'notes' => string].
     */
    public static function save_availability_bulk(int $userid, array $rows): void {
        global $DB;

        $statuses = self::availability_statuses();
        foreach ($rows as $row) {
            if (!array_key_exists($row['availability'] ?? '', $statuses)) {
                throw new moodle_exception('error_invalid_availability_status', 'local_web3talents');
            }
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($rows as $sessionid => $row) {
                self::save_availability($sessionid, $userid, $row['availability'], (string)($row['notes'] ?? ''));
            }
            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            $transaction->rollback($exception);
        }
    }

    /**
     * Save mentor availability for one session.
     *
     * @param int $sessionid Session id.
     * @param int $userid Mentor user id.
     * @param string $availability Availability status.
     * @param string $notes Notes.
     * @return stdClass
     */
    public static function save_availability(int $sessionid, int $userid, string $availability, string $notes): stdClass {
        global $DB;

        if (!array_key_exists($availability, self::availability_statuses())) {
            throw new moodle_exception('error_invalid_availability_status', 'local_web3talents');
        }

        $now = time();
        $record = $DB->get_record('local_w3t_mavail', ['sessionid' => $sessionid, 'userid' => $userid]);
        $values = (object)[
            'sessionid' => $sessionid,
            'userid' => $userid,
            'availability' => $availability,
            'notes' => trim($notes),
            'timemodified' => $now,
        ];

        if ($record) {
            $values->id = $record->id;
            $values->timecreated = $record->timecreated;
            $DB->update_record('local_w3t_mavail', $values);
            return $DB->get_record('local_w3t_mavail', ['id' => $record->id], '*', MUST_EXIST);
        }

        $values->timecreated = $now;
        $id = $DB->insert_record('local_w3t_mavail', $values);
        return $DB->get_record('local_w3t_mavail', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Return attendance records keyed by user id.
     *
     * @param int $sessionid Session id.
     * @return array
     */
    public static function get_attendance_by_user(int $sessionid): array {
        global $DB;

        $records = $DB->get_records('local_w3t_attendance', ['sessionid' => $sessionid]);
        $byuser = [];
        foreach ($records as $record) {
            $byuser[(int)$record->userid] = $record;
        }
        return $byuser;
    }

    /**
     * Return availability records keyed by user id.
     *
     * @param int $sessionid Session id.
     * @return array
     */
    public static function get_availability_by_user(int $sessionid): array {
        global $DB;

        $records = $DB->get_records('local_w3t_mavail', ['sessionid' => $sessionid]);
        $byuser = [];
        foreach ($records as $record) {
            $byuser[(int)$record->userid] = $record;
        }
        return $byuser;
    }

    /**
     * Return enrolled students of the cohort, without the shared demo accounts.
     *
     * @param stdClass $course Course.
     * @return array
     */
    public static function get_students(stdClass $course): array {
        return demo_accounts::without(course_state_service::get_enrolled_students($course), demo_accounts::emails());
    }

    /**
     * Return enrolled mentors.
     *
     * @param stdClass $course Course.
     * @return array
     */
    public static function get_mentors(stdClass $course): array {
        global $DB;

        $context = context_course::instance($course->id);
        $sql = "SELECT DISTINCT u.*
                  FROM {user} u
                  JOIN {role_assignments} ra ON ra.userid = u.id
                  JOIN {role} r ON r.id = ra.roleid
                 WHERE ra.contextid = :contextid
                   AND r.shortname IN (:legacyrole, :mentorrole)
                   AND u.deleted = 0
              ORDER BY u.lastname, u.firstname, u.id";
        $users = $DB->get_records_sql($sql, [
            'contextid' => $context->id,
            'legacyrole' => 'editingteacher',
            'mentorrole' => 'web3tmentor',
        ]);

        return array_filter($users, fn($user) => is_enrolled($context, $user, '', true));
    }

    /**
     * Write an operational log event.
     *
     * @param string $eventtype Event type.
     * @param int $userid Actor.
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
