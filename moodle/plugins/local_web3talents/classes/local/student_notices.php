<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Short notices for participants on the dashboard: next session, lectures to rate, absence rule.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_web3talents\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Decide which notices a participant sees. Read-only: nothing is stored and nobody is messaged.
 */
class student_notices {
    /** Upcoming sessions within this many days are announced. */
    public const UPCOMING_DAYS = 7;

    /** Lectures can be rated this many days after they start (same window as the rating form). */
    public const RATING_WINDOW_DAYS = 14;

    /** Setting that shows the absence rule notice; off unless an admin turns it on. */
    public const ABSENCE_RULE_SETTING = 'notice_absence_rule';

    /**
     * Build the notices for one participant. Pure function so it can be tested without a database.
     *
     * @param \stdClass[] $sessions Course sessions with id, name and sessiondate.
     * @param int[] $ratedsessionids Lecture sessions the participant has already rated.
     * @param bool $showabsencerule Whether the absence rule notice is switched on.
     * @param int $now Current time.
     * @return array[] Notices in display order, each with a 'type' and the data it needs.
     */
    public static function build(array $sessions, array $ratedsessionids, bool $showabsencerule, int $now): array {
        $notices = [];

        $upcoming = array_filter($sessions, static fn(\stdClass $s): bool =>
            (int)$s->sessiondate > $now && (int)$s->sessiondate <= $now + self::UPCOMING_DAYS * DAYSECS);
        if ($upcoming) {
            usort($upcoming, static fn($a, $b) => [(int)$a->sessiondate, (int)$a->id] <=> [(int)$b->sessiondate, (int)$b->id]);
            $next = reset($upcoming);
            $notices[] = ['type' => 'upcoming', 'name' => (string)$next->name, 'sessiondate' => (int)$next->sessiondate];
        }

        $rated = array_flip(array_map('intval', $ratedsessionids));
        $torate = array_filter($sessions, static fn(\stdClass $s): bool =>
            (bool)preg_match('/\blectures?\b/i', (string)$s->name)
            && (int)$s->sessiondate <= $now
            && (int)$s->sessiondate >= $now - self::RATING_WINDOW_DAYS * DAYSECS
            && !isset($rated[(int)$s->id]));
        if ($torate) {
            usort($torate, static fn($a, $b) => (int)$b->sessiondate <=> (int)$a->sessiondate);
            $latest = reset($torate);
            $notices[] = ['type' => 'rate', 'name' => (string)$latest->name, 'sessiondate' => (int)$latest->sessiondate,
                'count' => count($torate)];
        }

        if ($showabsencerule) {
            $notices[] = ['type' => 'absencerule', 'threshold' => follow_up_service::ABSENCE_FLAG_THRESHOLD];
        }
        return $notices;
    }
}
