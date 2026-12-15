<?php
// This file is part of Moodle - http://moodle.org/

namespace local_web3talents;

defined('MOODLE_INTERNAL') || die();

/** Capability-aware navigation for everyday cohort administration. */
final class navigation_hooks {
    private static function management_pages(): array {
        return [
            'index.php', 'applicants.php', 'application_import.php', 'application_review.php',
            'course_state.php', 'buddy_groups.php', 'topic_rounds.php', 'room_assignments.php', 'participation.php',
            'mentor_availability.php', 'mentor_grading.php', 'mentor_rooms.php',
            'add_participant.php', 'participant_setup.php', 'participant_progress.php', 'follow_up.php', 'speaker_ratings.php',
            'team_drafts.php', 'zoom_attendance.php', 'zoom_attendance_settings.php', 'zoom_host.php',
        ];
    }

    private static function is_management_page(): bool {
        global $PAGE;
        foreach (self::management_pages() as $page) {
            if ($PAGE->url->compare(new \moodle_url('/local/web3talents/' . $page), URL_MATCH_BASE)) {
                return true;
            }
        }
        return false;
    }

    /** Keep the technical admin tabs collapsed across the cohort workspace, not Moodle settings. */
    public static function simplify_admin_tabs(\core\hook\output\before_http_headers $hook): void {
        global $CFG, $PAGE;

        if (!isloggedin() || isguestuser() || !self::is_management_page()) {
            return;
        }
        require_once($CFG->dirroot . '/local/web3talents/lib.php');
        if (!has_capability('local/web3talents:manage', local_web3talents_admin_context())) {
            return;
        }
        // Some admin tools use a course context. Give admins the same compact navigation there.
        // Normal course pages and users without management capability are unaffected.
        $secondarynav = $PAGE->secondarynav;
        if (!$secondarynav->get('modules')) {
            $secondarynav->add(get_string('plugins', 'admin'),
                new \moodle_url('/admin/search.php', [], 'linkmodules'),
                \navigation_node::TYPE_SETTING, null, 'modules')->make_active();
        }
        foreach (iterator_to_array($secondarynav->children) as $node) {
            if ($node->key !== 'modules') {
                $secondarynav->children->remove($node->key, $node->type);
            }
        }
    }

    public static function extend_primary(\core\hook\navigation\primary_extend $hook): void {
        global $CFG, $PAGE;

        if (!isloggedin() || isguestuser()) {
            return;
        }
        require_once($CFG->dirroot . '/local/web3talents/lib.php');
        if (!has_capability('local/web3talents:manage', local_web3talents_admin_context())) {
            return;
        }

        $navigation = $hook->get_primaryview();
        if ($settings = $navigation->get('siteadminnode')) {
            $settings->text = get_string('advanced_settings', 'local_web3talents');
            $settings->shorttext = $settings->text;
        }
        // Keep the personal Moodle dashboard available, but distinguish it from cohort management.
        if ($personal = $navigation->get('myhome')) {
            $personal->text = get_string('personal_dashboard', 'local_web3talents');
            $personal->shorttext = $personal->text;
        }
        if (!$navigation->get('local_web3talents_admin')) {
            $keys = $navigation->get_children_key_list();
            $navigation->add_node(\navigation_node::create(
                get_string('admin_dashboard', 'local_web3talents'),
                new \moodle_url('/local/web3talents/index.php'),
                \navigation_node::TYPE_CUSTOM,
                null,
                'local_web3talents_admin',
                new \pix_icon('i/dashboard', '')
            ), $keys[0] ?? null);
        }

        // These management screens otherwise highlight Moodle's technical settings tab.
        if (self::is_management_page()) {
            $PAGE->set_primary_active_tab('local_web3talents_admin');
        }
    }
}
