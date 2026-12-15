<?php
/** Adds the "Rate the lecture" course link only; never creates, changes or exports ratings. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/course/modlib.php');
$CFG->noemailever = true;
\core\session\manager::set_user(get_admin());
$course = \local_web3talents\local\participation_service::get_configured_course();
$before = $DB->count_records('local_w3t_speaker_rating');
$existing = $DB->get_record('course_modules', ['course' => $course->id, 'idnumber' => 'w3t-rate-lecture']);
echo json_encode(['courseid' => $course->id, 'existing_link' => $existing ? $existing->id : null, 'ratings' => $before]) . PHP_EOL;
if (!in_array('--apply', $argv, true)) { exit; }
if (!$existing) {
    add_moduleinfo((object)['modulename' => 'url',
        'module' => $DB->get_field('modules', 'id', ['name' => 'url'], MUST_EXIST),
        'section' => 0, 'name' => 'Rate the lecture', 'cmidnumber' => 'w3t-rate-lecture',
        'externalurl' => $CFG->wwwroot . '/local/web3talents/rate_lecture.php',
        'visible' => 1, 'visibleoncoursepage' => 1, 'completion' => 0, 'groupmode' => 0, 'groupingid' => 0,
        'intro' => '<p>After each lecture, rate the speaker from 1 to 5 stars. It takes under a minute; only the team sees it.</p>',
        'introformat' => FORMAT_HTML, 'showdescription' => 1, 'display' => 0, 'parameters' => []], $course);
}
rebuild_course_cache($course->id, true);
if ($DB->count_records('local_w3t_speaker_rating') !== $before) { throw new RuntimeException('Unexpected rating changes'); }
echo 'Rate the lecture link ready. Ratings unchanged; no emails sent.' . PHP_EOL;
