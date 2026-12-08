<?php
/** Explicit same-day reminder; no password tokens, roles, enrolments, or teams are changed. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
use local_web3talents\local\participant_setup_service as setup;
use local_web3talents\local\applicant_service as applicants;

$dir = $CFG->dataroot . '/web3talents-private/activated-kickoff-20261202';
$manifest = $dir . '/manifest.json';
function kickoff_journal(string $path, array $state): void {
    $tmp = tempnam(dirname($path), '.journal-'); chmod($tmp, 0600);
    if (file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX) === false
            || !rename($tmp, $path)) { throw new RuntimeException('Journal write failed'); }
}
function kickoff_report(array $state): void {
    echo json_encode(['manifest' => $state['hash'], 'recipients' => count($state['recipients']),
        'states' => array_count_values(array_column($state['recipients'], 'state')),
        'background_sending_paused' => !applicants::activation_emails_enabled()], JSON_PRETTY_PRINT) . PHP_EOL;
}
function kickoff_message(stdClass $u, string $zoom): array {
    $name = s($u->firstname); $zoom = s($zoom);
    $body = <<<HTML
<p>Hi {$name},</p>
<p><strong>We’re kicking off in about two hours! 🚀</strong> We’re excited to see you at the first <strong>Web3 Talents: Blockchain Fundamentals 1</strong> session.</p>
<p><strong>Today, Wednesday, 2 December 2026<br>18:00 Berlin time (CET)</strong><br>Please reserve until <strong>19:30</strong>. Our first topic is <strong>Decentralization &amp; Digital Trust</strong>.</p>
<h2 style="font-size:20px;">Join through Moodle</h2>
<p><strong>We encourage you to join from Moodle:</strong> open <a href="https://moodle.web3-talents.com/course/view.php?id=2">Blockchain Fundamentals 1</a>, then under <em>Overview</em> click <strong>Join live session on Zoom</strong>. This also keeps your course materials and session resources close at hand.</p>
<p>If you need it, here is the direct meeting link:<br><strong><a href="{$zoom}">Join today’s session on Zoom</a></strong></p>
<h2 style="font-size:20px;">A quick checklist</h2>
<ul>
<li>Join a few minutes before 18:00 and check your camera and microphone.</li>
<li>Please use the same full name and, where possible, the same email address in Zoom as in Moodle to help us match attendance. Joining through Moodle does not automatically sign you into Zoom.</li>
<li>Make sure you have joined <a href="https://chat.whatsapp.com/LAYZdrkfg5tAxZVVyILj9e">our cohort’s WhatsApp community</a>—our main communication channel.</li>
<li>If you haven’t yet, read the Participant Guide in <em>Course Home And Weekly Workflow</em> in Moodle.</li>
</ul>
<p>Your topic worksheets become available after the lecture, so no completed worksheet is needed for today’s kickoff.</p>
<p>See you this evening!<br><strong>The Web3 Talents Team</strong></p>
HTML;
    return ['subject' => 'Starting in about 2 hours: Web3 Talents kickoff + Zoom link 🚀',
        'text' => html_to_text($body, 79, true),
        'html' => '<!doctype html><html><body style="background:#fff;color:#242138;font-family:Arial,Helvetica,sans-serif;"><div style="max-width:600px;margin:32px auto;padding:0 24px;line-height:1.65;font-size:16px;">' . $body . '</div></body></html>'];
}
if (in_array('--report', $argv, true)) {
    kickoff_report(json_decode(file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR)); exit;
}
$now = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
if ($CFG->wwwroot !== 'https://moodle.web3-talents.com' || $CFG->noreplyaddress !== 'web3talents@tum-blockchain.com'
        || !empty($CFG->noemailever) || !empty($CFG->divertallemailsto) || applicants::activation_emails_enabled()
        || $now->format('Y-m-d') !== '2026-12-02' || $now->format('H:i') < '15:30' || $now->format('H:i') > '16:30') {
    throw new RuntimeException('Unexpected mail configuration or time window');
}
$ctx = context_course::instance(2);
\core\session\manager::set_user(get_admin());
$cm = $DB->get_record('course_modules', ['id' => 114, 'course' => 2, 'visible' => 1], '*', MUST_EXIST);
if ($DB->get_field('modules', 'name', ['id' => $cm->module]) !== 'url') { throw new RuntimeException('Unexpected Zoom activity'); }
$zoom = $DB->get_field('url', 'externalurl', ['id' => $cm->instance], MUST_EXIST);
$expectedzoomhash = getenv('W3T_APPROVED_ZOOM_URL_SHA256');
if (!$expectedzoomhash || !hash_equals($expectedzoomhash, hash('sha256', $zoom))) { throw new RuntimeException('Zoom link changed or approval hash missing; review'); }
$excludedemails = json_decode(getenv('W3T_EXCLUDED_EMAILS_JSON') ?: '', true, 512, JSON_THROW_ON_ERROR);
if (!is_array($excludedemails) || !$excludedemails || count(array_filter($excludedemails, 'is_string')) !== count($excludedemails)) {
    throw new RuntimeException('Explicit private recipient exclusion list required');
}
function kickoff_allowed(stdClass $u, $ctx): bool {
    global $excludedemails;
    return !$u->deleted && !$u->suspended && $u->confirmed && !$u->emailstop && validate_email($u->email)
        && !is_siteadmin($u) && is_enrolled($ctx, $u, '', true)
        && !get_user_preferences('web3talents_internal_test', false, $u->id)
        && !preg_match('/\btest\b/i', $u->firstname . ' ' . $u->lastname)
        && !has_capability('local/web3talents:viewmentorrooms', $ctx, $u->id)
        && !has_capability('local/web3talents:manage', $ctx, $u->id)
        && !in_array(strtolower($u->email), array_map('strtolower', $excludedemails), true);
}
if (in_array('--prepare', $argv, true)) {
    if (file_exists($manifest)) { throw new RuntimeException('Already prepared; inspect journal'); }
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) { throw new RuntimeException('Private directory failed'); }
    $recipients = []; $seen = [];
    foreach (setup::rows() as $r) {
        if ($r->status !== 'activated') { continue; }
        $u = $DB->get_record('user', ['id' => $r->userid], '*', MUST_EXIST);
        if (!kickoff_allowed($u, $ctx)) { throw new RuntimeException('Unexpected excluded activated participant; review'); }
        $email = strtolower(trim($u->email));
        if (isset($seen[$email])) { throw new RuntimeException('Duplicate email'); } $seen[$email] = true;
        $recipients[] = ['userid' => (int)$u->id, 'email' => $email, 'state' => 'pending'];
    }
    if (count($recipients) !== 69) { throw new RuntimeException('Roster changed; review before preparation'); }
    $previous = json_decode(file_get_contents($CFG->dataroot . '/web3talents-private/pending-kickoff-20261202/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    if (array_intersect(array_column($recipients, 'userid'), array_column($previous['recipients'], 'userid'))) {
        throw new RuntimeException('Overlap with pending reminder; review');
    }
    $preview = kickoff_message((object)['firstname' => 'Participant <test>'], $zoom);
    if (!str_contains($preview['html'], 'Participant &lt;test&gt;') || !str_contains($preview['html'], s($zoom))
            || !str_contains($preview['html'], '18:00 Berlin') || str_contains($preview['html'], 'forgot_password.php')) {
        throw new RuntimeException('Template verification failed');
    }
    file_put_contents($dir . '/preview.html', $preview['html']); chmod($dir . '/preview.html', 0600);
    $state = ['hash' => hash('sha256', json_encode($recipients)), 'script_hash' => hash_file('sha256', __FILE__),
        'created' => time(), 'recipients' => $recipients];
    kickoff_journal($manifest, $state);
    echo $preview['subject'] . PHP_EOL . $preview['text'] . PHP_EOL; kickoff_report($state); exit;
}
if (!in_array('--send', $argv, true)) { throw new RuntimeException('Explicit send required'); }
$lock = fopen($manifest . '.lock', 'c'); chmod($manifest . '.lock', 0600);
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { throw new RuntimeException('Already running'); }
$state = json_decode(file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR);
if (!in_array('--manifest=' . $state['hash'], $argv, true) || $state['script_hash'] !== hash_file('sha256', __FILE__)) {
    throw new RuntimeException('Code or manifest mismatch');
}
foreach ($state['recipients'] as $i => $entry) {
    if ($entry['state'] !== 'pending') { continue; }
    $row = setup::rows()[$entry['userid']] ?? null;
    $u = $DB->get_record('user', ['id' => $entry['userid']]);
    if (!$row || $row->status !== 'activated' || !$u || !kickoff_allowed($u, $ctx) || strtolower(trim($u->email)) !== $entry['email']) {
        $state['recipients'][$i]['state'] = 'skipped_changed'; kickoff_journal($manifest, $state); continue;
    }
    $state['recipients'][$i]['state'] = 'sending';
    $state['recipients'][$i]['attempted_at'] = time(); kickoff_journal($manifest, $state);
    try {
        $m = kickoff_message($u, $zoom); $u->mailformat = 1;
        $sent = (bool)email_to_user($u, 'Web3 Talents', $m['subject'], $m['text'], $m['html'], '', '',
            false, $CFG->noreplyaddress, 'Web3 Talents');
        $state['recipients'][$i]['state'] = $sent ? 'accepted_by_mailer' : 'failed_or_uncertain';
        $state['recipients'][$i]['finished_at'] = time(); kickoff_journal($manifest, $state);
        if (!$sent) { break; }
        $DB->insert_record('local_web3talents_log', (object)['userid' => $USER->id, 'courseid' => 2,
            'eventtype' => 'activated_kickoff_reminder_sent', 'metadata' => json_encode(['recipientid' => (int)$u->id,
                'batchhash' => $state['hash']]), 'timecreated' => time()]);
        echo 'Accepted ' . ($i + 1) . '/' . count($state['recipients']) . PHP_EOL; flush();
    } catch (Throwable $e) { echo "Stopped; inspect journal before retrying.\n"; break; }
}
kickoff_report($state); flock($lock, LOCK_UN); fclose($lock);
