<?php
/** Add missing 2026–27 calendar sessions, preserving existing records and responses. No mail. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
use local_web3talents\local\participation_service as participation;
$CFG->noemailever = true; $CFG->nosmsever = true;
\core\session\manager::set_user(get_admin());
$course = participation::get_configured_course();
if ((int)$course->id !== 2 || $CFG->wwwroot !== 'https://moodle.web3-talents.com') {
    throw new RuntimeException('Unexpected target course/site');
}
$topics = [
 ['Digital Trust & Decentralization', '2026-12-02', '2026-12-09'],
 ['Cryptography: Hashing, Keys & Signatures', '2026-12-16', '2026-12-23'],
 ['Wallets, Peer-to-Peer Networks & Propagation', '2027-01-13', '2027-01-20'],
 ['Bitcoin: Data Structure & Transactions', '2027-01-27', '2027-02-03'],
 ['Proof-of-Work, Proof-of-Stake & the Blockchain Trilemma', '2027-02-10', '2027-02-17'],
 ['Ethereum: The World Computer', '2027-02-24', '2027-03-03'],
 ['Smart Contracts, Gas, Token Standards & Oracles', '2027-03-10', '2027-03-17'],
 ['Tokenomics', '2027-03-24', '2027-03-31'],
 ['Stablecoins, Real World Assets & DeFi Intro', '2027-04-07', '2027-04-14'],
 ['Taxation in Crypto', '2027-04-21', '2027-04-28'],
];
$lock = \core\lock\lock_config::get_lock_factory('local_web3talents')->get_lock('complete-cohort-sessions-2', 10);
if (!$lock) { throw new RuntimeException('Calendar update already running'); }
try {
    $existing = $DB->get_records('local_w3t_session', ['courseid' => 2], 'id ASC');
    $responses = $DB->get_records('local_w3t_mavail', [], 'id ASC');
    $plan = [];
    foreach ($topics as $i => [$topic, $lecture, $presentation]) {
        foreach (['Lecture' => $lecture, 'Presentations' => $presentation] as $kind => $date) {
            $local = new DateTimeImmutable($date . ' 18:00:00', new DateTimeZone('Europe/Berlin'));
            if ($local->format('N') !== '3') { throw new RuntimeException('Calendar must be Wednesdays'); }
            $name = 'Topic ' . ($i + 1) . ': ' . $topic . ' — ' . $kind;
            $matches = array_filter($existing, fn($s) => (int)$s->sessiondate === $local->getTimestamp());
            if (count($matches) > 1) { throw new RuntimeException('Ambiguous duplicate date'); }
            $match = $matches ? reset($matches) : null;
            if ($match && (!str_starts_with($match->name, 'Topic ' . ($i + 1) . ':') || !str_ends_with($match->name, $kind))) {
                throw new RuntimeException('Date conflict; requires review');
            }
            if (!$match && $DB->record_exists('local_w3t_session', ['courseid' => 2, 'name' => $name])) {
                throw new RuntimeException('Named session exists at another time');
            }
            $plan[] = ['name' => $name, 'timestamp' => $local->getTimestamp(), 'local' => $local->format('Y-m-d H:i T'),
                'existingid' => $match ? (int)$match->id : null,
                'notes' => $kind === 'Lecture'
                    ? 'Lecture and Q&A. Mentor attendance is optional but recommended. Presentation grades are recorded the following week.'
                    : 'Mentors grade assigned-room presentations from 0 to 6 (half-point scores allowed; follow the Mentor Guide rubric) and add feedback. Assign mentors after topic selection is finalized and rooms are generated.'];
        }
    }
    echo json_encode(['calendar' => $plan, 'missing' => count(array_filter($plan, fn($p) => !$p['existingid'])),
        'existing_responses' => count($responses), 'apply' => in_array('--apply', $argv, true)], JSON_PRETTY_PRINT) . PHP_EOL;
    if (!in_array('--apply', $argv, true)) { exit; }
    $dir = $CFG->dataroot . '/web3talents-private/calendar-repair-' . gmdate('Ymd-His');
    if (!mkdir($dir, 0700, true)) { throw new RuntimeException('Backup directory failed'); }
    file_put_contents($dir . '/before.json', json_encode(['sessions' => $existing, 'responses' => $responses], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    chmod($dir . '/before.json', 0600);
    $tx = $DB->start_delegated_transaction();
    $created = [];
    foreach ($plan as $entry) {
        if ($entry['existingid']) { continue; }
        $created[] = participation::create_session(2, $entry['name'], $entry['timestamp'], $entry['notes'], (int)$USER->id)->id;
    }
    foreach ($existing as $id => $before) {
        if ($before != $DB->get_record('local_w3t_session', ['id' => $id])) { throw new RuntimeException('Existing session changed'); }
    }
    if ($responses != $DB->get_records('local_w3t_mavail', [], 'id ASC')) { throw new RuntimeException('Responses changed; abort'); }
    $tx->allow_commit();
    file_put_contents($dir . '/created.json', json_encode($created)); chmod($dir . '/created.json', 0600);
    echo json_encode(['created' => count($created), 'total_sessions' => $DB->count_records('local_w3t_session', ['courseid' => 2]),
        'existing_sessions_and_responses_unchanged' => true, 'emails_sent' => 0]) . PHP_EOL;
} finally { $lock->release(); }
