<?php
namespace local_web3talents\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Read-only progress of the current weekly cycle for the admin checklist.
 *
 * Statuses describe the latest topic poll of the active buddy groups, the rooms generated
 * for it and how many placed students have a presentation grade. Nothing here changes data.
 */
class weekly_status_service {
    /** Finished. */
    public const TONE_DONE = 'done';
    /** Running now, nothing to do yet. */
    public const TONE_ACTIVE = 'active';
    /** Waiting for an admin action. */
    public const TONE_TODO = 'todo';
    /** Not reached yet. */
    public const TONE_IDLE = 'idle';

    /**
     * Collect the facts for the configured course with a handful of count queries.
     *
     * @param int $courseid Course id.
     * @return array Facts accepted by describe().
     */
    public static function facts(int $courseid): array {
        global $DB;

        $facts = ['round' => topic_round_service::get_current_round($courseid)];
        $round = $facts['round'];
        if (!$round) {
            return $facts;
        }
        $facts['groups'] = $DB->count_records('local_w3t_pgroup', ['partnersetid' => $round->partnersetid]);
        $facts['chosen'] = (int)$DB->count_records_sql('SELECT COUNT(DISTINCT pgroupid)
              FROM {local_w3t_choice} WHERE roundid = :roundid', ['roundid' => $round->id]);

        $result = room_assignment_service::get_latest_result((int)$round->id);
        if (!$result) {
            return $facts;
        }
        $facts['rooms'] = $DB->count_records('local_w3t_room', ['resultid' => $result->id]);
        $facts['mentoredrooms'] = (int)$DB->count_records_sql('SELECT COUNT(DISTINCT roomid)
              FROM {local_w3t_room_mentor} WHERE resultid = :resultid', ['resultid' => $result->id]);
        // Placed students are the denominator; grades for anyone no longer placed are ignored.
        // A demo account added to a team by hand is not a student to grade.
        [$demosql, $demoparams] = $DB->get_in_or_equal(demo_accounts::user_ids(), SQL_PARAMS_NAMED, 'demo', false, 0);
        $placed = "SELECT DISTINCT pm.userid
                     FROM {local_w3t_room_group} rg
                     JOIN {local_w3t_pmember} pm ON pm.pgroupid = rg.pgroupid
                     JOIN {user} u ON u.id = pm.userid AND u.deleted = 0
                    WHERE rg.resultid = :resultid AND u.id $demosql";
        $facts['students'] = (int)$DB->count_records_sql("SELECT COUNT(1) FROM ($placed) placed",
            ['resultid' => $result->id] + $demoparams);
        $facts['graded'] = (int)$DB->count_records_sql("SELECT COUNT(DISTINCT g.userid)
              FROM {local_w3t_room_grade} g
             WHERE g.resultid = :gradedresultid
               AND g.userid IN ($placed)", ['gradedresultid' => $result->id, 'resultid' => $result->id] + $demoparams);
        return $facts;
    }

    /**
     * Turn facts into one status per checklist item. Pure, so it can be tested without Moodle.
     *
     * Each status has a state (language string suffix), a tone and an optional detail with its
     * language string key and placeholder value.
     *
     * @param array $facts Output of facts().
     * @param int $now Current time.
     * @return array Keys poll, rooms and ratings.
     */
    public static function describe(array $facts, int $now): array {
        $round = $facts['round'] ?? null;
        if (!$round) {
            return [
                'poll' => self::status('notstarted', self::TONE_TODO),
                'rooms' => self::status('waitingpoll', self::TONE_IDLE),
                'ratings' => self::status('waitingrooms', self::TONE_IDLE),
            ];
        }

        $finalized = $round->status === topic_round_service::STATUS_FINALIZED;
        $votes = (object)['done' => (int)($facts['chosen'] ?? 0), 'total' => (int)($facts['groups'] ?? 0)];
        if ($finalized) {
            $poll = self::status('done', self::TONE_DONE, 'status_detail_votes', $votes);
        } else if ($round->status !== topic_round_service::STATUS_OPEN) {
            $poll = self::status('draft', self::TONE_TODO);
        } else if ((int)$round->opentime > $now) {
            $poll = self::status('scheduled', self::TONE_IDLE, 'status_detail_opens', (int)$round->opentime);
        } else if ((int)$round->closetime > $now) {
            $poll = self::status('open', self::TONE_ACTIVE, 'status_detail_votes_closes',
                (object)((array)$votes + ['time' => (int)$round->closetime]));
        } else {
            // The scheduled task finalizes closed polls; until then rooms cannot be generated.
            $poll = self::status('closing', self::TONE_ACTIVE, 'status_detail_votes', $votes);
        }

        if (!isset($facts['rooms'])) {
            return [
                'poll' => $poll,
                'rooms' => $finalized ? self::status('todo', self::TONE_TODO) : self::status('waitingpoll', self::TONE_IDLE),
                'ratings' => self::status('waitingrooms', self::TONE_IDLE),
            ];
        }

        $rooms = (int)$facts['rooms'];
        $missing = max(0, $rooms - (int)($facts['mentoredrooms'] ?? 0));
        $roomstatus = $missing
            ? self::status('mentorsmissing', self::TONE_TODO, 'status_detail_mentors_missing',
                (object)['rooms' => $rooms, 'missing' => $missing])
            : self::status('done', self::TONE_DONE, 'status_detail_rooms', $rooms);

        $graded = (int)($facts['graded'] ?? 0);
        $students = (int)($facts['students'] ?? 0);
        $counts = (object)['done' => min($graded, $students), 'total' => $students];
        if ($students > 0 && $graded >= $students) {
            $ratings = self::status('done', self::TONE_DONE, 'status_detail_rated', $counts);
        } else if ($graded > 0) {
            $ratings = self::status('inprogress', self::TONE_ACTIVE, 'status_detail_rated', $counts);
        } else {
            $ratings = self::status('notstarted', self::TONE_IDLE, 'status_detail_rated', $counts);
        }

        return ['poll' => $poll, 'rooms' => $roomstatus, 'ratings' => $ratings];
    }

    /**
     * Build one status entry.
     *
     * @param string $state Language string suffix.
     * @param string $tone One of the TONE_ constants.
     * @param string $detailkey Optional detail language string key.
     * @param mixed $detaila Placeholder for the detail string.
     * @return array
     */
    private static function status(string $state, string $tone, string $detailkey = '', $detaila = null): array {
        return ['state' => $state, 'tone' => $tone, 'detailkey' => $detailkey, 'detaila' => $detaila];
    }
}
