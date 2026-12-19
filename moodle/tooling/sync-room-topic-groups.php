<?php
/**
 * Backfill: add teams whose topic was assigned at room generation to their round's Moodle topic group.
 *
 * Dry run by default. --apply changes group memberships. --notify also sends newly added members the
 * usual "Your Web3 Talents team has been assigned to ..." message; without it no messages are sent.
 */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
use local_web3talents\local\room_assignment_service as rooms;
use local_web3talents\local\topic_round_service as topics;

$apply = in_array('--apply', $argv, true);
$notify = in_array('--notify', $argv, true);
\core\session\manager::set_user(get_admin());
$course = \local_web3talents\local\participation_service::get_configured_course();
$rounds = $DB->get_records('local_w3t_round', ['courseid' => $course->id, 'status' => topics::STATUS_FINALIZED], 'closetime ASC, id ASC');

$tx = $DB->start_delegated_transaction();
$report = [];
foreach ($rounds as $round) {
    $result = rooms::get_latest_result((int)$round->id);
    if (!$result) {
        continue;
    }
    $report[] = ['round' => $round->name, 'resultid' => (int)$result->id]
        + topics::sync_room_topic_groups((int)$result->id, $apply && $notify);
}
echo json_encode(['courseid' => (int)$course->id, 'apply' => $apply, 'notify' => $apply && $notify, 'rounds' => $report],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;

if ($apply) {
    $tx->allow_commit();
    echo 'Topic groups updated.' . PHP_EOL;
} else {
    $dryrun = new RuntimeException('Dry run');
    try { $tx->rollback($dryrun); } catch (RuntimeException $e) { if ($e !== $dryrun) { throw $e; } }
    echo 'Dry run: nothing changed. Re-run with --apply (and --notify to message newly added members).' . PHP_EOL;
}
