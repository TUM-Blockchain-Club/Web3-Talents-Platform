<?php
/** Read-only checks of all-student setup reporting; never change accounts or send mail. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if (in_array('--candidate', $argv, true)) { require('/tmp/participant_setup_service.php'); }
use local_web3talents\local\participant_setup_service as setup;
use local_web3talents\local\applicant_service as applicants;
$CFG->noemailever = true;
$CFG->nosmsever = true;
function setup_check(bool $ok, string $label): void { if (!$ok) { throw new RuntimeException($label); } }
foreach ([
    [null, 0, true, true, false], [null, 123, true, true, false],
    [null, 123, false, true, true], [null, 123, false, false, false],
    [applicants::STATUS_ACCOUNT_CREATED, 123, false, true, false],
    [applicants::STATUS_ACCOUNT_ACTIVATED, 123, false, true, true],
    ['rejected', 123, false, true, false],
] as [$app, $first, $forced, $confirmed, $expected]) {
    setup_check(setup::is_activated($app, $first, $forced, $confirmed) === $expected, 'Activation classification differs');
}
$rows = setup::rows();
$counts = setup::overview($rows);
setup_check($counts['total'] === $counts['activated'] + $counts['pending'], 'Counts do not reconcile');
setup_check(count($rows) === count(array_unique(array_column($rows, 'userid'))), 'Duplicate user');
$course = \local_web3talents\local\participation_service::get_configured_course();
$context = context_course::instance($course->id);
$expected = [];
foreach (get_enrolled_users($context) as $user) {
    if (!$user->suspended && !is_siteadmin($user) && is_enrolled($context, $user, '', true)
        && user_has_role_assignment($user->id, $DB->get_field('role', 'id', ['shortname'=>'student']), $context->id)
        && !has_capability('local/web3talents:viewmentorrooms', $context, $user->id)
        && !has_capability('local/web3talents:manage', $context, $user->id)) { $expected[] = (int)$user->id; }
}
$actual = array_map('intval', array_keys($rows)); sort($actual); sort($expected);
setup_check($actual === $expected, 'Roster differs from independently checked active students');
foreach (applicants::account_setup_rows() as $app) {
    setup_check(isset($rows[$app->userid]), 'Applicant missing');
    setup_check(($rows[$app->userid]->status === 'activated') === ($app->status === applicants::STATUS_ACCOUNT_ACTIVATED), 'Existing applicant classification changed');
}
$manual = array_filter($rows, fn($r) => $r->source === 'manual');
if (!in_array('--candidate', $argv, true)) {
    \core\session\manager::set_user(get_admin());
    $PAGE->set_context(context_system::instance());
    $PAGE->set_url(new moodle_url('/local/web3talents/index.php'));
    $OUTPUT = $PAGE->get_renderer('core');
    $data = (new \local_web3talents\output\dashboard())->export_for_template($OUTPUT);
    setup_check($data['setuptotal'] === $counts['total'], 'Dashboard total differs');
    foreach ($data['setupcards'] as $index=>$card) {
        $key = $index === 0 ? 'activated' : 'pending';
        setup_check($card['count'] === $counts[$key] && str_contains($card['url'], 'participant_setup.php'), 'Dashboard card differs');
    }
    $html = $OUTPUT->render_from_template('local_web3talents/dashboard', $data);
    setup_check(str_contains($html, 'including manually added participants'), 'Updated scope description missing');
}
echo json_encode(['passed'=>true, 'counts'=>$counts, 'manual'=>setup::overview($manual), 'writes'=>0, 'emails'=>0], JSON_PRETTY_PRINT).PHP_EOL;
