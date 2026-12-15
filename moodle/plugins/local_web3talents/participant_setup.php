<?php
/** Read-only admin roster matching the dashboard, including manual participants. */
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/local/web3talents/lib.php');
admin_externalpage_setup('local_web3talents');
require_capability('local/web3talents:manage', local_web3talents_admin_context());

$status = optional_param('status', '', PARAM_ALPHA);
if (!in_array($status, ['', 'activated', 'pending', 'removed'], true)) { throw new invalid_parameter_exception('Invalid setup status'); }
$search = optional_param('search', '', PARAM_TEXT);
$course = \local_web3talents\local\participation_service::get_configured_course();
$ctx = context_course::instance($course->id);
$canmanage = has_capability('local/web3talents:manage', $ctx) && has_capability('enrol/manual:manage', $ctx);
$removed = $canmanage ? \local_web3talents\local\cohort_membership_service::removed((int)$course->id) : [];
$url = new moodle_url('/local/web3talents/participant_setup.php', ['status' => $status]);
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('setup_title', 'local_web3talents'));
$PAGE->set_heading(get_string('setup_title', 'local_web3talents'));
$rows = \local_web3talents\local\participant_setup_service::rows();
$counts = \local_web3talents\local\participant_setup_service::overview($rows);
$counts['removed'] = count($removed);
echo $OUTPUT->header();
echo html_writer::link(new moodle_url('/local/web3talents/add_participant.php'), get_string('direct_add_participant', 'local_web3talents'), ['class' => 'btn btn-primary mb-3']);
echo html_writer::link(new moodle_url('/local/web3talents/index.php'), get_string('admin_dashboard', 'local_web3talents'), ['class' => 'btn btn-outline-secondary mb-3']);
echo html_writer::start_div('d-flex flex-wrap gap-2 mb-3');
foreach (['' => 'all', 'activated' => 'activated', 'pending' => 'pending', 'removed' => 'removed'] as $filter => $label) {
    if ($filter === 'removed' && !$canmanage) { continue; }
    $count = $counts[$filter ?: 'total'];
    echo html_writer::link(new moodle_url('/local/web3talents/participant_setup.php', ['status' => $filter]),
        ($filter === 'removed' ? 'Removed from cohort' : get_string('setup_' . $label, 'local_web3talents')) . ' (' . $count . ')',
        ['class' => 'btn ' . ($status === $filter ? 'btn-primary' : 'btn-outline-primary')]);
}
echo html_writer::end_div();
echo html_writer::tag('p', 'Remove from cohort suspends course access without deleting the account or its records. Use Removed from cohort to restore access. Existing team and room assignments are retained; no email is sent.');
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out_omit_querystring(), 'class' => 'd-flex gap-2 mb-3']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'status', 'value' => $status]);
echo html_writer::empty_tag('input', ['type' => 'search', 'name' => 'search', 'value' => $search,
    'placeholder' => 'Search name or email', 'aria-label' => 'Search participants by name or email', 'class' => 'form-control']);
echo html_writer::tag('button', get_string('search'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
echo html_writer::tag('p', get_string('setup_all_timestamp_help', 'local_web3talents', \core_date::get_user_timezone()), ['class' => 'small text-muted']);
$table = new html_table();
$table->head = [get_string('fullname'), get_string('email'), get_string('setup_source', 'local_web3talents'),
    get_string('status'), $status === 'removed' ? 'Removed at' : get_string('setup_activated_at', 'local_web3talents'), get_string('actions')];
foreach ($status === 'removed' ? $removed : $rows as $row) {
    if ($status !== '' && $status !== 'removed' && $row->status !== $status) { continue; }
    if ($search !== '' && !str_contains(core_text::strtolower(fullname($row) . ' ' . $row->email), core_text::strtolower($search))) { continue; }
    $actionurl = new moodle_url('/local/web3talents/cohort_membership.php', ['courseid' => $course->id,
        'userid' => $row->userid, 'action' => $status === 'removed' ? 'restore' : 'remove']);
    $action = $canmanage && !is_siteadmin($row->userid) ? html_writer::link($actionurl, $status === 'removed' ? 'Restore access' : 'Remove from cohort',
        ['class' => 'btn btn-sm ' . ($status === 'removed' ? 'btn-outline-primary' : 'btn-outline-danger')]) : '';
    if ($status === 'removed') {
        $record = json_decode($row->removal, true);
        $table->data[] = [s(fullname($row)), s($row->email), 'Course suspension',
            local_web3talents\output\status_badge::render('Removed from cohort', local_web3talents\output\status_badge::TONE_IDLE),
            \local_web3talents\local\display_date::datetime((int)$record['removedat']), $action];
        continue;
    }
    $table->data[] = [s(fullname($row)), s($row->email), get_string('setup_source_' . $row->source, 'local_web3talents'),
        local_web3talents\output\status_badge::render(get_string('setup_' . $row->status, 'local_web3talents'),
            local_web3talents\output\status_badge::setup_tone($row->status)),
        $row->activatedtime ? \local_web3talents\local\display_date::datetime((int)$row->activatedtime)
            : get_string($row->status === 'activated' ? 'setup_time_unavailable' : 'setup_not_activated', 'local_web3talents'), $action];
}
echo html_writer::start_div('table-responsive');
echo html_writer::table($table);
echo html_writer::end_div();
echo $OUTPUT->footer();
