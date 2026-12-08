<?php
/** Check dashboard-only navigation trimming against real Moodle in isolated CI. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
function navigation_check(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
\core\session\manager::set_user(get_admin());
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [];
if (in_array('--settings', $argv, true)) {
    require_once($CFG->libdir . '/adminlib.php');
    admin_externalpage_setup('local_web3talents');
    $PAGE->set_context(context_system::instance());
    $PAGE->set_url(new moodle_url('/admin/settings.php', ['section' => 'local_web3talents_settings']));
    navigation_check($PAGE->secondarynav->children->count() > 1,
        'Other administration pages retain their full navigation');
} else {
    ob_start();
    try { require($CFG->dirroot . '/local/web3talents/index.php'); }
    finally { $html = ob_get_clean(); }
    navigation_check($PAGE->secondarynav->children->count() === 1 && (bool)$PAGE->secondarynav->get('modules'),
        'Dashboard has exactly one top tab: Plugins');
    $plugins = $PAGE->secondarynav->get('modules');
    navigation_check($plugins->action instanceof moodle_url
        && str_contains($plugins->action->out(false), '/admin/search.php#linkmodules'),
        'Plugins retains its working settings destination');
    navigation_check(str_contains($html, '/local/web3talents/add_participant.php')
        && str_contains($html, '/local/web3talents/room_assignments.php'),
        'Dashboard cohort tools still render');
}
$root = $PAGE->settingsnav->find('root', navigation_node::TYPE_SITE_ADMIN);
navigation_check($root && $root->get('users') && $root->get('courses') && $root->get('server'),
    'Underlying Users, Courses and Server settings remain accessible');
echo "No participant data changed; no emails sent.\n";
