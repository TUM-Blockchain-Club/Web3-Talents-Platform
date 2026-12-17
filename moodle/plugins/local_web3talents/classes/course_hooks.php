<?php
namespace local_web3talents;

defined('MOODLE_INTERNAL') || die();

/**
 * Open the course on the current topic: the index starts closed, the current (highlighted) topic
 * is the only one expanded, and the user's own choices are preserved for the rest of the session.
 */
final class course_hooks {
    public static function initialise_index(\core\hook\output\before_http_headers $hook): void {
        global $CFG, $PAGE, $SESSION;
        if (strpos($PAGE->pagetype, 'course-view-') !== 0 || !isloggedin() || isguestuser() ||
                $PAGE->user_is_editing()) {
            return;
        }
        require_once($CFG->dirroot . '/local/web3talents/lib.php');
        $course = local_web3talents_get_configured_course();
        if (!$course || (int)$PAGE->course->id !== (int)$course->id || !can_access_course($course)) {
            return;
        }
        $key = 'web3talents_index_started_' . $course->id;
        if (!empty($SESSION->$key)) {
            return;
        }
        $modinfo = get_fast_modinfo($course);
        $sections = array_values($modinfo->get_section_info_all());
        $ids = array_map(static fn($section) => (int)$section->id, $sections);
        $current = self::current_section_number($course, $sections);
        $keepopen = self::topic_selection_section_numbers($modinfo);
        $collapsed = [];
        foreach ($sections as $section) {
            // The general section, the current topic and Topic Selection stay open; everything else starts closed.
            $number = (int)$section->section;
            if ($number !== 0 && $number !== $current && !in_array($number, $keepopen, true)) {
                $collapsed[] = (int)$section->id;
            }
        }
        // Moodle's API keeps the other preference and invalidates the index-state cache.
        $format = course_get_format($course);
        $format->set_sections_preference('indexcollapsed', $ids);
        $format->set_sections_preference('contentcollapsed', $collapsed);
        $SESSION->$key = true;
    }

    /**
     * Sections that hold the "Choose weekly topic" link, so students find it without opening the section.
     *
     * @param \course_modinfo $modinfo Course module info.
     * @return int[] Section numbers.
     */
    private static function topic_selection_section_numbers(\course_modinfo $modinfo): array {
        $numbers = [];
        foreach ($modinfo->get_cms() as $cm) {
            if ($cm->idnumber === 'w3t_choose_weekly_topic') {
                $numbers[] = (int)$cm->sectionnum;
            }
        }
        return $numbers;
    }

    /**
     * The topic the course is on now: the highlighted one, or the first topic when none is set.
     *
     * @param \stdClass $course Course record.
     * @param array $sections Section infos in course order.
     * @return int Section number.
     */
    private static function current_section_number(\stdClass $course, array $sections): int {
        $numbers = array_map(static fn($section) => (int)$section->section, $sections);
        $marker = (int)($course->marker ?? 0);
        if ($marker > 0 && in_array($marker, $numbers, true)) {
            return $marker;
        }
        return in_array(1, $numbers, true) ? 1 : 0;
    }
}
