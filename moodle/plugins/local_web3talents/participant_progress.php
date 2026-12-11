<?php
/** Read-only admin overview of presentation grades. */
require_once(__DIR__ . '/../../config.php');

require_once($CFG->libdir . '/adminlib.php');

use local_web3talents\local\participation_service;
use local_web3talents\local\participant_progress_service;

admin_externalpage_setup('local_web3talents_participant_progress');
$course = participation_service::get_configured_course();
$context = context_course::instance($course->id);
require_capability('local/web3talents:manage', $context);
$q = optional_param('q', '', PARAM_TEXT);
$sessionid = optional_param('sessionid', 0, PARAM_INT);
$data = participant_progress_service::load($course);
$url = new moodle_url('/local/web3talents/participant_progress.php');
if ($sessionid && !isset($data['sessions'][$sessionid])) {
    // Bookmarks to a lecture from the old report now open the presentation overview.
    $previous = $DB->get_record('local_w3t_session', ['id' => $sessionid, 'courseid' => $course->id], 'id, name');
    if ($previous && participation_service::is_lecture_session($previous)) {
        redirect(new moodle_url($url, $q === '' ? [] : ['q' => $q]));
    }
    throw new moodle_exception('invalidparameter');
}
$PAGE->set_url($url, ['q' => $q, 'sessionid' => $sessionid]);
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('participant_progress', 'local_web3talents'));
$PAGE->set_heading(get_string('participant_progress', 'local_web3talents'));
$PAGE->set_cacheable(false);
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('participant_progress', 'local_web3talents'));
echo html_writer::link(new moodle_url('/local/web3talents/index.php'), '← Back to admin dashboard', ['class' => 'btn btn-secondary mb-3']);
if (!$data['sessions']) {
    echo html_writer::tag('p', 'No presentation sessions yet.');
    echo $OUTPUT->footer();
    return;
}
echo html_writer::tag('p', 'Participants: ' . count($data['rows']) . ' · Checked: ' . userdate(time()));
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false), 'class' => 'mb-4 d-flex flex-wrap gap-2']);
echo html_writer::tag('label', 'Search name or email', ['for' => 'progress-search']);
echo html_writer::empty_tag('input', ['id' => 'progress-search', 'name' => 'q', 'value' => $q, 'type' => 'search', 'class' => 'form-control w-auto']);
$options = [0 => 'All presentations'];
foreach ($data['sessions'] as $s) {
    $options[$s->id] = s($s->name) . ' · ' . userdate($s->sessiondate, get_string('strftimedate', 'langconfig'));
}
echo html_writer::select($options, 'sessionid', $sessionid, false, ['aria-label' => 'Presentation session', 'class' => 'form-select w-auto']);
echo html_writer::tag('button', 'Filter', ['class' => 'btn btn-primary', 'type' => 'submit']);
echo html_writer::end_tag('form');
$sessions = $sessionid ? [$sessionid => $data['sessions'][$sessionid]] : $data['sessions'];
echo html_writer::tag('p', 'Totals and averages include recorded scores across all presentations.');
$table = new html_table();
$table->head = ['Participant', 'Total points', 'Average / 6', 'Scores recorded'];
foreach ($sessions as $s) {
    $actionlink = html_writer::link(new moodle_url('/local/web3talents/mentor_grading.php', ['sessionid' => $s->id]), 'Open grading');
    $table->head[] = s($s->name) . '<br>' . userdate($s->sessiondate, get_string('strftimedate', 'langconfig')) . '<br>' . $actionlink;
}
foreach ($data['rows'] as $row) {
    $student = $row['student'];
    if ($q !== '' && !str_contains(core_text::strtolower(fullname($student) . ' ' . $student->email), core_text::strtolower($q))) { continue; }
    $cells = [s(fullname($student)) . '<br>' . s($student->email)];
    $cells[] = $row['total'] === null ? '—' : number_format($row['total'], 1);
    $cells[] = $row['average'] === null ? '—' : number_format($row['average'], 2);
    $cells[] = count($row['grades']);
    foreach ($sessions as $s) {
        $grade = $row['grades'][$s->id] ?? null;
        $cells[] = $grade === null ? '—' : number_format($grade, 1) . ' / 6';
    }
    $table->data[] = $cells;
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
if (!$table->data) { echo html_writer::tag('p', 'No participants match this search.'); }
echo $OUTPUT->footer();
