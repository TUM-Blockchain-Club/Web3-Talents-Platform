<?php
require_once(__DIR__ . '/../../config.php');
use local_web3talents\local\cohort_membership_service as membership;
require_login();
$courseid = required_param('courseid', PARAM_INT);
$course = membership::require_admin($courseid);
$ctx = context_course::instance($courseid);
$url = new moodle_url('/local/web3talents/cohort_membership.php', ['courseid' => $courseid]);
$back = new moodle_url('/local/web3talents/participant_setup.php');
$PAGE->set_url($url); $PAGE->set_context($ctx); $PAGE->set_pagelayout('admin');
$PAGE->set_title('Manage cohort access'); $PAGE->set_heading('Manage cohort access');
$error = null; $preview = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    $pending = $SESSION->w3tcohortmembership ?? null;
    unset($SESSION->w3tcohortmembership);
    $token = required_param('previewtoken', PARAM_ALPHANUM);
    if (!$pending || !hash_equals($pending['token'], $token) || $pending['expires'] < time()
            || (int)$pending['preview']['courseid'] !== $courseid) {
        throw new invalid_parameter_exception('Confirmation expired or changed. Review the participant again.');
    }
    try {
        membership::apply($pending['preview']);
        redirect($back, $pending['preview']['action'] === 'remove'
            ? 'Participant removed from the active cohort. Their account and records are retained. You can restore access under Removed from cohort.'
            : 'Participant course access restored. No email was sent.', null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) { $error = $e->getMessage(); }
} else {
    try {
        $preview = membership::preview($courseid, required_param('userid', PARAM_INT), required_param('action', PARAM_ALPHA));
        $SESSION->w3tcohortmembership = ['preview' => $preview, 'token' => bin2hex(random_bytes(24)), 'expires' => time() + 1800];
    } catch (moodle_exception $e) { $error = $e->getMessage(); }
}
echo $OUTPUT->header();
if ($error) { echo $OUTPUT->notification(s($error), 'error'); }
if ($preview) {
    $removing = $preview['action'] === 'remove';
    echo $OUTPUT->heading($removing ? 'Remove from cohort?' : 'Restore course access?');
    $table = new html_table();
    $table->data = [['Participant', s($preview['name'])], ['Email', s($preview['email'])], ['Course', format_string($preview['course'])]];
    echo html_writer::table($table);
    echo html_writer::tag('p', $removing
        ? 'This suspends enrolment in this course only. The participant will lose course access and be excluded from active participant counts and future automatic buddy-group drafts. Their Moodle account, other courses, grades and history will remain unchanged.'
        : 'This restores only the enrolments suspended by Remove from cohort. The participant will regain course access and return to the active roster. Buddy-group eligibility still requires completed account setup.');
    echo html_writer::tag('p', 'Existing published team and room assignments are retained; this action does not reshuffle teams. No email will be sent.');
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
    foreach (['sesskey' => sesskey(), 'previewtoken' => $SESSION->w3tcohortmembership['token']] as $name => $value) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    echo html_writer::tag('button', $removing ? 'Confirm removal from cohort' : 'Confirm restore access',
        ['type' => 'submit', 'class' => 'btn ' . ($removing ? 'btn-danger' : 'btn-primary')]);
    echo html_writer::end_tag('form');
}
echo html_writer::link($back, get_string('cancel'), ['class' => 'btn btn-secondary mt-3']);
echo $OUTPUT->footer();
