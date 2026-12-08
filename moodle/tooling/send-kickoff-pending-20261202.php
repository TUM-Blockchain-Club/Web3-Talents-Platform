<?php
/** Explicit one-off, journalled reminder to the approved 22 pending participants. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/login/lib.php');
use local_web3talents\local\participant_setup_service as setup;
use local_web3talents\local\applicant_service as applicants;
use local_web3talents\local\scoped_reset_expiry as expiry;

$dir = $CFG->dataroot . '/web3talents-private/pending-kickoff-20261202';
$manifest = $dir . '/manifest.json';
function reminder_journal(string $path, array $state): void {
    $tmp = tempnam(dirname($path), '.journal-'); chmod($tmp, 0600);
    if (file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX) === false
            || !rename($tmp, $path)) { throw new RuntimeException('Journal write failed'); }
}
function reminder_report(array $state): void {
    echo json_encode(['manifest' => $state['hash'], 'recipients' => count($state['recipients']),
        'states' => array_count_values(array_column($state['recipients'], 'state')),
        'link_lifetime_hours' => 24, 'background_sending_paused' => !applicants::activation_emails_enabled()], JSON_PRETTY_PRINT) . PHP_EOL;
}
function reminder_message(stdClass $u, string $url, bool $agreementonly): array {
    $name = s($u->firstname); $email = s($u->email); $url = s($url);
    $setup = $agreementonly
        ? '<p>You have already chosen a password. Please <a href="https://moodle.web3-talents.com/login/">sign in to Moodle</a> and complete the remaining participation confirmation so your account setup is finished.</p><p>If you need to choose a new password, use your <a href="' . $url . '">personal password setup link</a>.</p>'
        : '<p>Our records show that your Moodle account setup is still pending. Please complete it before today’s session:</p><p><strong><a href="' . $url . '">Choose your password and finish account setup</a></strong></p><p>Then sign in and complete any participation confirmation shown in Moodle. If you have already chosen a password, simply <a href="https://moodle.web3-talents.com/login/">sign in with your existing password</a>.</p>';
    $body = <<<HTML
<p>Hi {$name},</p>
<p><strong>Web3 Talents starts today! 🚀</strong> We’re looking forward to meeting you at the first session of <strong>Blockchain Fundamentals 1</strong>.</p>
<p><strong>Today, Wednesday, 2 December 2026 at 18:00 Berlin time (CET)</strong><br>Please reserve until <strong>19:30</strong> for our kickoff on <strong>Decentralization &amp; Digital Trust</strong>.</p>
{$setup}
<p>Your account email is <strong>{$email}</strong>. The personal setup link in this email expires <strong>24 hours (1 day) after this email is sent</strong>. Please use this latest link rather than an older invitation. If it expires, reply to this email and we’ll help.</p>
<h2 style="font-size:20px;">Before we meet</h2>
<ul>
<li><strong>Join the cohort’s <a href="https://chat.whatsapp.com/LAYZdrkfg5tAxZVVyILj9e">WhatsApp community</a></strong>—our main channel for updates, questions, and team coordination.</li>
<li><strong>Read the Participant Guide</strong> in <em>Course Home And Weekly Workflow</em> in Moodle.</li>
<li><strong>Test your camera, microphone, and Zoom connection.</strong> Please use the same full name and, where possible, the same email address as your Moodle profile to help us match attendance. Moodle does not automatically sign you into Zoom.</li>
<li><strong>Join a few minutes before 18:00:</strong> open <a href="https://moodle.web3-talents.com/course/view.php?id=2">the course in Moodle</a>, then under <em>Overview</em> click <strong>Join live session on Zoom</strong>.</li>
</ul>
<p>Your topic worksheets become available after the lecture; you do not need to complete them before kickoff.</p>
<p>If you have trouble accessing your account, reply to this email.</p>
<p>See you this evening!<br><strong>The Web3 Talents Team</strong></p>
HTML;
    return ['subject' => 'Web3 Talents starts today — finish your Moodle setup 🚀',
        'text' => html_to_text($body, 79, true),
        'html' => '<!doctype html><html><body style="background:#fff;color:#242138;font-family:Arial,Helvetica,sans-serif;"><div style="max-width:600px;margin:32px auto;padding:0 24px;line-height:1.65;font-size:16px;">' . $body . '</div></body></html>'];
}
if (in_array('--report', $argv, true)) {
    reminder_report(json_decode(file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR)); exit;
}
if ($CFG->wwwroot !== 'https://moodle.web3-talents.com' || $CFG->noreplyaddress !== 'web3talents@tum-blockchain.com'
        || (int)$CFG->pwresettime !== 604800 || !empty($CFG->noemailever) || !empty($CFG->divertallemailsto)
        || !empty($CFG->forgottenpasswordurl) || applicants::activation_emails_enabled()
        || (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d') !== '2026-12-02') {
    throw new RuntimeException('Unexpected mail, date, or expiry configuration');
}
$ctx = context_course::instance(2);
$approvedids = json_decode(getenv('W3T_APPROVED_USER_IDS_JSON') ?: '', true, 512, JSON_THROW_ON_ERROR);
$excludedemails = json_decode(getenv('W3T_EXCLUDED_EMAILS_JSON') ?: '', true, 512, JSON_THROW_ON_ERROR);
if (!is_array($approvedids) || count($approvedids) !== 22 || count(array_unique($approvedids)) !== 22
        || count(array_filter($approvedids, fn($id) => is_int($id) && $id > 0)) !== 22
        || !is_array($excludedemails) || !$excludedemails
        || count(array_filter($excludedemails, 'is_string')) !== count($excludedemails)) {
    throw new RuntimeException('Explicit private recipient allowlist and exclusions required');
}
\core\session\manager::set_user(get_admin());
function reminder_allowed(stdClass $u, $ctx): bool {
    global $approvedids, $excludedemails;
    return in_array((int)$u->id, $approvedids, true) && !$u->deleted && !$u->suspended && $u->confirmed
        && !$u->emailstop && $u->auth === 'manual' && validate_email($u->email) && !is_siteadmin($u)
        && is_enrolled($ctx, $u, '', true) && !get_user_preferences('web3talents_internal_test', false, $u->id)
        && !preg_match('/\btest\b/i', $u->firstname . ' ' . $u->lastname)
        && !has_capability('local/web3talents:viewmentorrooms', $ctx, $u->id)
        && !has_capability('local/web3talents:manage', $ctx, $u->id)
        && !in_array(strtolower($u->email), array_map('strtolower', $excludedemails), true);
}
if (in_array('--prepare', $argv, true)) {
    if (file_exists($manifest)) { throw new RuntimeException('Already prepared; inspect journal'); }
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) { throw new RuntimeException('Private directory failed'); }
    $rows = setup::rows(); $recipients = []; $seen = [];
    foreach ($approvedids as $id) {
        $r = $rows[$id] ?? null; $u = $DB->get_record('user', ['id' => $id], '*', MUST_EXIST);
        if (!$r || $r->status !== 'pending' || !reminder_allowed($u, $ctx)) { throw new RuntimeException('Recipient changed; review before preparation'); }
        $email = strtolower(trim($u->email));
        if (isset($seen[$email])) { throw new RuntimeException('Duplicate email'); } $seen[$email] = true;
        $recipients[] = ['userid' => $id, 'email' => $email, 'state' => 'pending'];
    }
    $preview = reminder_message((object)['firstname' => 'Participant <test>', 'email' => 'participant@example.invalid'],
        'https://moodle.web3-talents.com/login/forgot_password.php?token=PREVIEW_ONLY', false);
    if (!str_contains($preview['html'], 'Participant &lt;test&gt;') || str_contains($preview['text'], '7 days')
            || !str_contains($preview['html'], '24 hours (1 day)')) { throw new RuntimeException('Template verification failed'); }
    file_put_contents($dir . '/preview.html', $preview['html']); chmod($dir . '/preview.html', 0600);
    $state = ['hash' => hash('sha256', json_encode($recipients)), 'script_hash' => hash_file('sha256', __FILE__),
        'created' => time(), 'recipients' => $recipients];
    reminder_journal($manifest, $state);
    echo $preview['subject'] . PHP_EOL . $preview['text'] . PHP_EOL; reminder_report($state); exit;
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
    if (!$row || $row->status !== 'pending' || !$u || !reminder_allowed($u, $ctx) || strtolower(trim($u->email)) !== $entry['email']) {
        $state['recipients'][$i]['state'] = 'skipped_changed'; reminder_journal($manifest, $state); continue;
    }
    $state['recipients'][$i]['state'] = 'sending';
    $state['recipients'][$i]['attempted_at'] = time(); reminder_journal($manifest, $state);
    $reset = null;
    try {
        $reset = core_login_generate_password_reset($u);
        expiry::restrict($reset->token, 86400);
        $savedttl = (int)get_config('local_web3talents', 'resetttl_' . hash('sha256', $reset->token));
        if ($savedttl !== 86400) { throw new RuntimeException('Expiry not persisted'); }
        $url = (new moodle_url('/login/forgot_password.php', ['token' => $reset->token]))->out(false);
        $agreementonly = $u->firstaccess > 0 && !get_user_preferences('auth_forcepasswordchange', false, $u->id);
        $m = reminder_message($u, $url, $agreementonly); $u->mailformat = 1;
        $sent = (bool)email_to_user($u, 'Web3 Talents', $m['subject'], $m['text'], $m['html'], '', '',
            false, $CFG->noreplyaddress, 'Web3 Talents');
        $state['recipients'][$i]['state'] = $sent ? 'accepted_by_mailer' : 'failed_or_uncertain';
        $state['recipients'][$i]['finished_at'] = time();
        $state['recipients'][$i]['expires_at'] = (int)$reset->timerequested + 86400;
        $state['recipients'][$i]['resetid'] = (int)$reset->id;
        $state['recipients'][$i]['agreement_only'] = $agreementonly;
        reminder_journal($manifest, $state);
        if (!$sent) { $DB->delete_records('user_password_resets', ['id' => $reset->id, 'userid' => $u->id]); break; }
        $DB->delete_records_select('user_password_resets', 'userid = :userid AND id <> :id', ['userid' => $u->id, 'id' => $reset->id]);
        $DB->insert_record('local_web3talents_log', (object)['userid' => $USER->id, 'courseid' => 2,
            'eventtype' => 'participant_today_reminder_sent', 'metadata' => json_encode(['recipientid' => (int)$u->id,
                'batchhash' => $state['hash'], 'expiry_seconds' => 86400]), 'timecreated' => time()]);
        echo 'Accepted ' . ($i + 1) . '/' . count($state['recipients']) . PHP_EOL; flush();
    } catch (Throwable $e) { echo "Stopped; inspect journal before retrying.\n"; break; }
}
reminder_report($state); flock($lock, LOCK_UN); fclose($lock);
