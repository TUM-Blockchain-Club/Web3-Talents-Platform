<?php
/** Check workspace navigation and dashboard ordering against real Moodle in isolated CI. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
function navigation_check(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
$completed = false;
register_shutdown_function(function() use (&$completed): void {
    if (!$completed) { error_log('Navigation assertions did not complete'); exit(1); }
});
$fixturetx = $DB->start_delegated_transaction();
$rollback = new RuntimeException('Navigation fixtures rollback');
try {
\core\session\manager::set_user(get_admin());
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [];
$mode = ltrim($argv[1] ?? '--dashboard', '-');
$pages = ['dashboard' => 'index.php', 'add-participant' => 'add_participant.php',
    'participants' => 'participant_setup.php', 'buddy-groups' => 'buddy_groups.php', 'topics' => 'topic_rounds.php',
    'rooms' => 'room_assignments.php', 'applicants' => 'applicants.php',
    'progress' => 'participant_progress.php', 'zoom-host' => 'zoom_host.php', 'follow-up' => 'follow_up.php'];
if ($mode === 'buddy-groups') {
    $fixturecourse = \local_web3talents\local\topic_round_service::get_configured_course();
    \local_web3talents\local\topic_round_service::create_partner_set($fixturecourse->id, 'Active buddy group fixture');
}
if ($mode === 'progress') {
    $fixturecourse = \local_web3talents\local\participation_service::get_configured_course();
    $lecture = \local_web3talents\local\participation_service::create_session($fixturecourse->id,
        'Topic 1 Lecture', time(), '', get_admin()->id);
    $presentation = \local_web3talents\local\participation_service::create_session($fixturecourse->id,
        'Topic 1 Presentations', time() + WEEKSECS, '', get_admin()->id);
}
if ($mode === 'follow-up') {
    require_once($CFG->dirroot . '/user/lib.php');
    $fixturecourse = \local_web3talents\local\participation_service::get_configured_course();
    $manual = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $fixturecourse->id, 'enrol' => 'manual'], '*', MUST_EXIST);
    $instance->customint1 = ENROL_DO_NOT_SEND_EMAIL;
    $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    $followupusers = [];
    foreach (['Flagged', 'Watched'] as $i => $lastname) {
        $id = user_create_user((object)['username' => 'follow-up.' . time() . '.' . $i, 'auth' => 'manual',
            'confirmed' => 1, 'firstname' => 'Synthetic', 'lastname' => $lastname, 'email' => "followup{$i}@example.invalid",
            'mnethostid' => $CFG->mnet_localhost_id, 'password' => AUTH_PASSWORD_NOT_CACHED], false, false);
        $manual->enrol_user($instance, $id, $studentrole);
        $followupusers[] = $id;
    }
    $statuses = [['absent', 'absent'], ['absent', 'absent'], ['absent', 'excused']];
    foreach ($statuses as $i => $pair) {
        $fsession = \local_web3talents\local\participation_service::create_session($fixturecourse->id,
            'Follow-up fixture ' . $i, time() - ($i + 1) * DAYSECS, '', get_admin()->id);
        foreach ($pair as $j => $status) {
            $DB->insert_record('local_w3t_attendance', ['sessionid' => $fsession->id, 'userid' => $followupusers[$j],
                'status' => $status, 'source' => 'manual', 'participation' => 0,
                'notes' => $i === 0 && $j === 0 ? 'FLAG: fixture concern' : 'No flag here',
                'markedby' => get_admin()->id, 'timecreated' => time(), 'timemodified' => time()]);
        }
    }
}
if ($mode === 'rooms') {
    $fixturecourse = \local_web3talents\local\participation_service::get_configured_course();
    $times = ['timecreated' => time(), 'timemodified' => time()];
    $psetid = $DB->insert_record('local_w3t_pset', $times + ['courseid' => $fixturecourse->id, 'name' => 'Navigation fixture']);
    $roundid = $DB->insert_record('local_w3t_round', $times + ['courseid' => $fixturecourse->id,
        'partnersetid' => $psetid, 'name' => 'Navigation fixture', 'status' => 'finalized',
        'opentime' => time() - 7200, 'closetime' => time() - 3600]);
    $resultid = $DB->insert_record('local_w3t_room_result', $times + ['courseid' => $fixturecourse->id,
        'roundid' => $roundid, 'roomcount' => 1, 'generatedby' => get_admin()->id]);
    $DB->insert_record('local_w3t_room', ['resultid' => $resultid, 'roomname' => 'Room1']);
}
if ($mode === 'course') {
    $course = \local_web3talents\local\participation_service::get_configured_course();
    $PAGE->set_course($course);
    $PAGE->set_context(context_course::instance($course->id));
    $PAGE->set_url(new moodle_url('/course/view.php', ['id' => $course->id]));
} else if ($mode === 'settings') {
    require_once($CFG->libdir . '/adminlib.php');
    admin_externalpage_setup('local_web3talents');
    $PAGE->set_context(context_system::instance());
    $PAGE->set_url(new moodle_url('/admin/settings.php', ['section' => 'local_web3talents_settings']));
} else {
    if (!isset($pages[$mode])) { throw new RuntimeException('Unknown test mode'); }
    ob_start();
    try { require($CFG->dirroot . '/local/web3talents/' . $pages[$mode]); }
    finally { $html = ob_get_clean(); }
}
// CLI's renderer does not dispatch browser output hooks; exercise the real registered hook manager explicitly.
$beforekeys = $PAGE->secondarynav->get_children_key_list();
$hook = new \core\hook\output\before_http_headers($OUTPUT);
\core\di::get(\core\hook\manager::class)->dispatch($hook);
if ($mode === 'settings' || $mode === 'course') {
    navigation_check($PAGE->secondarynav->get_children_key_list() === $beforekeys && count($beforekeys) > 1,
        'Advanced settings and course navigation are not stripped: ' . $mode);
} else {
    navigation_check($PAGE->secondarynav->children->count() === 1 && (bool)$PAGE->secondarynav->get('modules'),
        'Workspace page has exactly one top tab (Plugins): ' . $mode);
    $plugins = $PAGE->secondarynav->get('modules');
    navigation_check($plugins->action instanceof moodle_url
        && str_contains($plugins->action->out(false), '/admin/search.php#linkmodules'),
        'Plugins retains its working settings destination');
}
if (in_array($mode, ['dashboard', 'participants'], true)) {
    navigation_check(!str_contains($html, 'All active student enrolments'), 'Removed enrolment description stays off the page');
}
if ($mode === 'dashboard') {
    navigation_check(str_contains($html, '/local/web3talents/add_participant.php')
        && str_contains($html, '/local/web3talents/room_assignments.php'),
        'Dashboard cohort tools still render');
    $steps = strpos($html, 'id="w3t-weekly-title"');
    $setup = strpos($html, 'id="w3t-setup-title"');
    navigation_check($steps !== false && $setup !== false && $steps < $setup,
        'Weekly steps render before participant account setup');
    navigation_check(!str_contains($html, 'Manage your cohort') && !str_contains($html, 'Running a session?')
        && !str_contains($html, 'Follow these steps in order'), 'Dashboard omits redundant introductory copy');
    $doc = new DOMDocument();
    @$doc->loadHTML($html);
    $xpath = new DOMXPath($doc);
    $guidelinks = $xpath->query('//a[@download and contains(@href, "/local/web3talents/admin_guide.php")]');
    navigation_check($guidelinks->length === 1
        && trim($guidelinks->item(0)->textContent) === 'How to use the admin dashboard (PDF)'
        && $xpath->query('ancestor::p/following-sibling::section[@aria-labelledby="w3t-weekly-title"]', $guidelinks->item(0))->length === 1,
        'Dashboard has one clearly labelled guide link before the weekly steps');
    require_once($CFG->libdir . '/pdflib.php');
    $guidepdf = new pdf();
    $guidebytes = \local_web3talents\output\admin_guide::render($guidepdf,
        (new moodle_url('/local/web3talents/index.php'))->out(false));
    navigation_check(str_starts_with($guidebytes, '%PDF-') && preg_match('~/Count\s+8\b~', $guidebytes)
        && preg_match_all('~/Subtype\s*/Image\b~', $guidebytes) >= 16,
        'All eight pages render and include the workflow screenshots');
    $cards = $xpath->query('//li[contains(@class, "w3t-admin-step")]');
    navigation_check($cards->length >= 2 && $cards->length <= 3, 'Weekly workflow has the authorised steps');
    $weekly = $xpath->query('//section[@aria-labelledby="w3t-weekly-title"]')->item(0);
    $buddy = 'a[contains(@href, "buddy_groups.php")]';
    navigation_check($xpath->query('.//' . $buddy, $weekly)->length === 1 &&
        $xpath->query('./ol/following-sibling::*[1][contains(concat(" ", @class, " "), " card ")]//' .
            $buddy . '[contains(@class, "stretched-link")]', $weekly)->length === 1,
        'The buddy groups card appears directly below the numbered weekly steps');
    navigation_check($xpath->query('./div[.//' . $buddy . ']/following-sibling::*[1]//a[contains(@href, "participant_progress.php")]', $weekly)->length === 1,
        'Presentation grades is directly below Buddy groups');
    navigation_check($xpath->query('//details[not(@open) and summary[@id="w3t-setup-title"]]//a[contains(@href, "add_participant.php")]')->length === 1
        && !str_contains($html, 'Most recent activation') && !str_contains($html, 'Counts checked'),
        'Participant setup starts collapsed without timestamp lines');
    foreach (['topic_rounds.php', 'room_assignments.php'] as $i => $filename) {
        $link = $xpath->query('.//a', $cards->item($i))->item(0);
        navigation_check(str_ends_with($link->getAttribute('href'), '/local/web3talents/' . $filename),
            'Weekly actions start with the topic poll and room assignments');
    }
    foreach (['Not started', 'Waiting for poll'] as $i => $word) {
        $badge = $xpath->query('.//*[@data-w3t-status]/span[contains(@class, "badge")]', $cards->item($i))->item(0);
        navigation_check($badge && str_contains($badge->textContent, $word),
            'Weekly step shows its status as a coloured word: ' . $word);
    }
    navigation_check($xpath->query('.//a[contains(@href, "participant_progress.php")]/ancestor::div[contains(@class, "card-body")]'
        . '//*[@data-w3t-status]/span[contains(@class, "badge") and contains(., "Waiting for rooms")]', $weekly)->length === 1,
        'Presentation grades shows the ratings status');
    foreach ($cards as $card) {
        navigation_check($xpath->query('.//a[@href and contains(@class, "stretched-link")]', $card)->length === 1
            && $xpath->query('.//p', $card)->length === 1, 'Each weekly card has its step number and action only');
    }
} else if ($mode === 'buddy-groups') {
    navigation_check(str_contains($html, 'team_drafts.php') && str_contains($html, 'value="createpartnerset"')
        && !str_contains($html, 'value="createround"') && !str_contains($html, 'topic_rounds.php'),
        'Active buddy groups offer team setup without a poll shortcut');
    $doc = new DOMDocument();
    @$doc->loadHTML($html);
    $xpath = new DOMXPath($doc);
    navigation_check($xpath->query('//a[contains(@href, "team_drafts.php") and not(ancestor::details)]')->length === 1,
        'Automatic team draft remains directly accessible');
    navigation_check($xpath->query('//details[@id="manual-partner-setup" and not(@open) and summary]//form[.//textarea[@name="groups"]]')->length === 1,
        'Manual setup is inside a collapsed disclosure');
    navigation_check($xpath->query('//details[@id="partner-sets" and not(@open) and summary]//*[contains(text(), "Active buddy group fixture")]')->length > 0,
        'The active team set is inside a separate collapsed disclosure');
} else if ($mode === 'progress') {
    navigation_check($PAGE->pagelayout === 'admin' && $PAGE->context->contextlevel === CONTEXT_SYSTEM,
        'Participant progress opens in plugin administration');
    navigation_check(!str_contains($html, $lecture->name) && str_contains($html, $presentation->name) &&
        !str_contains($html, 'Zoom attendance review') && !str_contains($html, 'Manage attendance') &&
        str_contains($html, 'mentor_grading.php?sessionid=' . $presentation->id . '"'),
        'Report and session filter offer presentations without lecture or attendance details');
    $next = (object)['id' => -1, 'name' => 'Topic 2 Presentations'];
    $rows = \local_web3talents\local\participant_progress_service::summarise(
        [(object)['id' => 1], (object)['id' => 2], (object)['id' => 3]],
        [$lecture->id => $lecture, $presentation->id => $presentation, $next->id => $next],
        [(object)['userid' => 1, 'sessionid' => $lecture->id, 'grade' => 6],
         (object)['userid' => 1, 'sessionid' => $next->id, 'grade' => 3],
         (object)['userid' => 2, 'sessionid' => $presentation->id, 'grade' => 0],
         (object)['userid' => 1, 'sessionid' => $presentation->id, 'grade' => 5.5]]);
    navigation_check(str_contains($html, 'Total points') && $rows[1]['total'] === 8.5
        && $rows[1]['average'] === 4.25 && count($rows[1]['grades']) === 2
        && $rows[2]['total'] === 0.0 && $rows[3]['total'] === null
        && !array_key_exists('attendance', $rows[1]), 'Totals preserve half-points, exclude lectures and distinguish zero from ungraded');
} else if ($mode === 'follow-up') {
    navigation_check($PAGE->pagelayout === 'admin' && $PAGE->context->contextlevel === CONTEXT_SYSTEM,
        'Participant follow-up opens in plugin administration');
    $doc = new DOMDocument();
    @$doc->loadHTML($html);
    $xpath = new DOMXPath($doc);
    $flaggedrow = $xpath->query('//tr[contains(., "Synthetic Flagged")]//span[contains(@class, "badge") and contains(., "Review: 3+ unexcused")]');
    $watchedrow = $xpath->query('//tr[contains(., "Synthetic Watched")]//span[contains(@class, "badge")]');
    navigation_check($flaggedrow->length === 1 && $watchedrow->length === 0,
        'Three unexcused absences flag a participant; an excused absence does not count');
    navigation_check(str_contains($html, 'never removes or messages anyone') && !str_contains($html, 'unenrol'),
        'The page states that the team decides and offers no removal action');
    navigation_check($xpath->query('//tr[contains(., "Synthetic Flagged") and contains(., "FLAG: fixture concern")]')->length === 1
        && !str_contains($html, 'No flag here'), 'Mentor FLAG: notes are listed and other notes are not');
    $ids = \local_web3talents\local\follow_up_service::flagged_user_ids($fixturecourse);
    navigation_check(in_array($followupusers[0], $ids) && !in_array($followupusers[1], $ids),
        'The dashboard count uses the same flag');
} else if ($mode === 'topics') {
    navigation_check(str_contains($html, get_string('no_active_partner_set', 'local_web3talents'))
        && !str_contains($html, 'value="createround"'), 'No poll can open until buddy groups are active');
}
// These standalone pages do not load Moodle's full settings tree in the first place.
if (!in_array($mode, ['course', 'zoom-host'], true)) {
    $root = $PAGE->settingsnav->find('root', navigation_node::TYPE_SITE_ADMIN);
    navigation_check($root && $root->get('users') && $root->get('courses') && $root->get('server'),
        'Underlying Users, Courses and Server settings remain accessible');
}
echo "No participant data changed; no emails sent.\n";
$completed = true;
} finally {
    try { $fixturetx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
