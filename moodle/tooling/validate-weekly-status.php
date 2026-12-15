<?php
// Isolated admin checklist status tests. No Moodle config, live users, database or email.
namespace local_web3talents\local {
    class topic_round_service {
        public const STATUS_DRAFT = 'draft';
        public const STATUS_OPEN = 'open';
        public const STATUS_FINALIZED = 'finalized';
        public const STATUS_CANCELLED = 'cancelled';
    }
}
namespace {
define('MOODLE_INTERNAL', true);
require(__DIR__ . '/../plugins/local_web3talents/classes/local/weekly_status_service.php');
use local_web3talents\local\weekly_status_service as s;

function check($ok, $label) {
    if (!$ok) { throw new \RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
function states(array $statuses): array {
    return array_map(static fn($status) => $status['state'] . '/' . $status['tone'], $statuses);
}
$now = 1_800_000_000;
$round = static fn(string $status, int $open, int $close) => (object)['id' => 7, 'partnersetid' => 3,
    'status' => $status, 'opentime' => $open, 'closetime' => $close];

check(states(s::describe(['round' => null], $now)) === ['poll' => 'notstarted/todo',
    'rooms' => 'waitingpoll/idle', 'ratings' => 'waitingrooms/idle'], 'No poll asks the admin to start one');

$open = s::describe(['round' => $round('open', $now - 60, $now + 3600), 'groups' => 8, 'chosen' => 3], $now);
check(states($open)['poll'] === 'open/active' && $open['poll']['detailkey'] === 'status_detail_votes_closes'
    && $open['poll']['detaila']->done === 3 && $open['poll']['detaila']->total === 8
    && $open['poll']['detaila']->time === $now + 3600, 'Open poll shows votes and closing time');
check(states($open)['rooms'] === 'waitingpoll/idle', 'Rooms wait while the poll is open');

$scheduled = s::describe(['round' => $round('open', $now + 60, $now + 3600)], $now);
check(states($scheduled)['poll'] === 'scheduled/idle' && $scheduled['poll']['detaila'] === $now + 60,
    'Future poll is scheduled with its opening time');
check(states(s::describe(['round' => $round('open', $now - 7200, $now - 1)], $now))['poll'] === 'closing/active',
    'Closed but unfinalized poll is closing');
check(states(s::describe(['round' => $round('draft', $now, $now + 1)], $now))['poll'] === 'draft/todo',
    'Draft poll needs the admin');

$finalized = ['round' => $round('finalized', $now - 7200, $now - 3600), 'groups' => 8, 'chosen' => 8];
check(states(s::describe($finalized, $now)) === ['poll' => 'done/done', 'rooms' => 'todo/todo',
    'ratings' => 'waitingrooms/idle'], 'Finalized poll without rooms asks for rooms');

$rooms = $finalized + ['rooms' => 4, 'mentoredrooms' => 3, 'students' => 20, 'graded' => 0];
$status = s::describe($rooms, $now);
check(states($status)['rooms'] === 'mentorsmissing/todo' && $status['rooms']['detaila']->missing === 1,
    'Rooms without a mentor are flagged');
check(states($status)['ratings'] === 'notstarted/idle' && $status['ratings']['detaila']->done === 0
    && $status['ratings']['detaila']->total === 20, 'Ratings start at 0/Y');

$status = s::describe(['mentoredrooms' => 4, 'graded' => 12] + $rooms, $now);
check(states($status)['rooms'] === 'done/done' && $status['rooms']['detaila'] === 4, 'All mentored rooms are done');
check(states($status)['ratings'] === 'inprogress/active' && $status['ratings']['detaila']->done === 12,
    'Partial ratings are in progress with X/Y');

$status = s::describe(['mentoredrooms' => 4, 'graded' => 25] + $rooms, $now);
check(states($status)['ratings'] === 'done/done' && $status['ratings']['detaila']->done === 20,
    'Complete ratings are done and never exceed the total');
check(states(s::describe(['students' => 0, 'graded' => 0] + $rooms, $now))['ratings'] === 'notstarted/idle',
    'Empty rooms never count as fully rated');
}
