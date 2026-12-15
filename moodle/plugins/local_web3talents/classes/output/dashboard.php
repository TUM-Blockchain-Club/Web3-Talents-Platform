<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_web3talents\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;

/**
 * Task-oriented landing page for Web3 Talents administrators.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard implements renderable, templatable {
    /**
     * Build a link without changing the destination's permissions or workflow.
     *
     * @param string $path Moodle-relative path.
     * @param string $label Language string key.
     * @param string $description Optional explanatory string key.
     * @param array $params URL parameters.
     * @return array
     */
    private function link(string $path, string $label, string $description = '', array $params = []): array {
        return [
            'url' => (new \moodle_url($path, $params))->out(false),
            'label' => get_string($label, 'local_web3talents'),
            'description' => $description ? get_string($description, 'local_web3talents') : '',
        ];
    }

    /**
     * Turn a weekly status into template data: a coloured badge with a word, plus optional detail.
     *
     * @param array|null $status Entry from weekly_status_service::describe().
     * @return array|null
     */
    private function badge(?array $status): ?array {
        if (!$status) {
            return null;
        }
        $classes = [
            \local_web3talents\local\weekly_status_service::TONE_DONE => 'text-bg-success',
            \local_web3talents\local\weekly_status_service::TONE_ACTIVE => 'text-bg-primary',
            \local_web3talents\local\weekly_status_service::TONE_TODO => 'text-bg-warning',
            \local_web3talents\local\weekly_status_service::TONE_IDLE => 'text-bg-light border',
        ];
        $format = static fn(int $time): string => userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
        $a = $status['detaila'];
        if (is_int($a) && $status['detailkey'] === 'status_detail_opens') {
            $a = $format($a);
        } else if (is_object($a) && isset($a->time)) {
            $a = clone $a;
            $a->time = $format((int)$a->time);
        }
        return [
            'tone' => $status['tone'],
            'classes' => $classes[$status['tone']],
            'label' => get_string('status_' . $status['state'], 'local_web3talents'),
            'detail' => $status['detailkey'] ? get_string($status['detailkey'], 'local_web3talents', $a) : '',
        ];
    }

    /**
     * Export real configuration and task links; step numbers are guidance, not progress.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;

        $enabled = (bool)get_config('local_web3talents', 'enabled');
        $shortname = get_config('local_web3talents', 'fundamentals_course_shortname') ?: 'Blockchain Fundamentals 1';
        $course = $DB->get_record('course', ['shortname' => $shortname], 'id, fullname, shortname, category');

        $weeklylinks = [
            $this->link('/local/web3talents/topic_rounds.php', 'create_topic_poll'),
            $this->link('/local/web3talents/room_assignments.php', 'dashboard_rooms_title'),
        ];
        $canstarthost = \local_web3talents\local\zoom_host_service::authorised()
            && \local_web3talents\local\zoom_host_service::enabled();
        if ($canstarthost) {
            $weeklylinks[] = $this->link('/local/web3talents/zoom_host.php', 'zoom_host');
        }
        $statuses = $course ? \local_web3talents\local\weekly_status_service::describe(
            \local_web3talents\local\weekly_status_service::facts((int)$course->id), time()) : [];
        foreach ($weeklylinks as $index => &$link) {
            $link['step'] = $index + 1;
            $link['status'] = $this->badge($statuses[['poll', 'rooms'][$index] ?? ''] ?? null);
        }
        unset($link);

        $setuplinks = [
            $this->link('/local/web3talents/add_participant.php', 'direct_add_participant', 'direct_intro'),
            $this->link('/local/web3talents/applicants.php', 'applicants', 'dashboard_applicants_help'),
        ];
        $advancedlinks = [
            $this->link('/local/web3talents/course_state.php', 'dashboard_check_data', 'dashboard_check_data_help'),
            $this->link('/admin/settings.php', 'settings', 'dashboard_settings_help',
                ['section' => 'local_web3talents_settings']),
            $this->link('/admin/tool/task/scheduledtasks.php', 'dashboard_scheduled_tasks', 'dashboard_tasks_help'),
        ];
        if ($course) {
            $setuplinks[] = $this->link('/user/index.php', 'dashboard_course_participants',
                'dashboard_participants_help', ['id' => $course->id]);
            $setuplinks[] = $this->link('/course/edit.php', 'dashboard_course_settings',
                'dashboard_course_settings_help', ['id' => $course->id]);
            $advancedlinks[] = $this->link('/group/index.php', 'review_groups',
                'dashboard_groups_help', ['id' => $course->id]);
            $advancedlinks[] = $this->link('/course/management.php', 'dashboard_manage_course_category',
                'dashboard_category_help', ['categoryid' => $course->category]);
        }

        $setup = $course ? \local_web3talents\local\participant_setup_service::overview() : null;
        $setupcards = [];
        if ($setup) {
            foreach (['activated', 'pending'] as $key) {
                $setupcards[] = $this->link('/local/web3talents/participant_setup.php', 'setup_' . $key,
                    '', ['status' => $key]) + ['count' => $setup[$key]];
            }
        }

        // The flag only marks people for the team; it never changes enrolment.
        $flaggedcount = null;
        if ($course && has_capability('local/web3talents:manage', \context_course::instance($course->id))) {
            $flaggedcount = count(\local_web3talents\local\follow_up_service::flagged_user_ids($course));
        }

        return [
            'enabled' => $enabled,
            'adminguideurl' => (new \moodle_url('/local/web3talents/admin_guide.php'))->out(false),
            'canstarthost' => $canstarthost,
            'zoomhosturl' => (new \moodle_url('/local/web3talents/zoom_host.php'))->out(false),
            'setupcards' => $setupcards,
            'addparticipanturl' => (new \moodle_url('/local/web3talents/add_participant.php'))->out(false),
            'manageparticipantsurl' => (new \moodle_url('/local/web3talents/participant_setup.php'))->out(false),
            'progressurl' => (new \moodle_url('/local/web3talents/participant_progress.php'))->out(false),
            'ratingsstatus' => $this->badge($statuses['ratings'] ?? null),
            'followupurl' => (new \moodle_url('/local/web3talents/follow_up.php'))->out(false),
            'hasflagged' => (bool)$flaggedcount,
            'flaggedcount' => (int)$flaggedcount,
            'speakerratingsurl' => (new \moodle_url('/local/web3talents/speaker_ratings.php'))->out(false),
            'setuptotal' => $setup['total'] ?? 0,
            'status' => get_string($enabled ? 'dashboard_status_enabled' : 'dashboard_status_disabled', 'local_web3talents'),
            'coursefound' => (bool)$course,
            'coursename' => $course ? format_string($course->fullname) : '',
            'courseurl' => $course ? (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false) : '',
            'settingsurl' => (new \moodle_url('/admin/settings.php', ['section' => 'local_web3talents_settings']))->out(false),
            'coursenotfound' => get_string('dashboard_course_not_found', 'local_web3talents', $shortname),
            'buddygroupsurl' => (new \moodle_url('/local/web3talents/buddy_groups.php'))->out(false),
            'weeklylinks' => $weeklylinks,
            'setuplinks' => $setuplinks,
            'mentorlinks' => [
                $this->link('/local/web3talents/mentor_availability.php', 'mentor_availability', 'dashboard_availability_help'),
                $this->link('/local/web3talents/mentor_grading.php', 'mentor_grading', 'dashboard_grading_help'),
            ],
            'advancedlinks' => $advancedlinks,
            'viewlinks' => [
                $this->link('/local/web3talents/choose_topic.php', 'choose_weekly_topic'),
                $this->link('/local/web3talents/my_room.php', 'my_room_assignment'),
                $this->link('/local/web3talents/mentor_rooms.php', 'mentor_room_assignments'),
            ],
        ];
    }
}
