<?php
/** Align course links with the retired participation-score UI. No messages are sent. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
$CFG->noemailever = true;
\core\session\manager::set_user(get_admin());
$course = \local_web3talents\local\participation_service::get_configured_course();
$changes = [];
foreach ($DB->get_records('url', ['course' => $course->id]) as $record) {
    if (parse_url($record->externalurl, PHP_URL_PATH) === '/local/web3talents/participation.php') {
        $changes[] = ['table' => 'url', 'old' => $record, 'new' => (object)['id' => $record->id,
            'name' => 'Attendance', 'intro' => '<p>Record attendance for students in your assigned room. Use Grading and attendance for presentation scores.</p>']];
    }
}
foreach ($DB->get_records('page', ['course' => $course->id]) as $record) {
    if (str_contains($record->content, 'Attendance and participation')) {
        $changes[] = ['table' => 'page', 'old' => $record, 'new' => (object)['id' => $record->id,
            'content' => str_replace('Attendance and participation', 'Attendance', $record->content)]];
    }
}
echo 'Course link/instruction changes: ' . count($changes) . PHP_EOL;
if (!in_array('--apply', $argv, true)) { exit; }
$backup = make_writable_directory($CFG->dataroot . '/web3talents-private/attendance-labels');
file_put_contents($backup . '/before-' . time() . '.json', json_encode($changes, JSON_PRETTY_PRINT));
$tx = $DB->start_delegated_transaction();
foreach ($changes as $change) { $DB->update_record($change['table'], $change['new']); }
$tx->allow_commit();
rebuild_course_cache($course->id, true);
echo 'Attendance labels updated; no emails sent.' . PHP_EOL;
