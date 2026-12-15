<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Attendance and participation tracking page.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/local/web3talents/lib.php');

use local_web3talents\local\participation_service;
use local_web3talents\local\mentor_room_access;

$course = participation_service::get_configured_course();
require_login();

$coursecontext = context_course::instance($course->id);
require_capability('local/web3talents:manageparticipation', $coursecontext);

// Keep the admin's weekly workflow outside the course-content navigation, while
// preserving the existing course-facing entry point for attendance-taking mentors.
$isprogramadmin = has_capability('local/web3talents:manage', $coursecontext);
if ($isprogramadmin) {
    admin_externalpage_setup('local_web3talents_participation');
} else {
    require_login($course);
}

$url = new moodle_url('/local/web3talents/participation.php');
$action = optional_param('action', '', PARAM_ALPHAEXT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    try {
        if ($action === 'createsession' || $action === 'updatesession') {
            require_capability('local/web3talents:manage', $coursecontext);
            $name = required_param('sessionname', PARAM_TEXT);
            $dateinput = required_param('sessiondate', PARAM_RAW_TRIMMED);
            $notes = optional_param('sessionnotes', '', PARAM_TEXT);
            $sessiondate = strtotime($dateinput);
            if ($sessiondate === false || $sessiondate <= 0) {
                throw new moodle_exception('error_invalid_session_date', 'local_web3talents', '', s($dateinput));
            }

            if ($action === 'updatesession') {
                $editsessionid = required_param('sessionid', PARAM_INT);
                $editsession = $DB->get_record('local_w3t_session', ['id' => $editsessionid, 'courseid' => $course->id], '*', IGNORE_MISSING);
                if (!$editsession) {
                    throw new moodle_exception('error_unknown_session', 'local_web3talents');
                }
                participation_service::update_session($editsessionid, $name, $sessiondate, $notes, (int)$USER->id);
                redirect(
                    new moodle_url($url, ['sessionid' => $editsessionid]),
                    get_string('participation_session_saved', 'local_web3talents'),
                    null,
                    \core\output\notification::NOTIFY_SUCCESS
                );
            }

            participation_service::create_session((int)$course->id, $name, $sessiondate, $notes, (int)$USER->id);
            redirect($url, get_string('participation_session_saved', 'local_web3talents'), null, \core\output\notification::NOTIFY_SUCCESS);
        }

        if ($action === 'saveattendance') {
            $sessionid = required_param('sessionid', PARAM_INT);
            if (!$DB->record_exists('local_w3t_session', ['id' => $sessionid, 'courseid' => $course->id])) {
                throw new moodle_exception('error_unknown_session', 'local_web3talents');
            }
            $students = mentor_room_access::attendance_students($sessionid, (int)$USER->id);
            $statuses = required_param_array('status', PARAM_ALPHA);
            $notes = optional_param_array('notes', [], PARAM_TEXT);
            if (array_diff_key($statuses, $students) || array_diff_key($notes, $students)) {
                throw new moodle_exception('error_not_assigned_room', 'local_web3talents');
            }
            $rows = [];
            $existing = participation_service::get_attendance_by_user($sessionid);
            foreach ($students as $student) {
                $userid = (int)$student->id;
                if (empty($statuses[$userid])) {
                    continue; // Unrecorded is not absent.
                }
                $old = $existing[$userid] ?? null;
                if ($old && $old->status === $statuses[$userid]
                        && (string)$old->notes === trim($notes[$userid] ?? '')) {
                    continue; // Do not turn unchanged automatic rows into manual overrides.
                }
                $rows[$userid] = [
                    'status' => $statuses[$userid] ?? participation_service::ATTENDANCE_ABSENT,
                    'notes' => $notes[$userid] ?? '',
                ];
            }
            participation_service::save_attendance_bulk($sessionid, $rows, (int)$USER->id);
            redirect(new moodle_url($url, ['sessionid' => $sessionid]), get_string('attendance_saved', 'local_web3talents'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } catch (Throwable $exception) {
        redirect($url, $exception->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$sessions = participation_service::get_sessions((int)$course->id);
$selectedsessionid = optional_param('sessionid', 0, PARAM_INT);
$unknownsession = $selectedsessionid && !isset($sessions[$selectedsessionid]);
if ((!$selectedsessionid || $unknownsession) && $sessions) {
    $selectedsessionid = (int)reset($sessions)->id;
}
$selectedsession = isset($sessions[$selectedsessionid]) ? $sessions[$selectedsessionid] : null;
$students = $selectedsession ? mentor_room_access::attendance_students((int)$selectedsession->id, (int)$USER->id) : [];
$attendance = $selectedsession ? participation_service::get_attendance_by_user((int)$selectedsession->id) : [];
$availability = $selectedsession ? participation_service::get_availability_by_user((int)$selectedsession->id) : [];
$mentors = participation_service::get_mentors($course);

$PAGE->set_url($url);
$PAGE->set_context($isprogramadmin ? context_system::instance() : $coursecontext);
$PAGE->set_title(get_string('participation', 'local_web3talents'));
$PAGE->set_heading(get_string('participation', 'local_web3talents'));

echo $OUTPUT->header();
echo html_writer::tag('p', get_string('participation_intro', 'local_web3talents'), ['class' => 'lead']);
if ($unknownsession) {
    echo $OUTPUT->notification(get_string('error_unknown_session', 'local_web3talents'), \core\output\notification::NOTIFY_WARNING);
}

echo local_web3talents_action_bar([
    [
        'url' => new moodle_url('/local/web3talents/index.php'),
        'label' => get_string('pluginname', 'local_web3talents'),
        'capability' => 'local/web3talents:manage',
        'context' => local_web3talents_admin_context(),
    ],
    [
        'url' => new moodle_url('/local/web3talents/mentor_availability.php'),
        'label' => get_string('mentor_availability', 'local_web3talents'),
        'capability' => 'local/web3talents:manageownavailability',
        'context' => $coursecontext,
    ],
    [
        'url' => new moodle_url('/local/web3talents/mentor_grading.php'),
        'label' => get_string('mentor_grading', 'local_web3talents'),
        'capability' => ['local/web3talents:assignroommentors', 'local/web3talents:gradeassignedroom'],
        'context' => $coursecontext,
    ],
]);

if ($isprogramadmin) {
echo $OUTPUT->box_start('generalbox mb-4');
echo $OUTPUT->heading(get_string('create_session', 'local_web3talents'), 3);
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'row g-2']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'createsession']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::div(
    html_writer::label(get_string('session_name', 'local_web3talents'), 'sessionname') .
    html_writer::empty_tag('input', ['id' => 'sessionname', 'name' => 'sessionname', 'type' => 'text', 'class' => 'form-control', 'value' => 'Live session ' . \local_web3talents\local\display_date::date(time())]),
    'col-md-4'
);
echo html_writer::div(
    html_writer::label(get_string('session_date', 'local_web3talents'), 'sessiondate') .
    html_writer::empty_tag('input', ['id' => 'sessiondate', 'name' => 'sessiondate', 'type' => 'datetime-local', 'class' => 'form-control', 'value' => userdate(time(), '%Y-%m-%dT%H:%M')]),
    'col-md-3'
);
echo html_writer::div(
    html_writer::label(get_string('notes', 'local_web3talents'), 'sessionnotes') .
    html_writer::empty_tag('input', ['id' => 'sessionnotes', 'name' => 'sessionnotes', 'type' => 'text', 'class' => 'form-control']),
    'col-md-3'
);
echo html_writer::div(
    html_writer::tag('button', get_string('create_session', 'local_web3talents'), ['type' => 'submit', 'class' => 'btn btn-primary mt-4']),
    'col-md-2'
);
echo html_writer::end_tag('form');
echo $OUTPUT->box_end();
}

if (!$sessions) {
    echo $OUTPUT->notification(get_string('no_sessions', 'local_web3talents'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$sessionoptions = [];
foreach ($sessions as $session) {
    $sessionoptions[(int)$session->id] = format_string($session->name) . ' - ' . \local_web3talents\local\display_date::datetime((int)$session->sessiondate);
}
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false), 'class' => 'mb-3']);
echo html_writer::label(get_string('select_session', 'local_web3talents'), 'sessionid', false, ['class' => 'me-2']);
echo html_writer::select($sessionoptions, 'sessionid', $selectedsessionid, false, ['id' => 'sessionid', 'class' => 'form-select d-inline-block w-auto me-2']);
echo html_writer::tag('button', get_string('view'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');

if ($selectedsession) {
    echo $OUTPUT->heading(format_string($selectedsession->name), 3);

    // Explicit edit path: Create above only ever inserts.
    if ($isprogramadmin) {
    echo $OUTPUT->box_start('generalbox mb-4');
    echo $OUTPUT->heading(get_string('edit_session', 'local_web3talents'), 4);
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'row g-2']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'updatesession']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sessionid', 'value' => $selectedsession->id]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::div(
        html_writer::label(get_string('session_name', 'local_web3talents'), 'editsessionname') .
        html_writer::empty_tag('input', ['id' => 'editsessionname', 'name' => 'sessionname', 'type' => 'text', 'class' => 'form-control', 'value' => $selectedsession->name]),
        'col-md-4'
    );
    echo html_writer::div(
        html_writer::label(get_string('session_date', 'local_web3talents'), 'editsessiondate') .
        html_writer::empty_tag('input', ['id' => 'editsessiondate', 'name' => 'sessiondate', 'type' => 'datetime-local', 'class' => 'form-control', 'value' => userdate($selectedsession->sessiondate, '%Y-%m-%dT%H:%M')]),
        'col-md-3'
    );
    echo html_writer::div(
        html_writer::label(get_string('notes', 'local_web3talents'), 'editsessionnotes') .
        html_writer::empty_tag('input', ['id' => 'editsessionnotes', 'name' => 'sessionnotes', 'type' => 'text', 'class' => 'form-control', 'value' => $selectedsession->notes]),
        'col-md-3'
    );
    echo html_writer::div(
        html_writer::tag('button', get_string('savechanges'), ['type' => 'submit', 'class' => 'btn btn-secondary mt-4']),
        'col-md-2'
    );
    echo html_writer::end_tag('form');
    echo $OUTPUT->box_end();

    $mentoritems = [];
    foreach ($mentors as $mentor) {
        $record = $availability[(int)$mentor->id] ?? null;
        $label = $record ? participation_service::availability_statuses()[$record->availability] : get_string('availability_status_unknown', 'local_web3talents');
        $mentoritems[] = fullname($mentor) . ': ' . $label;
    }
    if ($mentoritems) {
        echo html_writer::tag('p', get_string('mentor_availability_summary', 'local_web3talents') . ' ' . s(implode('; ', $mentoritems)));
    }

    echo html_writer::link(new moodle_url('/local/web3talents/zoom_attendance.php', ['sessionid' => $selectedsession->id]),
        'Zoom attendance and unmatched attendees', ['class' => 'btn btn-secondary mb-3']);
    }
    if (!$students) {
        echo $OUTPUT->notification(get_string('attendance_no_assigned_students', 'local_web3talents'),
            \core\output\notification::NOTIFY_INFO);
        echo $OUTPUT->footer();
        exit;
    }
    $zoomtotals = \local_web3talents\local\zoom_attendance_service::totals((int)$selectedsession->id);
    // Program admins see who has reached the unexcused-absence threshold; mentors do not.
    $flaggedusers = $isprogramadmin
        ? array_flip(\local_web3talents\local\follow_up_service::flagged_user_ids($course)) : [];
    $flaglabel = get_string('follow_up_flag', 'local_web3talents',
        \local_web3talents\local\follow_up_service::ABSENCE_FLAG_THRESHOLD);
    $statuses = ['' => 'Not recorded'] + participation_service::attendance_statuses();
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'saveattendance']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sessionid', 'value' => $selectedsession->id]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $table = new html_table();
    $table->head = [
        get_string('student', 'local_web3talents'),
        get_string('email', 'local_web3talents'),
        get_string('attendance_status', 'local_web3talents'),
        get_string('attendance_notes', 'local_web3talents'),
        'Zoom time / record source',
    ];
    foreach ($students as $student) {
        $record = $attendance[(int)$student->id] ?? null;
        $table->data[] = [
            s(fullname($student)) . (isset($flaggedusers[(int)$student->id])
                ? ' ' . html_writer::link(new moodle_url('/local/web3talents/follow_up.php', ['flagged' => 1]),
                    $flaglabel, ['class' => 'badge bg-danger']) : ''),
            s($student->email),
            html_writer::select($record ? participation_service::attendance_statuses() : $statuses,
                "status[{$student->id}]", $record->status ?? '', false, ['class' => 'form-select']),
            html_writer::empty_tag('input', ['name' => "notes[{$student->id}]", 'type' => 'text', 'class' => 'form-control', 'value' => $record->notes ?? '']),
            (isset($zoomtotals[$student->id]) ? round($zoomtotals[$student->id] / 60, 1) . ' min' : 'No Zoom match')
                . ($record ? ' / ' . s($record->source ?? 'manual') : ''),
        ];
    }
    echo html_writer::table($table);
    echo html_writer::tag('button', get_string('save_attendance', 'local_web3talents'), ['type' => 'submit', 'class' => 'btn btn-primary']);
    echo html_writer::end_tag('form');
}

echo $OUTPUT->footer();
