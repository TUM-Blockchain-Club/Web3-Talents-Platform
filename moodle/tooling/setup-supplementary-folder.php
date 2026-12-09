<?php
/** Provision one shared upload folder; never edit existing notes, worksheets or files. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/folder/lib.php');

use local_web3talents\local\participation_service;

[$options, $unknown] = cli_get_params(['apply' => false, 'courseid' => 0], []);
$course = participation_service::get_configured_course();
if ($unknown || !$options['courseid'] || (int)$options['courseid'] !== (int)$course->id) {
    cli_error('Specify the configured --courseid=N [--apply].');
}
$CFG->noemailever = true;
$CFG->nosmsever = true;
\core\session\manager::set_user(get_admin());
$section = $DB->get_record('course_sections', ['course' => $course->id, 'name' => 'Supplementary resources'], '*', MUST_EXIST);
if (!$section->visible || !empty($section->availability)) {
    cli_error('The supplementary section itself is restricted; review before proceeding.');
}
$idnumber = 'w3t-supplementary-materials';
$name = 'Supplementary materials';
$moduleid = $DB->get_field('modules', 'id', ['name' => 'folder', 'visible' => 1], MUST_EXIST);
$roleid = $DB->get_field('role', 'id', ['shortname' => 'web3tmentor'], MUST_EXIST);
$cap = 'mod/folder:managefiles';
$cm = $DB->get_record('course_modules', ['course' => $course->id, 'idnumber' => $idnumber]);
if ($cm && ($cm->module != $moduleid || $cm->section != $section->id || !$cm->visible || $cm->deletioninprogress)) {
    cli_error('Existing activity has a different type, location or visibility.');
}
if (!$cm && $DB->record_exists('folder', ['course' => $course->id, 'name' => $name])) {
    cli_error('A folder with the same name already exists; review before creating another.');
}
$mentors = participation_service::get_mentors($course);
$students = array_diff_key(participation_service::get_students($course), $mentors);
$verify = static function (int $cmid) use ($course, $mentors, $students, $cap): void {
    $context = context_module::instance($cmid);
    $counts = ['mentors_can_edit' => 0, 'students_read_only' => 0];
    foreach ([$mentors, $students] as $index => $users) {
        foreach ($users as $user) {
            if ($user->suspended || is_siteadmin($user->id)) {
                continue;
            }
            if (!get_fast_modinfo($course, $user->id)->get_cm($cmid)->uservisible
                    || !has_capability('mod/folder:view', $context, $user->id)
                    || has_capability($cap, $context, $user->id) !== ($index === 0)) {
                throw new RuntimeException('Unexpected effective folder permission; check enrolments and role overrides.');
            }
            $counts[$index === 0 ? 'mentors_can_edit' : 'students_read_only']++;
        }
    }
    $url = new moodle_url('/mod/folder/view.php', ['id' => $cmid]);
    echo json_encode($counts + ['folder' => $url->out(false)], JSON_UNESCAPED_SLASHES) . PHP_EOL;
};
echo "Course {$course->id}, section {$section->id}: " . ($cm ? "existing folder {$cm->id}" : 'new folder') . "; module-only mentor permission.\n";
if (!$options['apply']) {
    if ($cm) {
        $verify((int)$cm->id);
    }
    exit;
}
$tx = $DB->start_delegated_transaction();
try {
    if (!$cm) {
        $activity = add_moduleinfo((object)['modulename' => 'folder', 'module' => $moduleid,
            'section' => $section->section, 'cmidnumber' => $idnumber, 'name' => $name,
            'intro' => '<p>Optional files shared by course mentors. Open a file to download it.</p>',
            'introformat' => FORMAT_HTML, 'files' => 0, 'display' => FOLDER_DISPLAY_PAGE,
            'forcedownload' => 1, 'showexpanded' => 1, 'showdownloadfolder' => 1,
            'visible' => 1, 'visibleoncoursepage' => 1, 'completion' => 0,
            'groupmode' => 0, 'groupingid' => 0], $course);
        $cmid = (int)$activity->coursemodule;
    } else {
        $cmid = (int)$cm->id;
    }
    $context = context_module::instance($cmid);
    $override = $DB->get_record('role_capabilities', ['roleid' => $roleid, 'contextid' => $context->id, 'capability' => $cap]);
    if ($override && (int)$override->permission !== CAP_ALLOW) {
        throw new RuntimeException('Conflicting folder override; review it before proceeding.');
    }
    if (!$override) {
        assign_capability($cap, CAP_ALLOW, $roleid, $context->id);
    }
    $verify($cmid);
    $tx->allow_commit();
} catch (Throwable $e) {
    $tx->rollback($e);
}
