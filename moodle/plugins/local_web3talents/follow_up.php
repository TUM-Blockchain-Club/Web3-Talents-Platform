<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Read-only admin follow-up: unexcused absence counts, the review flag and mentor FLAG: notes.
 *
 * Nothing on this page unenrols, suspends or emails a participant.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_web3talents\local\follow_up_service;
use local_web3talents\local\participation_service;

admin_externalpage_setup('local_web3talents_follow_up');
$course = participation_service::get_configured_course();
require_capability('local/web3talents:manage', context_course::instance($course->id));
$flaggedonly = optional_param('flagged', 0, PARAM_BOOL);
$data = follow_up_service::load($course);
$url = new moodle_url('/local/web3talents/follow_up.php');
$threshold = follow_up_service::ABSENCE_FLAG_THRESHOLD;

$PAGE->set_url($url, $flaggedonly ? ['flagged' => 1] : []);
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('follow_up', 'local_web3talents'));
$PAGE->set_heading(get_string('follow_up', 'local_web3talents'));
$PAGE->set_cacheable(false);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('follow_up', 'local_web3talents'));
echo html_writer::link(new moodle_url('/local/web3talents/index.php'), '← Back to admin dashboard', ['class' => 'btn btn-secondary mb-3']);
echo html_writer::tag('p', get_string('follow_up_intro', 'local_web3talents', $threshold), ['class' => 'lead']);

$rows = $data['rows'];
$flagged = array_filter($rows, static fn(array $row): bool => $row['flagged']);
$withabsences = array_filter($rows, static fn(array $row): bool => (bool)$row['unexcused']);
echo html_writer::tag('p', get_string('follow_up_summary', 'local_web3talents', (object)[
    'flagged' => count($flagged),
    'withabsences' => count($withabsences),
    'total' => count($rows),
]));

echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false), 'class' => 'mb-3 form-check']);
echo html_writer::checkbox('flagged', 1, $flaggedonly, get_string('follow_up_flagged_only', 'local_web3talents'),
    ['id' => 'follow-up-flagged', 'class' => 'form-check-input']);
echo html_writer::tag('button', 'Filter', ['class' => 'btn btn-secondary btn-sm ms-2', 'type' => 'submit']);
echo html_writer::end_tag('form');

$shown = array_filter($rows, static fn(array $row): bool => $flaggedonly ? $row['flagged'] : ($row['unexcused'] || $row['excused']));
if (!$shown) {
    echo html_writer::tag('p', get_string('follow_up_none', 'local_web3talents'));
} else {
    $table = new html_table();
    $table->head = [
        get_string('student', 'local_web3talents'),
        get_string('follow_up_unexcused', 'local_web3talents'),
        get_string('follow_up_excused', 'local_web3talents'),
        get_string('follow_up_missed', 'local_web3talents'),
        get_string('follow_up_status', 'local_web3talents'),
    ];
    foreach ($shown as $row) {
        $student = $row['student'];
        $missed = [];
        foreach ($row['unexcused'] as $session) {
            $missed[] = html_writer::link(new moodle_url('/local/web3talents/participation.php', ['sessionid' => $session->id]),
                format_string($session->name)) . ' · ' . userdate($session->sessiondate, get_string('strftimedate', 'langconfig'));
        }
        $table->data[] = [
            s(fullname($student)) . '<br>' . s($student->email),
            count($row['unexcused']),
            count($row['excused']),
            $missed ? implode('<br>', $missed) : '—',
            $row['flagged']
                ? html_writer::span(get_string('follow_up_flag', 'local_web3talents', $threshold), 'badge bg-danger')
                : '—',
        ];
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
}

// Mentor concerns: notes the grading rubric asks mentors to prefix with "FLAG:".
$concerns = follow_up_service::load_flag_notes($course);
echo $OUTPUT->heading(get_string('follow_up_concerns', 'local_web3talents'), 3, 'mt-4');
echo html_writer::tag('p', get_string('follow_up_concerns_intro', 'local_web3talents'));
if (!$concerns) {
    echo html_writer::tag('p', get_string('follow_up_concerns_none', 'local_web3talents'));
} else {
    $authors = $DB->get_records_list('user', 'id', array_unique(array_column($concerns, 'authorid')));
    $concerntable = new html_table();
    $concerntable->head = [
        get_string('student', 'local_web3talents'),
        get_string('session', 'local_web3talents'),
        get_string('follow_up_concern_note', 'local_web3talents'),
        get_string('follow_up_concern_by', 'local_web3talents'),
    ];
    foreach ($concerns as $concern) {
        $student = $concern['student'];
        $session = $concern['session'];
        $page = $concern['source'] === 'grading' ? '/local/web3talents/mentor_grading.php' : '/local/web3talents/participation.php';
        $author = $authors[$concern['authorid']] ?? null;
        $concerntable->data[] = [
            s(fullname($student)) . '<br>' . s($student->email),
            html_writer::link(new moodle_url($page, ['sessionid' => $session->id]), format_string($session->name))
                . '<br>' . get_string('follow_up_source_' . $concern['source'], 'local_web3talents')
                . ' · ' . userdate($session->sessiondate, get_string('strftimedate', 'langconfig')),
            nl2br(s($concern['text'])),
            $author ? s(fullname($author)) : '—',
        ];
    }
    echo html_writer::div(html_writer::table($concerntable), 'table-responsive');
}
echo $OUTPUT->footer();
