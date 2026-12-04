<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
admin_externalpage_setup('local_web3talents_add_participant');
use local_web3talents\local\direct_participant_service as direct;
direct::require_admin();
$url = new moodle_url('/local/web3talents/add_participant.php');
$dashboard = new moodle_url('/local/web3talents/index.php');
$PAGE->set_url($url);
$PAGE->set_title(get_string('direct_add_participant', 'local_web3talents'));
$PAGE->set_heading(get_string('direct_add_participant', 'local_web3talents'));
$form = new \local_web3talents\form\direct_participant_form($url);
if ($form->is_cancelled()) { redirect($dashboard); }
$error = null;
$preview = null;
if (optional_param('action', '', PARAM_ALPHA) === 'confirm') {
    require_sesskey();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { throw new invalid_parameter_exception('POST required'); }
    $token = required_param('previewtoken', PARAM_ALPHANUM);
    $pending = $SESSION->w3tdirectparticipant ?? null;
    unset($SESSION->w3tdirectparticipant); // One-time confirmation; refresh cannot resend email.
    if (!$pending || !hash_equals($pending['token'], $token) || $pending['expires'] < time()) {
        throw new moodle_exception('direct_preview_changed', 'local_web3talents');
    }
    try {
        $result = direct::add($pending['preview'], optional_param('sendemail', 0, PARAM_BOOL));
        $message = get_string($result['alreadyenrolled'] ? 'direct_already_enrolled' : 'direct_added', 'local_web3talents');
        $message .= ' ' . get_string('direct_mail_' . $result['mail'], 'local_web3talents');
        redirect($dashboard, $message, null, $result['mail'] === 'failed'
            ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) { $error = $e->getMessage(); }
} else if ($data = $form->get_data()) {
    try {
        $preview = direct::preview($data->firstname, $data->lastname, $data->email, (int)$data->courseid);
        $SESSION->w3tdirectparticipant = ['preview' => $preview, 'token' => bin2hex(random_bytes(24)), 'expires' => time() + 1800];
    } catch (moodle_exception $e) { $error = $e->getMessage(); }
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('direct_add_participant', 'local_web3talents'));
echo html_writer::tag('p', get_string('direct_intro', 'local_web3talents'));
echo html_writer::link($dashboard, get_string('admin_dashboard', 'local_web3talents'), ['class' => 'btn btn-outline-secondary mb-3']);
if ($error) { echo $OUTPUT->notification(s($error), 'error'); }
if (!$preview) {
    $form->display();
} else {
    echo $OUTPUT->heading(get_string('direct_preview', 'local_web3talents'), 3);
    $table = new html_table();
    $table->data = [[get_string('fullname'), s($preview['firstname'] . ' ' . $preview['lastname'])],
        [get_string('email'), s($preview['email'])], [get_string('course'), s($preview['coursename'])],
        [get_string('role'), 'Student'], [get_string('action'), get_string($preview['alreadyenrolled']
            ? 'direct_already_enrolled' : ($preview['userid'] ? 'direct_reuse' : 'direct_create'), 'local_web3talents')]];
    echo html_writer::table($table);
    if (!$preview['coursevisible']) {
        echo $OUTPUT->notification(get_string('direct_hidden_course', 'local_web3talents'), 'warning');
    }
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
    foreach (['action' => 'confirm', 'sesskey' => sesskey(), 'previewtoken' => $SESSION->w3tdirectparticipant['token']] as $name => $value) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    if (!$preview['alreadyenrolled'] && \local_web3talents\local\applicant_service::activation_emails_enabled() && empty($CFG->noemailever)) {
        echo html_writer::start_div('mb-3');
        echo html_writer::checkbox('sendemail', 1, false, get_string('direct_send_email', 'local_web3talents'));
        echo html_writer::tag('p', get_string('direct_email_help', 'local_web3talents'), ['class' => 'small text-muted']);
        echo html_writer::end_div();
    } else if (!$preview['alreadyenrolled']) {
        echo html_writer::tag('p', get_string('direct_email_disabled', 'local_web3talents'), ['class' => 'alert alert-info']);
    }
    echo html_writer::tag('button', get_string('direct_confirm', 'local_web3talents'), ['type' => 'submit', 'class' => 'btn btn-primary']);
    echo ' ' . html_writer::link($url, get_string('cancel'), ['class' => 'btn btn-secondary']);
    echo html_writer::end_tag('form');
}
echo $OUTPUT->footer();
