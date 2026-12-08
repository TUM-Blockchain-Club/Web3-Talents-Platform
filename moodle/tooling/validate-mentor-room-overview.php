<?php
/** Render the actual read-only overview in isolated CI; never production. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
function mentor_check(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
$tx = $DB->start_delegated_transaction();
$rollback = new RuntimeException('Intentional fixture rollback');
try {
    require(__DIR__ . '/mentor-room-test-fixture.php');
    $DB->set_field('user', 'firstname', '<b>Mentor & One</b>', ['id' => $mentor1]);
    $first = $DB->get_record('user', ['id' => $mentor1], '*', MUST_EXIST);
    $second = $DB->get_record('user', ['id' => $mentor2], '*', MUST_EXIST);
    $DB->insert_record('local_w3t_room', ['resultid' => $resultid, 'roomname' => 'Uncovered fixture room']);
    $before = $DB->get_records('local_w3t_room_mentor', ['resultid' => $resultid], 'id');
    $studentmode = in_array('--student', $argv, true);
    $actor = $studentmode ? $student1 : (in_array('--admin', $argv, true) ? $admin : $mentor1);
    \core\session\manager::set_user($DB->get_record('user', ['id' => $actor], '*', MUST_EXIST));
    $_SERVER['REQUEST_METHOD'] = 'GET'; $_GET = [];
    $denied = false;
    ob_start();
    try { require($CFG->dirroot . '/local/web3talents/mentor_rooms.php'); }
    catch (required_capability_exception $e) { $denied = true; }
    finally { $html = ob_get_clean(); }
    if ($studentmode) {
        mentor_check($denied && !str_contains($html, 'Scope room'), 'Students cannot access the mentor overview');
    } else {
        mentor_check(!$denied, 'Mentor/admin can open the read-only overview');
        mentor_check(str_contains($html, s('Scope room 0 — ' . fullname($first)))
            && str_contains($html, s('Scope room 1 — ' . fullname($second))),
            'Each room heading displays its own assigned mentor');
        mentor_check(!str_contains($html, '<b>Mentor & One</b>') && !str_contains($html, $first->email)
            && !str_contains($html, $second->email), 'Names are escaped and private mentor emails are not exposed');
        mentor_check(str_contains($html, 'Uncovered fixture room — Mentor not assigned yet'),
            'Unassigned room shows an explicit pending label');
        mentor_check(!str_contains($html, 'value="autoassignmentors"') && !str_contains($html, 'name="grade['),
            'Overview remains read-only');
    }
    mentor_check($before == $DB->get_records('local_w3t_room_mentor', ['resultid' => $resultid], 'id'),
        'Viewing the page does not alter mentor assignments');
} finally {
    try { $tx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
echo "Fixtures rolled back; no emails sent.\n";
