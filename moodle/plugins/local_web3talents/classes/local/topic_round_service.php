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
 * Weekly group-slot topic selection workflow.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class topic_round_service {
    public const STATUS_DRAFT = 'draft';
    public const STATUS_OPEN = 'open';
    public const STATUS_FINALIZED = 'finalized';
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Default four topics for first-release weekly rounds.
     *
     * @return array
     */
    public static function default_topics(): array {
        return [
            'Blockchain Foundations',
            'Wallets And Transactions',
            'Smart Contracts',
            'Applications And Protocols',
        ];
    }

    /**
     * Use the course topic name and the delegated subsection names set by the worksheet publisher.
     * Read them in course order. Unnamed, placeholder or hidden subtopics cannot seed a poll.
     *
     * @return array Poll names and ordered choices keyed by parent section id.
     */
    public static function get_poll_sources(stdClass $course): array {
        $sources = [];
        foreach (get_fast_modinfo($course)->get_listed_section_info_all() as $section) {
            $name = trim((string)$section->name);
            if (!$section->section || !$section->visible || $name === '') {
                continue;
            }
            $topics = [];
            foreach ($section->get_sequence_cm_infos() as $cm) {
                if ($cm->modname !== 'subsection') {
                    continue;
                }
                $child = $cm->get_delegated_section_info();
                $title = trim((string)($child->name ?? ''));
                if (!$cm->visible || $cm->deletioninprogress || !$child || !$child->visible ||
                        $title === '' || preg_match('/^Subtopic\s+\d+$/i', $title)) {
                    continue 2;
                }
                $topics[] = $title;
            }
            if (count($topics) === 4) {
                $sources[(int)$section->id] = ['name' => $name, 'topics' => $topics];
            }
        }
        return $sources;
    }

    /**
     * Return the configured fundamentals course.
     *
     * @return stdClass
     */
    public static function get_configured_course(): stdClass {
        return course_state_service::get_configured_course();
    }

    /**
     * Create a partner set and mark it active for the course.
     *
     * @param int $courseid Course id.
     * @param string $name Partner set name.
     * @return stdClass
     */
    public static function create_partner_set(int $courseid, string $name): stdClass {
        global $DB;

        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $DB->set_field('local_w3t_pset', 'active', 0, ['courseid' => $courseid]);
        $id = $DB->insert_record('local_w3t_pset', [
            'courseid' => $courseid,
            'name' => trim($name),
            'active' => 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $transaction->allow_commit();

        return $DB->get_record('local_w3t_pset', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Parse and validate the partner-group textarea before anything is written.
     *
     * @param string $raw Raw textarea content, one "Group: user1, user2" line per group.
     * @return array ['groups' => [['name' => string, 'userids' => int[]]], 'errors' => string[]]
     */
    public static function parse_partner_group_lines(string $raw): array {
        global $DB;

        $groups = [];
        $errors = [];
        $seennames = [];
        $seenusers = [];

        foreach (preg_split('/\R/', $raw) ?: [] as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $linenumber = $index + 1;
            if (!str_contains($line, ':')) {
                $errors[] = get_string('error_partner_line_format', 'local_web3talents', $linenumber);
                continue;
            }

            [$groupname, $membersraw] = array_map('trim', explode(':', $line, 2));
            if ($groupname === '') {
                $errors[] = get_string('error_partner_line_group_name', 'local_web3talents', $linenumber);
                continue;
            }
            $namekey = \core_text::strtolower($groupname);
            if (isset($seennames[$namekey])) {
                $errors[] = get_string('error_partner_line_duplicate_group', 'local_web3talents', (object)[
                    'line' => $linenumber,
                    'name' => $groupname,
                ]);
                continue;
            }
            $seennames[$namekey] = true;

            $userids = [];
            $linefailed = false;
            foreach (array_map('trim', explode(',', $membersraw)) as $username) {
                if ($username === '') {
                    continue;
                }
                $user = $DB->get_record('user', ['username' => \core_text::strtolower($username), 'deleted' => 0]);
                if (!$user) {
                    $errors[] = get_string('error_partner_line_unknown_user', 'local_web3talents', (object)[
                        'line' => $linenumber,
                        'username' => $username,
                    ]);
                    $linefailed = true;
                    continue;
                }
                if (isset($seenusers[(int)$user->id])) {
                    $errors[] = get_string('error_partner_line_duplicate_user', 'local_web3talents', (object)[
                        'line' => $linenumber,
                        'username' => $username,
                    ]);
                    $linefailed = true;
                    continue;
                }
                $seenusers[(int)$user->id] = true;
                $userids[] = (int)$user->id;
            }

            if ($linefailed) {
                continue;
            }
            if (!$userids) {
                $errors[] = get_string('error_partner_line_no_members', 'local_web3talents', $linenumber);
                continue;
            }
            $groups[] = ['name' => $groupname, 'userids' => $userids];
        }

        if (!$groups && !$errors) {
            $errors[] = get_string('error_partner_no_groups', 'local_web3talents');
        }

        return ['groups' => $groups, 'errors' => $errors];
    }

    /**
     * Create a partner set and all of its groups in one transaction.
     *
     * A half-built set would silently strip partner groups from the cohort, so either
     * every group lands or the previously active set stays untouched.
     *
     * @param int $courseid Course id.
     * @param string $name Partner set name.
     * @param array $groups Validated group definitions from parse_partner_group_lines().
     * @return stdClass Partner set record.
     */
    public static function create_partner_set_with_groups(int $courseid, string $name, array $groups): stdClass {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $set = self::create_partner_set($courseid, $name);
            foreach ($groups as $group) {
                self::create_partner_group((int)$set->id, $group['name'], $group['userids']);
            }
            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            $transaction->rollback($exception);
        }

        return $DB->get_record('local_w3t_pset', ['id' => $set->id], '*', MUST_EXIST);
    }

    /**
     * Return the active partner set for a course, if any.
     *
     * @param int $courseid Course id.
     * @return stdClass|null
     */
    public static function get_active_partner_set(int $courseid): ?stdClass {
        global $DB;

        $records = $DB->get_records('local_w3t_pset', ['courseid' => $courseid, 'active' => 1], 'timemodified DESC, id DESC', '*', 0, 1);
        return $records ? reset($records) : null;
    }

    /**
     * Add a partner group to a partner set.
     *
     * @param int $partnersetid Partner set id.
     * @param string $name Group name.
     * @param array $userids Student user ids.
     * @return stdClass
     */
    public static function create_partner_group(int $partnersetid, string $name, array $userids): stdClass {
        global $DB;

        $partnerset = $DB->get_record('local_w3t_pset', ['id' => $partnersetid], '*', MUST_EXIST);
        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $pgroupid = $DB->insert_record('local_w3t_pgroup', [
            'partnersetid' => $partnersetid,
            'name' => trim($name),
            'sortorder' => $DB->count_records('local_w3t_pgroup', ['partnersetid' => $partnersetid]) + 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $seen = [];
        foreach ($userids as $userid) {
            $userid = (int)$userid;
            if ($userid <= 0 || isset($seen[$userid])) {
                continue;
            }
            self::ensure_user_available_for_partner_set($partnerset, $userid);
            $DB->insert_record('local_w3t_pmember', [
                'pgroupid' => $pgroupid,
                'userid' => $userid,
                'timecreated' => $now,
            ]);
            $seen[$userid] = true;
        }

        $transaction->allow_commit();
        return $DB->get_record('local_w3t_pgroup', ['id' => $pgroupid], '*', MUST_EXIST);
    }

    /**
     * Create a weekly round with four default topics.
     *
     * @param int $courseid Course id.
     * @param int $partnersetid Partner set id.
     * @param string $name Round name.
     * @param int $opentime Open timestamp.
     * @param int $closetime Close timestamp.
     * @param int $defaultslots Default group slots per topic.
     * @param array|null $topics Topic names.
     * @return stdClass
     */
    public static function create_round(int $courseid, int $partnersetid, string $name, int $opentime, int $closetime, int $defaultslots = 5, ?array $topics = null): stdClass {
        global $DB;

        if ($closetime <= $opentime) {
            throw new moodle_exception('error_invalid_round_window', 'local_web3talents');
        }
        $name = trim($name);
        $topics = self::normalise_topic_names($topics ?? self::default_topics());
        foreach (array_merge([$name], $topics) as $label) {
            if ($label === '' || \core_text::strlen($label) > 255) {
                throw new moodle_exception('poll_names_invalid', 'local_web3talents');
            }
        }

        // Serialize opening the poll with both manual and draft-based team activation.
        $lock = \core\lock\lock_config::get_lock_factory('local_web3talents')->get_lock('team-activation-' . $courseid, 10);
        if (!$lock) {
            throw new moodle_exception('team_draft_busy', 'local_web3talents');
        }
        try {
            $set = self::get_active_partner_set($courseid);
            if (!$set || (int)$set->id !== $partnersetid) {
                throw new moodle_exception('poll_groups_changed', 'local_web3talents');
            }
            if (self::has_open_round($courseid, $partnersetid)) {
                throw new moodle_exception('error_open_round_exists', 'local_web3talents');
            }
            $transaction = $DB->start_delegated_transaction();
            $now = time();
            $roundid = $DB->insert_record('local_w3t_round', [
                'courseid' => $courseid,
                'partnersetid' => $partnersetid,
                'name' => $name,
                'opentime' => $opentime,
                'closetime' => $closetime,
                'status' => self::STATUS_OPEN,
                'defaultslots' => max(1, $defaultslots),
                'finalizedtime' => null,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);

            $sortorder = 1;
            foreach ($topics as $topic) {
                $DB->insert_record('local_w3t_topic', [
                    'roundid' => $roundid,
                    'name' => $topic,
                    'slotlimit' => max(1, $defaultslots),
                    'sortorder' => $sortorder++,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ]);
            }
            $transaction->allow_commit();
            return $DB->get_record('local_w3t_round', ['id' => $roundid], '*', MUST_EXIST);
        } catch (\Throwable $e) {
            if (isset($transaction) && !$transaction->is_disposed()) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * Check whether a course already has an open round.
     *
     * Rounds belonging to a superseded partner set are ignored, so a leftover round
     * cannot block the current cohort forever.
     *
     * @param int $courseid Course id.
     * @param int|null $partnersetid Partner set to scope to, or null for the active set.
     * @return bool
     */
    public static function has_open_round(int $courseid, ?int $partnersetid = null): bool {
        global $DB;

        if ($partnersetid === null) {
            $active = self::get_active_partner_set($courseid);
            if (!$active) {
                return false;
            }
            $partnersetid = (int)$active->id;
        }

        return $DB->record_exists('local_w3t_round', [
            'courseid' => $courseid,
            'partnersetid' => $partnersetid,
            'status' => self::STATUS_OPEN,
        ]);
    }

    /**
     * Cancel a round that has not been finalized yet.
     *
     * @param int $roundid Round id.
     * @param int $actorid Actor id.
     * @return stdClass Cancelled round.
     */
    public static function cancel_round(int $roundid, int $actorid): stdClass {
        global $DB;

        $round = $DB->get_record('local_w3t_round', ['id' => $roundid], '*', MUST_EXIST);
        if ($round->status === self::STATUS_FINALIZED) {
            throw new moodle_exception('error_round_already_finalized', 'local_web3talents');
        }
        if ($round->status === self::STATUS_CANCELLED) {
            return $round;
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            $round->status = self::STATUS_CANCELLED;
            $round->timemodified = time();
            $DB->update_record('local_w3t_round', $round);
            self::log_event('topic_round_cancelled', $actorid, (int)$round->courseid, ['roundid' => $roundid]);
            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            $transaction->rollback($exception);
        }

        return $DB->get_record('local_w3t_round', ['id' => $roundid], '*', MUST_EXIST);
    }

    /**
     * Clean topic names and ensure exactly four non-empty topics.
     *
     * @param array $topics Topic names.
     * @return array
     */
    private static function normalise_topic_names(array $topics): array {
        $cleaned = [];
        foreach ($topics as $topic) {
            $topic = trim((string)$topic);
            if ($topic !== '') {
                $cleaned[] = $topic;
            }
        }

        if (count($cleaned) !== 4) {
            throw new moodle_exception('error_four_topics_required', 'local_web3talents');
        }
        return array_values($cleaned);
    }

    /**
     * Return the current round visible to students.
     *
     * @param int $courseid Course id.
     * @return stdClass|null
     */
    public static function get_current_round(int $courseid): ?stdClass {
        global $DB;

        // Rounds are only meaningful alongside the partner set they were built from,
        // otherwise students see a round they have no group in.
        $active = self::get_active_partner_set($courseid);
        if (!$active) {
            return null;
        }

        $now = time();
        $sql = "SELECT *
                  FROM {local_w3t_round}
                 WHERE courseid = :courseid
                   AND partnersetid = :partnersetid
                   AND status = :status
                   AND opentime <= :nowopen
                   AND closetime > :nowclose
              ORDER BY opentime DESC, id DESC";
        $records = $DB->get_records_sql($sql, [
            'courseid' => $courseid,
            'partnersetid' => (int)$active->id,
            'status' => self::STATUS_OPEN,
            'nowopen' => $now,
            'nowclose' => $now,
        ], 0, 1);

        if ($records) {
            return reset($records);
        }

        $records = $DB->get_records_select(
            'local_w3t_round',
            'courseid = :courseid AND partnersetid = :partnersetid AND status <> :cancelled',
            ['courseid' => $courseid, 'partnersetid' => (int)$active->id, 'cancelled' => self::STATUS_CANCELLED],
            'id DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Return buddy group sets and their members for the group management page.
     *
     * @param int $courseid Course id.
     * @return array
     */
    public static function get_partner_set_state(int $courseid): array {
        global $DB;

        $sets = $DB->get_records('local_w3t_pset', ['courseid' => $courseid], 'active DESC, id DESC');
        return [
            'sets' => $sets,
            'groups' => self::get_partner_groups_for_sets(array_keys($sets)),
        ];
    }

    /** Return poll history and slot usage without loading team member rosters. */
    public static function get_round_state(int $courseid): array {
        global $DB;
        $rounds = $DB->get_records('local_w3t_round', ['courseid' => $courseid], 'id DESC');
        return [
            'rounds' => $rounds,
            'topics' => self::get_topics_for_rounds(array_keys($rounds)),
        ];
    }

    /**
     * Return student-facing state for a round.
     *
     * @param int $roundid Round id.
     * @param int $userid User id.
     * @return array
     */
    public static function get_student_state(int $roundid, int $userid): array {
        global $DB;

        $round = $DB->get_record('local_w3t_round', ['id' => $roundid], '*', MUST_EXIST);
        $pgroup = self::get_partner_group_for_user($round->partnersetid, $userid);
        $members = $pgroup ? self::get_partner_group_members($pgroup->id) : [];
        $topics = self::topics_with_capacity($roundid);
        $choice = $pgroup ? $DB->get_record('local_w3t_choice', ['roundid' => $roundid, 'pgroupid' => $pgroup->id]) : null;

        return [
            'round' => $round,
            'pgroup' => $pgroup,
            'members' => $members,
            'topics' => $topics,
            'choice' => $choice,
            'isopen' => self::is_round_open($round),
        ];
    }

    /**
     * Select or change the topic for the user's whole partner group.
     *
     * @param int $roundid Round id.
     * @param int $userid Acting user id.
     * @param int $topicid Topic id.
     * @return stdClass Choice record.
     */
    public static function select_topic(int $roundid, int $userid, int $topicid): stdClass {
        global $DB;

        $lockfactory = \core\lock\lock_config::get_lock_factory('local_web3talents_topic_choice');
        $lock = $lockfactory->get_lock("round:{$roundid}", 10);
        if (!$lock) {
            throw new moodle_exception('error_choice_locked', 'local_web3talents');
        }

        try {
            $transaction = null;
            try {
                $transaction = $DB->start_delegated_transaction();
                $round = $DB->get_record('local_w3t_round', ['id' => $roundid], '*', MUST_EXIST);
                if (!self::is_round_open($round)) {
                    throw new moodle_exception('error_round_not_open', 'local_web3talents');
                }

                $topic = $DB->get_record('local_w3t_topic', ['id' => $topicid, 'roundid' => $roundid], '*', MUST_EXIST);
                $pgroup = self::get_partner_group_for_user((int)$round->partnersetid, $userid);
                if (!$pgroup) {
                    throw new moodle_exception('error_no_partner_group', 'local_web3talents');
                }

                $choice = $DB->get_record('local_w3t_choice', ['roundid' => $roundid, 'pgroupid' => $pgroup->id]);
                $usedslots = self::count_topic_choices($roundid, $topicid, $choice ? (int)$pgroup->id : null);
                if ($usedslots >= (int)$topic->slotlimit && (!$choice || (int)$choice->topicid !== (int)$topicid)) {
                    throw new moodle_exception('error_topic_full', 'local_web3talents', '', $topic->name);
                }

                $now = time();
                if ($choice) {
                    $choice->topicid = $topicid;
                    $choice->selectedby = $userid;
                    $choice->timemodified = $now;
                    $DB->update_record('local_w3t_choice', $choice);
                } else {
                    $choice = (object)[
                        'roundid' => $roundid,
                        'topicid' => $topicid,
                        'pgroupid' => $pgroup->id,
                        'selectedby' => $userid,
                        'timeselected' => $now,
                        'timemodified' => $now,
                    ];
                    $choice->id = $DB->insert_record('local_w3t_choice', $choice);
                }

                self::log_event('topic_choice_saved', $userid, (int)$round->courseid, [
                    'roundid' => $roundid,
                    'topicid' => $topicid,
                    'pgroupid' => $pgroup->id,
                ]);
                $transaction->allow_commit();
                return $DB->get_record('local_w3t_choice', ['id' => $choice->id], '*', MUST_EXIST);
            } catch (\Throwable $exception) {
                if ($transaction) {
                    $transaction->rollback($exception);
                }
                throw $exception;
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Finalize any open rounds whose close time has passed.
     *
     * @return int Number of finalized rounds.
     */
    public static function finalize_due_rounds(): int {
        global $DB;

        $rounds = $DB->get_records_select(
            'local_w3t_round',
            'status = :status AND closetime <= :now',
            ['status' => self::STATUS_OPEN, 'now' => time()],
            'closetime ASC, id ASC'
        );

        $count = 0;
        foreach ($rounds as $round) {
            self::finalize_round((int)$round->id);
            $count++;
        }
        return $count;
    }

    /**
     * Finalize one round by creating Moodle topic groups and informing students.
     *
     * @param int $roundid Round id.
     * @return stdClass Finalized round.
     */
    public static function finalize_round(int $roundid): stdClass {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/group/lib.php');
        require_once($CFG->libdir . '/messagelib.php');

        $lockfactory = \core\lock\lock_config::get_lock_factory('local_web3talents_round_finalize');
        $lock = $lockfactory->get_lock("round:{$roundid}", 30);
        if (!$lock) {
            throw new moodle_exception('error_finalize_locked', 'local_web3talents');
        }

        try {
            $transaction = $DB->start_delegated_transaction();
            $round = $DB->get_record('local_w3t_round', ['id' => $roundid], '*', MUST_EXIST);
            if ($round->status === self::STATUS_FINALIZED) {
                $transaction->allow_commit();
                return $round;
            }

            $course = $DB->get_record('course', ['id' => $round->courseid], '*', MUST_EXIST);
            $topics = $DB->get_records('local_w3t_topic', ['roundid' => $roundid], 'sortorder ASC, id ASC');
            foreach ($topics as $topic) {
                $moodlegroup = self::ensure_moodle_topic_group($course, $round, $topic);
                $members = self::get_selected_members_for_topic($roundid, (int)$topic->id);
                foreach ($members as $member) {
                    if (!$DB->record_exists('groups_members', ['groupid' => $moodlegroup->id, 'userid' => $member->id])) {
                        groups_add_member($moodlegroup, $member);
                    }
                    self::notify_final_assignment($member, $round, $topic);
                }
            }

            $round->status = self::STATUS_FINALIZED;
            $round->finalizedtime = time();
            $round->timemodified = time();
            $DB->update_record('local_w3t_round', $round);
            self::log_event('topic_round_finalized', get_admin()->id, (int)$round->courseid, ['roundid' => $roundid]);
            $transaction->allow_commit();

            return $DB->get_record('local_w3t_round', ['id' => $roundid], '*', MUST_EXIST);
        } finally {
            $lock->release();
        }
    }

    /**
     * Put every team of a generated room result into the Moodle group of its assigned topic.
     *
     * Finalization only covers teams that picked a topic. Teams without a pick get their topic at room
     * generation, so this brings them into the same "<round> - <topic>" group. A team member who sits in
     * another topic group of the same round, for example after rooms were regenerated, is moved out of it.
     * Anyone else in those groups (an organiser added by hand, say) is left alone.
     *
     * @param int $resultid Room result id.
     * @param bool $notify Send the usual assignment message to members who were newly added.
     * @return array ['added' => int, 'removed' => int] counts of membership changes.
     */
    public static function sync_room_topic_groups(int $resultid, bool $notify = true): array {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/group/lib.php');
        require_once($CFG->libdir . '/messagelib.php');

        $result = $DB->get_record('local_w3t_room_result', ['id' => $resultid], '*', MUST_EXIST);
        $round = $DB->get_record('local_w3t_round', ['id' => $result->roundid], '*', MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $round->courseid], '*', MUST_EXIST);

        $topics = $DB->get_records('local_w3t_topic', ['roundid' => $round->id]);
        $placements = $DB->get_records('local_w3t_room_group', ['resultid' => $resultid], 'id ASC');
        $members = self::get_partner_group_members_for_groups(array_map(fn($p) => (int)$p->pgroupid, $placements));

        $groupsbytopic = [];
        $wanted = [];
        $users = [];
        foreach ($placements as $placement) {
            $topicid = (int)$placement->topicid;
            if (!isset($topics[$topicid])) {
                continue;
            }
            if (!isset($groupsbytopic[$topicid])) {
                $groupsbytopic[$topicid] = self::ensure_moodle_topic_group($course, $round, $topics[$topicid]);
            }
            foreach ($members[(int)$placement->pgroupid] ?? [] as $userid => $user) {
                $wanted[$userid] = $topicid;
                $users[$userid] = $user;
            }
        }

        $added = 0;
        $removed = 0;
        foreach ($DB->get_records('local_w3t_fgroup', ['roundid' => $round->id]) as $fgroup) {
            $topicid = (int)$fgroup->topicid;
            foreach ($DB->get_fieldset_select('groups_members', 'userid', 'groupid = ?', [$fgroup->moodlegroupid]) as $userid) {
                $userid = (int)$userid;
                if (isset($wanted[$userid]) && $wanted[$userid] !== $topicid) {
                    groups_remove_member((int)$fgroup->moodlegroupid, $userid);
                    $removed++;
                }
            }
        }

        foreach ($wanted as $userid => $topicid) {
            $group = $groupsbytopic[$topicid];
            if ($DB->record_exists('groups_members', ['groupid' => $group->id, 'userid' => $userid])) {
                continue;
            }
            groups_add_member($group, $userid);
            $added++;
            if ($notify) {
                self::notify_final_assignment($users[$userid], $round, $topics[$topicid]);
            }
        }

        if ($added || $removed) {
            self::log_event('room_topic_groups_synced', null, (int)$round->courseid, [
                'roundid' => (int)$round->id,
                'resultid' => $resultid,
                'added' => $added,
                'removed' => $removed,
            ]);
        }
        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * Return all topics with used and remaining group slots.
     *
     * @param int $roundid Round id.
     * @return array
     */
    public static function topics_with_capacity(int $roundid): array {
        global $DB;

        $topics = $DB->get_records('local_w3t_topic', ['roundid' => $roundid], 'sortorder ASC, id ASC');
        foreach ($topics as $topic) {
            $topic->usedslots = self::count_topic_choices($roundid, (int)$topic->id);
            $topic->slotsleft = max(0, (int)$topic->slotlimit - (int)$topic->usedslots);
        }
        return $topics;
    }

    /**
     * Whether a round is currently selectable.
     *
     * @param stdClass $round Round record.
     * @return bool
     */
    public static function is_round_open(stdClass $round): bool {
        $now = time();
        return $round->status === self::STATUS_OPEN && (int)$round->opentime <= $now && (int)$round->closetime > $now;
    }

    /**
     * Return selected topic for a user in a finalized/current round.
     *
     * @param int $roundid Round id.
     * @param int $userid User id.
     * @return stdClass|null
     */
    public static function get_user_choice_topic(int $roundid, int $userid): ?stdClass {
        global $DB;

        $round = $DB->get_record('local_w3t_round', ['id' => $roundid], '*', MUST_EXIST);
        $pgroup = self::get_partner_group_for_user((int)$round->partnersetid, $userid);
        if (!$pgroup) {
            return null;
        }
        $choice = $DB->get_record('local_w3t_choice', ['roundid' => $roundid, 'pgroupid' => $pgroup->id]);
        return $choice ? $DB->get_record('local_w3t_topic', ['id' => $choice->topicid]) : null;
    }

    /**
     * Get a user's partner group in a set.
     *
     * @param int $partnersetid Partner set id.
     * @param int $userid User id.
     * @return stdClass|null
     */
    public static function get_partner_group_for_user(int $partnersetid, int $userid): ?stdClass {
        global $DB;

        $sql = "SELECT pg.*
                  FROM {local_w3t_pgroup} pg
                  JOIN {local_w3t_pmember} pm ON pm.pgroupid = pg.id
                 WHERE pg.partnersetid = :partnersetid
                   AND pm.userid = :userid";
        return $DB->get_record_sql($sql, ['partnersetid' => $partnersetid, 'userid' => $userid]) ?: null;
    }

    /**
     * Get members for a partner group.
     *
     * @param int $pgroupid Partner group id.
     * @return array
     */
    public static function get_partner_group_members(int $pgroupid): array {
        global $DB;

        $sql = "SELECT u.*
                  FROM {user} u
                  JOIN {local_w3t_pmember} pm ON pm.userid = u.id
                 WHERE pm.pgroupid = :pgroupid
                   AND u.deleted = 0
              ORDER BY u.lastname, u.firstname, u.id";
        return $DB->get_records_sql($sql, ['pgroupid' => $pgroupid]);
    }

    /**
     * Get members for several partner groups in one query.
     *
     * @param array $pgroupids Partner group ids.
     * @return array Members keyed by partner group id.
     */
    public static function get_partner_group_members_for_groups(array $pgroupids): array {
        global $DB;

        if (!$pgroupids) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal(array_map('intval', array_values($pgroupids)), SQL_PARAMS_NAMED);
        $sql = "SELECT pm.id AS pmemberid, pm.pgroupid, u.*
                  FROM {user} u
                  JOIN {local_w3t_pmember} pm ON pm.userid = u.id
                 WHERE pm.pgroupid {$insql}
                   AND u.deleted = 0
              ORDER BY u.lastname, u.firstname, u.id";

        $members = [];
        foreach ($DB->get_records_sql($sql, $params) as $record) {
            $pgroupid = (int)$record->pgroupid;
            unset($record->pmemberid, $record->pgroupid);
            $record->id = (int)$record->id;
            $members[$pgroupid][$record->id] = $record;
        }
        return $members;
    }

    /**
     * Ensure a user is not already assigned inside a partner set.
     *
     * @param stdClass $partnerset Partner set.
     * @param int $userid User id.
     */
    private static function ensure_user_available_for_partner_set(stdClass $partnerset, int $userid): void {
        global $DB;

        $sql = "SELECT pm.id
                  FROM {local_w3t_pmember} pm
                  JOIN {local_w3t_pgroup} pg ON pg.id = pm.pgroupid
                 WHERE pg.partnersetid = :partnersetid
                   AND pm.userid = :userid";
        if ($DB->record_exists_sql($sql, ['partnersetid' => $partnerset->id, 'userid' => $userid])) {
            throw new moodle_exception('error_partner_duplicate_user', 'local_web3talents');
        }
    }

    /**
     * Count topic choices, optionally excluding a partner group.
     *
     * @param int $roundid Round id.
     * @param int $topicid Topic id.
     * @param int|null $excludepgroupid Partner group id to exclude.
     * @return int
     */
    private static function count_topic_choices(int $roundid, int $topicid, ?int $excludepgroupid = null): int {
        global $DB;

        $select = 'roundid = :roundid AND topicid = :topicid';
        $params = ['roundid' => $roundid, 'topicid' => $topicid];
        if ($excludepgroupid !== null) {
            $select .= ' AND pgroupid <> :excludepgroupid';
            $params['excludepgroupid'] = $excludepgroupid;
        }
        return $DB->count_records_select('local_w3t_choice', $select, $params);
    }

    /**
     * Get grouped partner groups for partner sets.
     *
     * @param array $partnersetids Partner set ids.
     * @return array
     */
    private static function get_partner_groups_for_sets(array $partnersetids): array {
        global $DB;

        if (!$partnersetids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($partnersetids, SQL_PARAMS_NAMED);
        $records = $DB->get_records_select('local_w3t_pgroup', "partnersetid {$insql}", $params, 'partnersetid, sortorder, id');
        $groups = [];
        foreach ($records as $record) {
            $record->members = self::get_partner_group_members((int)$record->id);
            $groups[(int)$record->partnersetid][] = $record;
        }
        return $groups;
    }

    /**
     * Get grouped topics for rounds.
     *
     * @param array $roundids Round ids.
     * @return array
     */
    private static function get_topics_for_rounds(array $roundids): array {
        global $DB;

        if (!$roundids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($roundids, SQL_PARAMS_NAMED);
        $records = $DB->get_records_select('local_w3t_topic', "roundid {$insql}", $params, 'roundid, sortorder, id');
        $topics = [];
        foreach ($records as $record) {
            $record->usedslots = self::count_topic_choices((int)$record->roundid, (int)$record->id);
            $record->slotsleft = max(0, (int)$record->slotlimit - (int)$record->usedslots);
            $topics[(int)$record->roundid][] = $record;
        }
        return $topics;
    }

    /**
     * Ensure generated Moodle group exists for a topic.
     *
     * @param stdClass $course Course record.
     * @param stdClass $round Round record.
     * @param stdClass $topic Topic record.
     * @return stdClass
     */
    private static function ensure_moodle_topic_group(stdClass $course, stdClass $round, stdClass $topic): stdClass {
        global $DB;

        $existing = $DB->get_record('local_w3t_fgroup', ['roundid' => $round->id, 'topicid' => $topic->id]);
        if ($existing) {
            return $DB->get_record('groups', ['id' => $existing->moodlegroupid], '*', MUST_EXIST);
        }

        $idnumber = 'w3t_round_' . $round->id . '_topic_' . $topic->id;
        $group = $DB->get_record('groups', ['courseid' => $course->id, 'idnumber' => $idnumber]);
        if (!$group) {
            // Course sections can each have a 255-character title, while a Moodle group name permits 254.
            $groupname = $round->name . ' - ' . $topic->name;
            if (\core_text::strlen($groupname) > 254) {
                $prefix = '#' . $round->id . '.' . $topic->sortorder . ' ';
                $groupname = $prefix . \core_text::substr($topic->name, 0, 254 - strlen($prefix));
            }
            $groupid = groups_create_group((object)[
                'courseid' => $course->id,
                'name' => $groupname,
                'idnumber' => $idnumber,
                'description' => 'Generated by Web3 Talents topic selection finalization.',
                'descriptionformat' => FORMAT_HTML,
            ]);
            $group = $DB->get_record('groups', ['id' => $groupid], '*', MUST_EXIST);
        }

        $DB->insert_record('local_w3t_fgroup', [
            'roundid' => $round->id,
            'topicid' => $topic->id,
            'moodlegroupid' => $group->id,
            'timecreated' => time(),
        ]);
        return $group;
    }

    /**
     * Return selected student members for a topic.
     *
     * @param int $roundid Round id.
     * @param int $topicid Topic id.
     * @return array
     */
    private static function get_selected_members_for_topic(int $roundid, int $topicid): array {
        global $DB;

        $sql = "SELECT DISTINCT u.*
                  FROM {user} u
                  JOIN {local_w3t_pmember} pm ON pm.userid = u.id
                  JOIN {local_w3t_choice} c ON c.pgroupid = pm.pgroupid
                 WHERE c.roundid = :roundid
                   AND c.topicid = :topicid
                   AND u.deleted = 0
              ORDER BY u.lastname, u.firstname, u.id";
        return $DB->get_records_sql($sql, ['roundid' => $roundid, 'topicid' => $topicid]);
    }

    /**
     * Send a Moodle direct message for final assignment.
     *
     * @param stdClass $user User.
     * @param stdClass $round Round.
     * @param stdClass $topic Topic.
     */
    private static function notify_final_assignment(stdClass $user, stdClass $round, stdClass $topic): void {
        global $DB;

        $admin = get_admin();
        $user = $DB->get_record('user', ['id' => $user->id], '*', MUST_EXIST);
        $message = get_string('topic_assignment_message', 'local_web3talents', (object)[
            'round' => $round->name,
            'topic' => $topic->name,
        ]);
        message_post_message($admin, $user, $message, FORMAT_PLAIN);
        self::log_event('topic_assignment_notified', $user->id, (int)$round->courseid, [
            'roundid' => $round->id,
            'topicid' => $topic->id,
        ]);
    }

    /**
     * Store operational log event.
     *
     * @param string $eventtype Event type.
     * @param int|null $userid User id.
     * @param int|null $courseid Course id.
     * @param array $metadata Metadata.
     */
    private static function log_event(string $eventtype, ?int $userid, ?int $courseid, array $metadata = []): void {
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
