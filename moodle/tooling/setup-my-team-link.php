<?php
/** Adds navigation only; never generates or activates participant teams. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/course/modlib.php');
$CFG->noemailever = true;
\core\session\manager::set_user(get_admin());
$course = \local_web3talents\local\participation_service::get_configured_course();
$before = [$DB->count_records('local_w3t_pset'), $DB->count_records('local_w3t_pgroup'), $DB->count_records('local_w3t_pmember')];
$existing = $DB->get_record('course_modules', ['course' => $course->id, 'idnumber' => 'w3t-my-team']);
echo json_encode(['courseid' => $course->id, 'existing_link' => $existing ? $existing->id : null, 'team_counts' => $before]) . PHP_EOL;
if (!in_array('--apply', $argv, true)) { exit; }
if (!$existing) {
    $module = add_moduleinfo((object)['modulename' => 'url',
        'module' => $DB->get_field('modules', 'id', ['name' => 'url'], MUST_EXIST),
        'section' => 0, 'name' => 'My team', 'cmidnumber' => 'w3t-my-team',
        'externalurl' => $CFG->wwwroot . '/local/web3talents/my_team.php',
        'visible' => 1, 'visibleoncoursepage' => 1, 'completion' => 0, 'groupmode' => 0, 'groupingid' => 0,
        'intro' => '<p>See your teammates here once teams are published, even before topic selection opens.</p>',
        'introformat' => FORMAT_HTML, 'showdescription' => 1, 'display' => 0, 'parameters' => []], $course);
    $overview = $DB->get_record('course_sections', ['course' => $course->id, 'section' => 0], '*', MUST_EXIST);
    foreach (explode(',', $overview->sequence) as $cmid) {
        $cm = $DB->get_record('course_modules', ['id' => $cmid]);
        if ($cm && (int)$cmid !== (int)$module->coursemodule && $cm->idnumber !== 'w3t-mentor-tools') {
            \core_courseformat\formatactions::cm($course)->move_before((int)$module->coursemodule, (int)$cmid);
            break;
        }
    }
}
rebuild_course_cache($course->id, true);
$after = [$DB->count_records('local_w3t_pset'), $DB->count_records('local_w3t_pgroup'), $DB->count_records('local_w3t_pmember')];
if ($before !== $after) { throw new RuntimeException('Unexpected team record changes'); }
echo 'My team navigation ready. Team records unchanged; no emails sent.' . PHP_EOL;
