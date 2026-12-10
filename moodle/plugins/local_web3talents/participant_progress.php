<?php
/** Admin overview: no writes, messages or automatic attendance decisions. */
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
if ($sessionid && !isset($data['sessions'][$sessionid])) {
    throw new moodle_exception('invalidparameter');
}
$url = new moodle_url('/local/web3talents/participant_progress.php');
$PAGE->set_url($url, ['q' => $q, 'sessionid' => $sessionid]);
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('participant_progress', 'local_web3talents'));
$PAGE->set_heading(get_string('participant_progress', 'local_web3talents'));
$PAGE->set_cacheable(false);
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('participant_progress', 'local_web3talents'));
echo html_writer::link(new moodle_url('/local/web3talents/index.php'), '← Back to admin dashboard', ['class' => 'btn btn-secondary mb-3']);
echo html_writer::tag('p', 'Participants: ' . count($data['rows']) . ' · Checked: ' . userdate(time()));
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false), 'class' => 'mb-4 d-flex flex-wrap gap-2']);
echo html_writer::tag('label', 'Search name or email', ['for' => 'progress-search']);
echo html_writer::empty_tag('input', ['id' => 'progress-search', 'name' => 'q', 'value' => $q, 'type' => 'search', 'class' => 'form-control w-auto']);
$options = [0 => 'All sessions'];
foreach ($data['sessions'] as $s) {
    $options[$s->id] = s($s->name) . ' · ' . userdate($s->sessiondate, get_string('strftimedate', 'langconfig'));
}
echo html_writer::select($options, 'sessionid', $sessionid, false, ['aria-label' => 'Session', 'class' => 'form-select w-auto']);
echo html_writer::tag('button', 'Filter', ['class' => 'btn btn-primary', 'type' => 'submit']);
echo html_writer::end_tag('form');
$sessions = $sessionid ? [$sessionid => $data['sessions'][$sessionid]] : $data['sessions'];
echo $OUTPUT->heading('Zoom attendance review', 3);
echo html_writer::tag('p', 'Review unmatched Zoom records before crediting attendance.');
$review = new html_table();
$review->head = ['Session', 'Imported records', 'Needs identity review', 'Actions'];
foreach ($sessions as $s) {
    $z = $data['zoom'][$s->id];
    if (!$z->records && !$sessionid) { continue; }
    $review->data[] = [s($s->name), (int)$z->records, (int)$z->pending,
        html_writer::link(new moodle_url('/local/web3talents/zoom_attendance.php', ['sessionid' => $s->id]), 'Review Zoom records') . ' · ' .
        html_writer::link(new moodle_url('/local/web3talents/participation.php', ['sessionid' => $s->id]), 'Manage attendance')];
}
echo $review->data ? html_writer::table($review) : html_writer::tag('p', 'No Zoom records imported for these sessions yet.');
echo $OUTPUT->heading('Participant overview', 3);
$presentations = array_filter($sessions, static fn($s) => !participation_service::is_lecture_session($s));
if ($presentations) {
    echo html_writer::tag('p', 'Averages include recorded presentation scores only. Lectures count for attendance.');
}
$table = new html_table();
$table->head = $presentations ? ['Participant', 'Average / 6', 'Scores recorded'] : ['Participant'];
foreach ($sessions as $s) {
    $actionlink = isset($presentations[$s->id])
        ? html_writer::link(new moodle_url('/local/web3talents/mentor_grading.php', ['sessionid' => $s->id]), 'Open grading')
        : html_writer::link(new moodle_url('/local/web3talents/participation.php', ['sessionid' => $s->id]), 'Manage attendance');
    $table->head[] = s($s->name) . '<br>' . userdate($s->sessiondate, get_string('strftimedate', 'langconfig')) . '<br>' . $actionlink;
}
$statuses = participation_service::attendance_statuses();
foreach ($data['rows'] as $row) {
    $student = $row['student'];
    if ($q !== '' && !str_contains(core_text::strtolower(fullname($student) . ' ' . $student->email), core_text::strtolower($q))) { continue; }
    $cells = [s(fullname($student)) . '<br>' . s($student->email)];
    if ($presentations) {
        $cells[] = $row['average'] === null ? '—' : number_format($row['average'], 2);
        $cells[] = count($row['grades']);
    }
    foreach ($sessions as $s) {
        $status = $row['attendance'][$s->id] ?? '';
        $cell = s($statuses[$status] ?? 'Not recorded');
        if (isset($presentations[$s->id])) {
            $grade = $row['grades'][$s->id] ?? null;
            $cell .= '<br>Score: ' . ($grade === null ? '—' : number_format($grade, 1) . ' / 6');
        }
        $cells[] = $cell;
    }
    $table->data[] = $cells;
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
if (!$table->data) { echo html_writer::tag('p', 'No participants match this search.'); }
echo $OUTPUT->footer();
