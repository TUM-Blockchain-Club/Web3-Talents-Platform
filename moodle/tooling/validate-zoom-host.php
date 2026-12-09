<?php
// Synthetic-only checks. No network requests or real Zoom credentials are used.
define('CLI_SCRIPT', true);
require '/var/www/html/config.php';
require_once $CFG->dirroot . '/local/web3talents/lib.php';
if ($CFG->dbname !== 'reviewtest' || getenv('W3T_ZOOM_TEST') !== '1' || empty($CFG->noemailever)) {
    throw new RuntimeException('Requires isolated reviewtest database, disabled email, and W3T_ZOOM_TEST=1.');
}
use local_web3talents\local\zoom_client;
use local_web3talents\local\zoom_host_service as service;
require_once($CFG->dirroot . '/user/lib.php');
$transaction = $DB->start_delegated_transaction();
$rollback = new RuntimeException('Roll back synthetic host fixtures');
try {

function check(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . "\n";
}
function blocked(callable $fn, string $label, ?string $expected = null): void {
    try { $fn(); } catch (Throwable $e) {
        check($expected === null || ($e->errorcode ?? $e->getMessage()) === $expected, $label);
        return;
    }
    check(false, $label);
}
class fake_zoom extends zoom_client {
    public array $requests = [];
    public array $responses = [];
    protected function request(string $url, array $headers, ?string $body = null): array {
        $this->requests[] = ['url' => $url, 'body' => $body];
        $next = array_shift($this->responses);
        if ($next instanceof Throwable) { throw $next; }
        return $next;
    }
}
$config = ['account_id' => 'fixture-account', 'client_id' => 'fixture-client', 'client_secret' => 'fixture-secret',
    'meeting_id' => '12345678901', 'host_id' => 'fixture-host'];
$url = 'https://eu01web.zoom.us/s/12345678901?zak=fixture-not-a-real-token';
$meeting = ['id' => 12345678901, 'host_id' => 'fixture-host', 'start_url' => $url];
foreach ($config as $key => $value) { putenv('WEB3T_ZOOM_' . strtoupper($key) . '=' . $value); }
$fake = new fake_zoom($config);
$fake->responses = [['access_token' => 'fixture-access-token'], $meeting];
check($fake->start_url() === $url, 'Fresh token and start URL retrieved for pinned meeting/host');
check(count($fake->requests) === 2 && $fake->requests[0]['url'] === 'https://zoom.us/oauth/token' &&
    $fake->requests[1]['url'] === 'https://api.zoom.us/v2/meetings/12345678901', 'Only fixed Zoom endpoints used');
foreach ([
    'http://zoom.us/s/12345678901?zak=x', 'https://zoom.us.evil.test/s/12345678901?zak=x',
    'https://evilzoom.us/s/12345678901?zak=x', 'https://evil.test/s/12345678901?zak=x',
    'https://user@zoom.us/s/12345678901?zak=x', 'https://zoom.us:444/s/12345678901?zak=x',
    'https://zoom.us/j/12345678901?zak=x', 'https://zoom.us/s/99999999999?zak=x',
    'https://zoom.us/s/12345678901', 'https://zoom.us/s/12345678901?zak[]=x',
    "https://zoom.us/s/12345678901?zak=x\r\nLocation: https://evil.test", null,
] as $index => $badurl) {
    blocked(fn() => zoom_client::validate_start_url($badurl, $config['meeting_id']), 'Unsafe URL rejected ' . $index);
}
foreach (['host_id' => 'other-host', 'id' => 99999999999] as $key => $value) {
    $bad = $meeting;
    $bad[$key] = $value;
    $fake->responses = [['access_token' => 'fixture'], $bad];
    blocked(fn() => $fake->start_url(), 'Mismatched ' . $key . ' rejected', 'zoom_wronghost');
}
$fake->responses = [['access_token' => "fixture\r\ninjected"]];
blocked(fn() => $fake->start_url(), 'Malformed bearer token rejected', 'zoom_unavailable');

$course = \local_web3talents\local\participation_service::get_configured_course();
$users = [];
foreach (['manager', 'mentor', 'student', 'admin'] as $role) {
    $id = user_create_user((object)['username' => 'host-fixture-'.$role, 'firstname' => 'Host fixture',
        'lastname' => $role, 'email' => $role.'@example.invalid', 'confirmed' => 1, 'auth' => 'manual',
        'password' => 'not cached'], false, false);
    $users[$role] = $DB->get_record('user', ['id' => $id], '*', MUST_EXIST);
}
$organiser = $users['manager'];
$student = $users['student'];
$managerrole = $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
role_assign($managerrole, $organiser->id, context_system::instance()->id);
$teacherrole = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
role_assign($teacherrole, $users['mentor']->id, context_course::instance($course->id)->id);
// Reuse a complete private connection, not a combination of two credential sets.
\local_web3talents\local\zoom_attendance_config::save($config + ['enabled' => false]);
foreach ($config as $key => $value) { putenv('WEB3T_ZOOM_' . strtoupper($key)); }
check(service::configuration() == $config, 'Host launch can use private connection even when attendance sync is disabled');
putenv('WEB3T_ZOOM_CLIENT_ID=partial-override');
check(service::configuration()['client_secret'] === '', 'Partial environment override never borrows private secrets');
foreach ($config as $key => $value) { putenv('WEB3T_ZOOM_' . strtoupper($key) . '=' . $value); }
putenv('WEB3T_ZOOM_HOST_ENABLED');
set_config('zoom_host_enabled', 0, 'local_web3talents');
check(!service::enabled(), 'Host launch defaults to disabled independently of credentials');
set_config('zoom_host_enabled', 1, 'local_web3talents');
check(service::enabled(), 'Explicit host enable switch works');
\core\session\manager::set_user($organiser);
putenv('WEB3T_ZOOM_ORGANISER_IDS=' . $organiser->id);
blocked(fn() => service::launch($fake), 'Non-site-admin manager denied even with legacy allowlist', 'zoom_forbidden');
\core\session\manager::set_user($users['mentor']);
blocked(fn() => service::launch($fake), 'Mentor denied', 'zoom_forbidden');
\core\session\manager::set_user(get_admin());
check(service::authorised(), 'Primary site administrator allowed without allowlist');
$CFG->siteadmins .= ',' . $users['admin']->id;
\core\session\manager::set_user($users['admin']);
check(service::authorised(), 'Additional site administrator allowed without allowlist');
$USER->suspended = 1;
check(!service::authorised(), 'Suspended site administrator denied');
$USER->suspended = 0;
$USER->deleted = 1;
check(!service::authorised(), 'Deleted site administrator denied');
\core\session\manager::set_user(guest_user());
check(!service::authorised(), 'Guest denied');
\core\session\manager::set_user($student);
blocked(fn() => service::launch($fake), 'Student denied', 'zoom_forbidden');
$dashboard = new \local_web3talents\output\dashboard();
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/web3talents/index.php'));
$renderer = $PAGE->get_renderer('core');
$studentview = $dashboard->export_for_template($renderer);
check(!$studentview['canstarthost'] && count($studentview['weeklylinks']) === 2,
    'Dashboard omits the host step for students');
\core\session\manager::set_user(get_admin());
$view = $dashboard->export_for_template($renderer);
check($view['canstarthost'] && str_ends_with($view['zoomhosturl'], '/local/web3talents/zoom_host.php'),
    'Dashboard exposes only safe Moodle launcher to admins, not a host credential');
check(array_column($view['weeklylinks'], 'step') === [1, 2, 3]
    && $view['weeklylinks'][2]['url'] === $view['zoomhosturl']
    && $view['weeklylinks'][2]['description'] === '', 'Host launcher is step 3 without a description');
$html = $renderer->render_from_template('local_web3talents/dashboard', $view);
check(substr_count($html, $view['zoomhosturl']) === 1 && !str_contains($html, '?zak='),
    'Host action renders once without a Zoom token');
$dom = new DOMDocument();
@$dom->loadHTML($html);
$xpath = new DOMXPath($dom);
check($xpath->query('//header//a[contains(@href, "zoom_host.php")]')->length === 0
    && $xpath->query('//li[contains(@class, "w3t-admin-step")][3]//a[contains(@href, "zoom_host.php")]')->length === 1,
    'Host action renders in the third workflow card, not the header');
blocked(fn() => service::launch($fake), 'HTTP denied before upstream request', 'zoom_httpsrequired');
$CFG->wwwroot = 'https://fixture.invalid';
$CFG->cookiesecure = true;
$_SERVER['HTTPS'] = 'on';
putenv('WEB3T_ZOOM_HOST_ENABLED=0');
check(service::blocker() === 'zoom_disabled', 'Environment kill switch overrides database enable flag');
check(count($dashboard->export_for_template($renderer)['weeklylinks']) === 2,
    'Disabled host feature omits step 3');
putenv('WEB3T_ZOOM_HOST_ENABLED=1');
putenv('WEB3T_ZOOM_CLIENT_SECRET=');
check(service::blocker() === 'zoom_notconfigured', 'Missing credentials denied');
putenv('WEB3T_ZOOM_CLIENT_SECRET=fixture-secret');
$CFG->cookiesecure = false;
check(service::blocker() === 'zoom_httpsrequired', 'Insecure session cookies denied');
$CFG->cookiesecure = true;
$_SERVER['HTTPS'] = 'off';
check(service::blocker() === 'zoom_httpsrequired', 'Unsecured transport denied');
$_SERVER['HTTPS'] = 'on';
unset_user_preference('local_web3talents_zoom_lastlaunch');
$fake->responses = [['access_token' => 'fixture'], $meeting];
check(service::launch($fake) === $url, 'Authorised secure launch succeeds with synthetic response');
blocked(fn() => service::launch($fake), 'Repeated request throttled', 'zoom_wait');
$audit = $DB->get_records('local_web3talents_log', ['eventtype' => 'zoom_host_link_requested']);
check(count($audit) > 0 && !str_contains(json_encode($audit), 'zak') &&
    !str_contains(json_encode($audit), 'fixture-secret'), 'Audit has no URL/token/secret');
unset_user_preference('local_web3talents_zoom_lastlaunch');
$fake->responses = [new RuntimeException('sensitive-upstream-details')];
blocked(fn() => service::launch($fake), 'Upstream exception is sanitised', 'zoom_unavailable');
unset_user_preference('local_web3talents_zoom_lastlaunch');
echo "All synthetic Zoom checks passed; no external API requests were made.\n";
} finally {
    try { $transaction->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
