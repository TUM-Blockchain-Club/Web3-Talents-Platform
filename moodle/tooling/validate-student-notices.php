<?php
// In-memory fixtures only. No Moodle config, real users, network or email.
namespace {
define('MOODLE_INTERNAL', true);
define('DAYSECS', 86400);
require __DIR__ . '/../plugins/local_web3talents/classes/local/follow_up_service.php';
require __DIR__ . '/../plugins/local_web3talents/classes/local/student_notices.php';
use local_web3talents\local\student_notices as notices;

function noticecheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
$now = 1_000_000_000;
$s = fn(int $id, string $name, int $offsetdays) => (object)['id' => $id, 'name' => $name, 'sessiondate' => $now + $offsetdays * DAYSECS];
$sessions = [
    1 => $s(1, 'Lecture 1', -15),
    2 => $s(2, 'Lecture 2', -1),
    3 => $s(3, 'Presentations Topic 2', 6),
    4 => $s(4, 'Lecture 3', 9),
];
$types = fn(array $n) => array_column($n, 'type');

$n = notices::build($sessions, [], false, $now);
noticecheck($types($n) === ['upcoming', 'rate'], 'Next session and an unrated lecture are shown, absence rule is off by default');
noticecheck($n[0]['name'] === 'Presentations Topic 2', 'The nearest session in the next 7 days is announced');
noticecheck($n[1]['name'] === 'Lecture 2' && $n[1]['count'] === 1, 'Only lectures inside the 14-day rating window are offered');
noticecheck($types(notices::build($sessions, [2], false, $now)) === ['upcoming'], 'A rated lecture is not offered again');
noticecheck($types(notices::build([1 => $sessions[1], 4 => $sessions[4]], [], false, $now)) === [],
    'Nothing is shown when no session is close and nothing can be rated');
$on = notices::build([], [], true, $now);
noticecheck($types($on) === ['absencerule'] && $on[0]['threshold'] === 3, 'The absence rule shows only when switched on');
noticecheck(notices::build([5 => $s(5, 'Lecture now', 0)], [], false, $now)[0]['type'] === 'rate',
    'A lecture that starts now can be rated and is not announced as upcoming');

$round = fn(string $status, int $open, int $close) => (object)['status' => $status, 'opentime' => $now + $open * 3600, 'closetime' => $now + $close * 3600];
$t = notices::topic_round($round('open', -1, 47), true, null, $now);
noticecheck($t['type'] === 'topicround' && $t['closetime'] === $now + 47 * 3600 && $t['chosen'] === null,
    'An open topic round is announced to a team that has not chosen yet');
noticecheck(notices::topic_round($round('open', -1, 47), true, 'Topic 3 Subtopic 2', $now)['chosen'] === 'Topic 3 Subtopic 2',
    'A team that already chose sees its choice and can still change it');
noticecheck(notices::topic_round($round('open', -1, 47), false, null, $now) === null, 'Participants without a team see no topic notice');
noticecheck(notices::topic_round($round('finalized', -48, -1), true, null, $now) === null, 'A finalized round is not announced');
noticecheck(notices::topic_round($round('open', -48, -1), true, null, $now) === null, 'A round past its closing time is not announced');
noticecheck(notices::topic_round(null, true, null, $now) === null, 'No round, no notice');
}
