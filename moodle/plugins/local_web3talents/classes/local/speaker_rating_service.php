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
 * Student 1-5 star ratings of lecture speakers, reported only to cohort administrators.
 *
 * Nothing here notifies or exports to the speaker. Comments are shown to admins without
 * the student's name; the user id is kept only so each student has one editable rating.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class speaker_rating_service {
    /** Days after a lecture starts during which students can rate or change their rating. */
    public const WINDOW_DAYS = 14;

    /** Longest optional comment, in characters. */
    public const MAX_COMMENT = 1000;

    /**
     * Lectures a student can rate now: started, within the window, newest first.
     *
     * @param int $courseid Course id.
     * @param int|null $now Current time, for tests.
     * @return stdClass[] Sessions keyed by id.
     */
    public static function get_rateable_lectures(int $courseid, ?int $now = null): array {
        $now = $now ?? time();
        $earliest = $now - self::WINDOW_DAYS * DAYSECS;
        return array_filter(participation_service::get_sessions($courseid),
            static fn(stdClass $session): bool => participation_service::is_lecture_session($session)
                && (int)$session->sessiondate <= $now && (int)$session->sessiondate >= $earliest);
    }

    /**
     * Whether the user is an enrolled student of the cohort course.
     *
     * Demo accounts count here so they see the student pages; get_report() leaves their ratings out.
     *
     * @param stdClass $course Course.
     * @param int $userid User id.
     * @return bool
     */
    public static function is_student(stdClass $course, int $userid): bool {
        return isset(course_state_service::get_enrolled_students($course)[$userid]);
    }

    /**
     * The user's own ratings, keyed by session id.
     *
     * @param int $userid User id.
     * @param int[] $sessionids Session ids.
     * @return stdClass[]
     */
    public static function get_user_ratings(int $userid, array $sessionids): array {
        global $DB;

        if (!$sessionids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values($sessionids), SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        $ratings = [];
        foreach ($DB->get_records_select('local_w3t_speaker_rating', "userid = :userid AND sessionid $insql", $params) as $r) {
            $ratings[(int)$r->sessionid] = $r;
        }
        return $ratings;
    }

    /**
     * Save or update the student's rating for one lecture.
     *
     * @param stdClass $course Course.
     * @param int $sessionid Lecture session id.
     * @param int $userid Student id.
     * @param int $rating 1 to 5.
     * @param string $comment Optional text.
     * @param int|null $now Current time, for tests.
     * @return stdClass Saved record.
     */
    public static function save_rating(stdClass $course, int $sessionid, int $userid, int $rating, string $comment,
            ?int $now = null): stdClass {
        global $DB;

        $now = $now ?? time();
        if (!self::is_student($course, $userid)) {
            throw new moodle_exception('speaker_rating_error_not_student', 'local_web3talents');
        }
        if (!isset(self::get_rateable_lectures((int)$course->id, $now)[$sessionid])) {
            throw new moodle_exception('speaker_rating_error_closed', 'local_web3talents');
        }
        if ($rating < 1 || $rating > 5) {
            throw new moodle_exception('speaker_rating_error_stars', 'local_web3talents');
        }
        $comment = trim($comment);
        if (\core_text::strlen($comment) > self::MAX_COMMENT) {
            throw new moodle_exception('speaker_rating_error_comment', 'local_web3talents', '', self::MAX_COMMENT);
        }

        $existing = $DB->get_record('local_w3t_speaker_rating', ['sessionid' => $sessionid, 'userid' => $userid]);
        if ($existing) {
            $existing->rating = $rating;
            $existing->comment = $comment === '' ? null : $comment;
            $existing->timemodified = $now;
            $DB->update_record('local_w3t_speaker_rating', $existing);
            $id = (int)$existing->id;
        } else {
            $id = (int)$DB->insert_record('local_w3t_speaker_rating', [
                'sessionid' => $sessionid,
                'userid' => $userid,
                'rating' => $rating,
                'comment' => $comment === '' ? null : $comment,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }
        // Log the action only; the stars and comment stay in the rating table.
        $DB->insert_record('local_web3talents_log', [
            'eventtype' => $existing ? 'speaker_rating_updated' : 'speaker_rating_created',
            'userid' => $userid,
            'courseid' => (int)$course->id,
            'metadata' => json_encode(['sessionid' => $sessionid]),
            'timecreated' => $now,
        ]);
        return $DB->get_record('local_w3t_speaker_rating', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Admin report: every lecture with response count, average, star distribution and anonymous comments.
     *
     * @param stdClass $course Course.
     * @return array{students:int, lectures:array}
     */
    public static function get_report(stdClass $course): array {
        global $DB, $USER;

        mentor_room_access::require_admin((int)$course->id, (int)$USER->id);
        $lectures = array_filter(participation_service::get_sessions((int)$course->id),
            static fn(stdClass $session): bool => participation_service::is_lecture_session($session));
        $students = participation_service::get_students($course);
        $ratings = [];
        if ($lectures) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($lectures), SQL_PARAMS_NAMED);
            $ratings = $DB->get_records_select('local_w3t_speaker_rating', "sessionid $insql", $params,
                'timemodified DESC, id DESC');
            $demoids = demo_accounts::user_ids();
            $ratings = array_filter($ratings, static fn(stdClass $r): bool => !in_array((int)$r->userid, $demoids, true));
        }
        return ['students' => count($students), 'lectures' => self::summarise($lectures, $ratings)];
    }

    /**
     * Aggregate ratings per lecture. Pure function so it can be tested without a database.
     *
     * @param stdClass[] $lectures Lecture sessions keyed by id, in display order.
     * @param stdClass[] $ratings Rating records, newest first.
     * @return array
     */
    public static function summarise(array $lectures, array $ratings): array {
        $rows = [];
        foreach ($lectures as $lecture) {
            $rows[(int)$lecture->id] = ['session' => $lecture, 'count' => 0, 'average' => null,
                'distribution' => array_fill(1, 5, 0), 'comments' => []];
        }
        foreach ($ratings as $rating) {
            $sessionid = (int)$rating->sessionid;
            $stars = (int)$rating->rating;
            if (!isset($rows[$sessionid]) || $stars < 1 || $stars > 5) {
                continue;
            }
            $rows[$sessionid]['count']++;
            $rows[$sessionid]['distribution'][$stars]++;
            if ($rating->comment !== null && trim($rating->comment) !== '') {
                // No user id or name: comments are anonymous in the report.
                $rows[$sessionid]['comments'][] = ['rating' => $stars, 'text' => $rating->comment];
            }
        }
        foreach ($rows as &$row) {
            if ($row['count']) {
                $sum = 0;
                foreach ($row['distribution'] as $stars => $n) {
                    $sum += $stars * $n;
                }
                $row['average'] = $sum / $row['count'];
            }
        }
        unset($row);
        return $rows;
    }
}
