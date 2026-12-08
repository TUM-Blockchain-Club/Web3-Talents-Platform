<?php
/** Remove the duplicate mentor shortcut, not the attendance tool or its records. Dry-run by default. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
[$options, $unknown] = cli_get_params(['apply' => false, 'courseid' => 0], []);
$course = \local_web3talents\local\participation_service::get_configured_course();
if ($unknown || (int)$options['courseid'] !== (int)$course->id) {
    cli_error('Specify the configured --courseid=N [--apply].');
}
$CFG->noemailever = true;
$CFG->nosmsever = true;
\core\session\manager::set_user(get_admin());
$cm = $DB->get_record('course_modules', ['course' => $course->id, 'idnumber' => 'w3t-mentor-tool-attendance']);
if (!$cm) { echo "Attendance shortcut already removed; no changes.\n"; exit; }
$urlmodule = (int)$DB->get_field('modules', 'id', ['name' => 'url'], MUST_EXIST);
$url = $DB->get_record('url', ['id' => $cm->instance, 'course' => $course->id], '*', MUST_EXIST);
$gradingcm = $DB->get_record('course_modules', ['course' => $course->id,
    'idnumber' => 'w3t-mentor-tool-grading'], '*', MUST_EXIST);
$grading = $DB->get_record('url', ['id' => $gradingcm->instance, 'course' => $course->id], '*', MUST_EXIST);
$parent = $DB->get_record('course_modules', ['course' => $course->id, 'idnumber' => 'w3t-mentor-tools'], '*', MUST_EXIST);
$section = $DB->get_record('course_sections', ['id' => $cm->section, 'course' => $course->id,
    'component' => 'mod_subsection', 'itemid' => $parent->instance], '*', MUST_EXIST);
if ((int)$cm->module !== $urlmodule || (int)$gradingcm->module !== $urlmodule
        || $gradingcm->section !== $cm->section || $cm->availability !== $parent->availability
        || $gradingcm->availability !== $parent->availability || (int)$cm->completion !== 0
        || $url->externalurl !== $CFG->wwwroot . '/local/web3talents/participation.php'
        || $grading->externalurl !== $CFG->wwwroot . '/local/web3talents/mentor_grading.php') {
    cli_error('Unexpected mentor shortcut configuration; no changes.');
}
echo json_encode(['courseid' => (int)$course->id, 'remove_shortcut_cmid' => (int)$cm->id,
    'retain_grading_cmid' => (int)$gradingcm->id, 'attendance_records_deleted' => 0, 'emails' => 0]) . PHP_EOL;
if (!$options['apply']) { exit; }
$backupdir = make_writable_directory($CFG->dataroot . '/web3talents-private/retired-mentor-shortcuts');
$backup = $backupdir . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json';
if (file_put_contents($backup, json_encode(['cm' => $cm, 'url' => $url, 'section' => $section,
        'grading' => $grading, 'gradingcm' => $gradingcm], JSON_THROW_ON_ERROR), LOCK_EX) === false) {
    cli_error('Backup failed.');
}
chmod($backup, 0600);
$attendance = $DB->get_records('local_w3t_attendance', [], 'id');
$grades = $DB->get_records('local_w3t_room_grade', [], 'id');
$tx = $DB->start_delegated_transaction();
try {
    course_delete_module((int)$cm->id, false);
    $DB->update_record('url', (object)['id' => $grading->id,
        'intro' => '<p>Record attendance, grade presentations and leave feedback for your assigned rooms.</p>',
        'introformat' => FORMAT_HTML, 'timemodified' => time()]);
    if ($DB->record_exists('course_modules', ['id' => $cm->id])
            || $attendance != $DB->get_records('local_w3t_attendance', [], 'id')
            || $grades != $DB->get_records('local_w3t_room_grade', [], 'id')
            || $gradingcm != $DB->get_record('course_modules', ['id' => $gradingcm->id])) {
        throw new RuntimeException('Unexpected change; rolling back.');
    }
    $tx->allow_commit();
} catch (Throwable $e) { $tx->rollback($e); }
rebuild_course_cache($course->id, true);
echo json_encode(['removed_shortcut' => (int)$cm->id, 'backup' => $backup,
    'attendance_and_grades_unchanged' => true, 'emails' => 0]) . PHP_EOL;
