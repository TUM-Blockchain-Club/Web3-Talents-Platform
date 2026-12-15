<?php
// In-memory fixtures only. No Moodle config, real users, network or email.
namespace {
define('MOODLE_INTERNAL', true);
require __DIR__ . '/../plugins/local_web3talents/classes/local/follow_up_service.php';
use local_web3talents\local\follow_up_service as followup;

function followupcheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
$students = [1 => (object)['id' => 1], 2 => (object)['id' => 2], 3 => (object)['id' => 3]];
$sessions = [];
foreach ([10, 11, 12, 13] as $i => $id) {
    $sessions[$id] = (object)['id' => $id, 'name' => 'Session ' . $id, 'sessiondate' => 1000 - $i];
}
$att = function (int $userid, int $sessionid, string $status): object {
    return (object)['userid' => $userid, 'sessionid' => $sessionid, 'status' => $status];
};
$rows = followup::absences($students, $sessions, [
    $att(1, 10, 'absent'), $att(1, 11, 'absent'), $att(1, 12, 'absent'), $att(1, 13, 'present'),
    $att(2, 10, 'absent'), $att(2, 11, 'absent'), $att(2, 12, 'excused'), $att(2, 13, 'late'),
    $att(3, 99, 'absent'), $att(99, 10, 'absent'),
]);
followupcheck(followup::ABSENCE_FLAG_THRESHOLD === 3, 'The agreed threshold is three unexcused absences');
followupcheck($rows[1]['flagged'] && count($rows[1]['unexcused']) === 3, 'Three unexcused absences flag a participant');
followupcheck(!$rows[2]['flagged'] && count($rows[2]['unexcused']) === 2 && count($rows[2]['excused']) === 1,
    'Excused and late sessions never count towards the flag');
followupcheck(!$rows[3]['flagged'] && !$rows[3]['unexcused'] && !isset($rows[99]),
    'Unknown sessions and people outside the roster are ignored');
followupcheck(array_keys($rows) === [1, 2, 3], 'Most unexcused absences are listed first');
followupcheck(array_keys($rows[1]['unexcused']) === [12, 11, 10], 'Missed sessions are listed in date order');
$none = followup::absences($students, $sessions, []);
followupcheck(!array_filter($none, static fn($row) => $row['flagged'] || $row['unexcused']),
    'Sessions without records are never treated as absences');
$source = file_get_contents(__DIR__ . '/../plugins/local_web3talents/classes/local/follow_up_service.php')
    . file_get_contents(__DIR__ . '/../plugins/local_web3talents/follow_up.php');
followupcheck(!preg_match('/->\s*(unenrol_user|update_user_enrol|delete_records|update_record|insert_record|set_field)\b|\b(email_to_user|message_send)\s*\(/', $source),
    'Follow-up only reads: it never removes, changes or messages a participant');
echo 'In-memory validation complete; no data changed.' . PHP_EOL;
}
