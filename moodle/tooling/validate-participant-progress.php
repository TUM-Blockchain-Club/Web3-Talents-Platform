<?php
/** Read-only tests: synthetic values, permission checks and admin HTML rendering. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
$CFG->noemailever = true;
use local_web3talents\local\participant_progress_service as progress;
function progresscheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
$rows = progress::summarise([1 => (object)['id' => 1], 2 => (object)['id' => 2]],
    [10 => (object)['id' => 10, 'name' => 'Presentations A'], 11 => (object)['id' => 11, 'name' => 'Presentations B'],
        12 => (object)['id' => 12, 'name' => 'Week 1 Lecture']],
    [(object)['userid' => 1, 'sessionid' => 12, 'grade' => 6], (object)['userid' => 1, 'sessionid' => 10, 'grade' => 0], (object)['userid' => 1, 'sessionid' => 11, 'grade' => 5.5],
     (object)['userid' => 2, 'sessionid' => 11, 'grade' => null], (object)['userid' => 1, 'sessionid' => 99, 'grade' => 6],
     (object)['userid' => 99, 'sessionid' => 10, 'grade' => 6]]);
progresscheck($rows[1]['average'] === 2.75 && count($rows[1]['grades']) === 2, 'Zero and half-point scores included; foreign sessions ignored');
progresscheck($rows[2]['average'] === null && !$rows[2]['grades'], 'Ungraded participants have no scores');
progresscheck(count($rows) === 2 && !isset($rows[1]['attendance']), 'Only roster members and scores are included');
$course = \local_web3talents\local\participation_service::get_configured_course();
$admin = get_admin(); \core\session\manager::set_user($admin);
$data = progress::load($course);
$expected = \local_web3talents\local\participation_service::get_mentor_sessions((int)$course->id);
progresscheck(array_keys($data['sessions']) === array_keys($expected), 'Only presentation sessions are available');
$denied = 0;
foreach (array_merge(\local_web3talents\local\participation_service::get_students($course),
        \local_web3talents\local\participation_service::get_mentors($course)) as $user) {
    if (has_capability('local/web3talents:manage', context_course::instance($course->id), $user->id)) { continue; }
    \core\session\manager::set_user($user);
    try { progress::load($course); throw new RuntimeException('Non-admin accessed report'); }
    catch (required_capability_exception $e) { $denied++; }
}
progresscheck($denied > 0, 'Non-admin student and mentor roster access denied (' . $denied . ')');
\core\session\manager::set_user($admin);
$_GET = []; $_SERVER['REQUEST_METHOD'] = 'GET';
ob_start(); require($CFG->dirroot . '/local/web3talents/participant_progress.php'); $html = ob_get_clean();
progresscheck(!str_contains($html, 'Review Zoom records') && str_contains($html, 'Scores recorded') && str_contains($html, 'Open grading'), 'Report offers presentation grades without attendance review');
echo 'Read-only validation complete; no grades, attendance, accounts or emails changed.' . PHP_EOL;
