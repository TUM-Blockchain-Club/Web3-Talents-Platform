<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Web3 Talents dashboard shortcut block.
 *
 * @package    block_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Dashboard shortcuts for Web3 Talents roles.
 */
class block_web3talents extends block_base {
    /**
     * Initialise the block.
     */
    public function init(): void {
        $this->title = get_string('pluginname', 'block_web3talents');
    }

    /**
     * Allow this block on the Moodle dashboard.
     *
     * @return array
     */
    public function applicable_formats(): array {
        return ['my' => true];
    }

    /**
     * Keep one Web3 Talents block per dashboard.
     *
     * @return bool
     */
    public function instance_allow_multiple(): bool {
        return false;
    }

    /**
     * Render role-aware Web3 Talents shortcuts.
     *
     * @return stdClass|null
     */
    public function get_content(): ?stdClass {
        global $CFG;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';

        if (!isloggedin() || isguestuser()) {
            return $this->content;
        }

        $lib = $CFG->dirroot . '/local/web3talents/lib.php';
        if (!file_exists($lib)) {
            return $this->content;
        }
        require_once($lib);

        $notices = $this->notices_html();
        $links = $this->shortcut_links();
        if (!$links) {
            $this->content->text = $notices;
            return $this->content;
        }

        $items = [];
        foreach ($links as $link) {
            $items[] = html_writer::tag(
                'li',
                html_writer::link($link['url'], $link['label'], ['class' => $link['primary'] ? 'fw-bold' : ''])
            );
        }

        $this->content->text = $notices . html_writer::tag('ul', implode('', $items), ['class' => 'list-unstyled mb-0']);
        return $this->content;
    }

    /**
     * Notices for participants: next session, a lecture to rate, the absence rule (if switched on).
     *
     * Read-only. Any error here only hides the notices; the shortcuts below still render.
     *
     * @return string HTML, empty when there is nothing to show.
     */
    private function notices_html(): string {
        global $USER;

        try {
            $course = local_web3talents_get_configured_course();
            if (!$course || !class_exists(\local_web3talents\local\student_notices::class)) {
                return '';
            }
            $coursecontext = context_course::instance($course->id);
            if (!has_capability('local/web3talents:viewstudentrooms', $coursecontext)
                    || !\local_web3talents\local\speaker_rating_service::is_student($course, (int)$USER->id)) {
                return '';
            }
            $sessions = \local_web3talents\local\participation_service::get_sessions((int)$course->id);
            $rateable = \local_web3talents\local\speaker_rating_service::get_rateable_lectures((int)$course->id);
            $rated = array_keys(\local_web3talents\local\speaker_rating_service::get_user_ratings(
                (int)$USER->id, array_keys($rateable)));
            $notices = \local_web3talents\local\student_notices::build($sessions, $rated,
                (bool)get_config('local_web3talents', \local_web3talents\local\student_notices::ABSENCE_RULE_SETTING), time());
            $topicnotice = $this->topic_round_notice($course);
            if ($topicnotice) {
                array_unshift($notices, $topicnotice);
            }
        } catch (\Throwable $e) {
            debugging('Web3 Talents notices skipped: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return '';
        }

        $html = '';
        foreach ($notices as $notice) {
            if ($notice['type'] === 'topicround') {
                $date = s(\local_web3talents\local\display_date::datetime($notice['closetime']));
                $text = $notice['chosen'] !== null
                    ? get_string('notice_topic_chosen', 'block_web3talents', (object)['topic' => s($notice['chosen']), 'date' => $date])
                    : get_string('notice_topic_open', 'block_web3talents', $date);
                $text .= ' ' . html_writer::link(new moodle_url('/local/web3talents/choose_topic.php'),
                    get_string($notice['chosen'] !== null ? 'notice_topic_change_link' : 'notice_topic_link', 'block_web3talents'),
                    ['class' => 'fw-bold']);
            } else if ($notice['type'] === 'upcoming') {
                $text = get_string('notice_upcoming', 'block_web3talents', (object)[
                    'name' => s($notice['name']),
                    'date' => s(\local_web3talents\local\display_date::datetime($notice['sessiondate'])),
                ]);
            } else if ($notice['type'] === 'rate') {
                $text = get_string('notice_rate', 'block_web3talents', s($notice['name'])) . ' '
                    . html_writer::link(new moodle_url('/local/web3talents/rate_lecture.php'),
                        get_string('notice_rate_link', 'block_web3talents'), ['class' => 'fw-bold']);
            } else if ($notice['type'] === 'absencerule') {
                $text = get_string('notice_absence_rule', 'block_web3talents', $notice['threshold']);
            } else {
                continue;
            }
            $html .= html_writer::div($text, 'alert alert-info py-2 px-3 mb-2 small', ['role' => 'status']);
        }
        return $html ? html_writer::div($html, 'block-web3talents-notices mb-3') : '';
    }

    /**
     * Notice for the participant's team while a topic round is open.
     *
     * @param stdClass $course Configured course.
     * @return array|null
     */
    private function topic_round_notice(stdClass $course): ?array {
        global $USER;

        $service = \local_web3talents\local\topic_round_service::class;
        if (!class_exists($service)) {
            return null;
        }
        $round = $service::get_current_round((int)$course->id);
        if (!$round) {
            return null;
        }
        $hasteam = (bool)$service::get_partner_group_for_user((int)$round->partnersetid, (int)$USER->id);
        $topic = $hasteam ? $service::get_user_choice_topic((int)$round->id, (int)$USER->id) : null;
        return \local_web3talents\local\student_notices::topic_round($round, $hasteam,
            $topic ? (string)$topic->name : null, time());
    }

    /**
     * Build shortcuts for the current user's permissions.
     *
     * @return array
     */
    private function shortcut_links(): array {
        global $USER;
        $systemcontext = context_system::instance();
        $course = local_web3talents_get_configured_course();
        $coursecontext = $course ? context_course::instance($course->id) : null;
        $links = [];

        if (has_capability('local/web3talents:manage', $systemcontext)) {
            $links[] = [
                'url' => new moodle_url('/local/web3talents/index.php'),
                'label' => get_string('block_open_dashboard', 'block_web3talents'),
                'primary' => true,
            ];
            // Only explicitly participating admins also need their own student shortcuts.
            if (!$coursecontext || !is_siteadmin() || !in_array((int)$USER->id,
                    \local_web3talents\local\participant_setup_service::participant_admin_ids($course->id), true)
                    || !is_enrolled($coursecontext, $USER, '', true)
                    || !in_array('student', array_column(get_user_roles($coursecontext, $USER->id, false), 'shortname'), true)) {
                return $links;
            }
        } else if ($coursecontext && has_capability('local/web3talents:viewmentorrooms', $coursecontext)) {
            $links[] = [
                'url' => new moodle_url('/local/web3talents/mentor_rooms.php'),
                'label' => get_string('block_mentor_rooms', 'block_web3talents'),
                'primary' => true,
            ];
            $links[] = [
                'url' => new moodle_url('/local/web3talents/participation.php'),
                'label' => get_string('block_participation', 'block_web3talents'),
                'primary' => false,
            ];
            $links[] = [
                'url' => new moodle_url('/local/web3talents/mentor_availability.php'),
                'label' => get_string('block_mentor_availability', 'block_web3talents'),
                'primary' => false,
            ];
            $links[] = [
                'url' => new moodle_url('/local/web3talents/mentor_grading.php'),
                'label' => get_string('block_mentor_grading', 'block_web3talents'),
                'primary' => false,
            ];
        }

        if ($coursecontext && has_capability('local/web3talents:viewstudentrooms', $coursecontext)) {
            $links[] = [
                'url' => new moodle_url('/local/web3talents/my_team.php'),
                'label' => 'My team',
                'primary' => true,
            ];
            $links[] = [
                'url' => new moodle_url('/local/web3talents/choose_topic.php'),
                'label' => get_string('block_choose_topic', 'block_web3talents'),
                'primary' => true,
            ];
            $links[] = [
                'url' => new moodle_url('/local/web3talents/my_room.php'),
                'label' => get_string('block_my_room', 'block_web3talents'),
                'primary' => false,
            ];
            $links[] = [
                'url' => new moodle_url('/local/web3talents/rate_lecture.php'),
                'label' => get_string('speaker_rating_title', 'local_web3talents'),
                'primary' => false,
            ];
        }

        return $links;
    }
}
