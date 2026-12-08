<?php
/** Rename the course shortcut and matching guide text without changing access or records. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
[$options, $unknown] = cli_get_params(['apply' => false, 'courseid' => 0], []);
$course = \local_web3talents\local\participation_service::get_configured_course();
if ($unknown || (int)$options['courseid'] !== (int)$course->id) { cli_error('Specify --courseid=N [--apply].'); }
$CFG->noemailever = true;
\core\session\manager::set_user(get_admin());
$cm = $DB->get_record('course_modules', ['course' => $course->id, 'idnumber' => 'w3t-mentor-tool-grading'], '*', MUST_EXIST);
$url = $DB->get_record('url', ['id' => $cm->instance, 'course' => $course->id], '*', MUST_EXIST);
if ($url->externalurl !== $CFG->wwwroot . '/local/web3talents/mentor_grading.php'
        || !in_array($url->name, ['Grading and feedback', 'Grading and attendance'], true)) {
    cli_error('Unexpected shortcut; no changes.');
}
$pages = array_filter($DB->get_records('page', ['course' => $course->id]),
    fn($p) => str_contains($p->content, 'Grading and feedback'));
echo json_encode(['shortcut' => (int)$cm->id, 'label' => 'Grading and attendance', 'guide_pages' => array_keys($pages)]) . PHP_EOL;
if (!$options['apply']) { exit; }
$dir = make_writable_directory($CFG->dataroot . '/web3talents-private/mentor-labels');
$backup = $dir . '/' . time() . '-' . bin2hex(random_bytes(4)) . '.json';
if (file_put_contents($backup, json_encode(['url' => $url, 'pages' => $pages], JSON_THROW_ON_ERROR), LOCK_EX) === false) {
    cli_error('Backup failed.');
}
chmod($backup, 0600);
$tx = $DB->start_delegated_transaction();
try {
    $DB->set_field('url', 'name', 'Grading and attendance', ['id' => $url->id]);
    foreach ($pages as $page) {
        $content = str_replace(['Grading and feedback', 'Use <strong>Attendance</strong> for attendance;'],
            ['Grading and attendance', 'Record attendance on the same page;'], $page->content);
        $DB->update_record('page', (object)['id' => $page->id, 'content' => $content, 'timemodified' => time()]);
    }
    if ($cm != $DB->get_record('course_modules', ['id' => $cm->id])) { throw new RuntimeException('Access changed'); }
    $tx->allow_commit();
} catch (Throwable $e) { $tx->rollback($e); }
rebuild_course_cache($course->id, true);
echo "Renamed; access unchanged; no emails sent. Backup: $backup\n";
