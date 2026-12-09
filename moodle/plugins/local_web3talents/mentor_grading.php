<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Presentation-week mentor grading page.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/web3talents/lib.php');

use local_web3talents\local\mentor_grading_service;
use local_web3talents\local\participation_service;
use local_web3talents\local\room_assignment_service;

$course = participation_service::get_configured_course();
require_login($course);

$coursecontext = context_course::instance($course->id);
$canassign = has_capability('local/web3talents:manage', $coursecontext)
    && has_capability('local/web3talents:assignroommentors', $coursecontext);
$cangrade = has_capability('local/web3talents:gradeassignedroom', $coursecontext);
$canattendance = has_capability('local/web3talents:manageparticipation', $coursecontext);
if (!$canassign && !$cangrade) {
    require_capability('local/web3talents:gradeassignedroom', $coursecontext);
}

$url = new moodle_url('/local/web3talents/mentor_grading.php');
$action = optional_param('action', '', PARAM_ALPHAEXT);

$sessions = participation_service::get_mentor_sessions((int)$course->id);
$result = room_assignment_service::get_latest_result_for_course((int)$course->id);
$requestedresultid = optional_param('resultid', 0, PARAM_INT);
if ($canassign && $requestedresultid) {
    $result = $DB->get_record('local_w3t_room_result', ['id' => $requestedresultid, 'courseid' => $course->id]) ?: $result;
}
$defaultsessionid = \local_web3talents\local\room_mentor_service::default_session_id((int)$course->id, $result);
$defaultresultid = $result ? (int)$result->id : 0;

/**
 * Resolve a requested session id, falling back to the default when it is not ours.
 *
 * @param array $sessions Sessions for this course, keyed by id.
 * @param int $requested Requested session id.
 * @param int $default Default session id.
 * @return array [resolved id, whether the requested id was rejected]
 */
function web3t_grading_resolve_id(array $sessions, int $requested, int $default): array {
    if ($requested && !isset($sessions[$requested])) {
        return [$default, true];
    }
    return [$requested ?: $default, false];
}

[$sessionid, $unknownsession] = web3t_grading_resolve_id($sessions, optional_param('sessionid', 0, PARAM_INT), $defaultsessionid);
if (!$canassign) {
    \local_web3talents\local\mentor_room_access::require_mentor((int)$course->id, (int)$USER->id,
        'local/web3talents:gradeassignedroom');
    $defaultresultid = $sessionid ? \local_web3talents\local\mentor_room_access::session_result_id($sessionid) : 0;
}

$resultid = optional_param('resultid', 0, PARAM_INT);
$unknownresult = false;
if ($resultid && !$DB->record_exists('local_w3t_room_result', ['id' => $resultid, 'courseid' => $course->id])) {
    $resultid = $defaultresultid;
    $unknownresult = true;
} else if (!$resultid) {
    $resultid = $defaultresultid;
}
// Mentors cannot select an obsolete allocation or another session's result by URL.
if (!$canassign && $resultid !== $defaultresultid) {
    $resultid = $defaultresultid;
    $unknownresult = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    try {
        $sessionid = required_param('sessionid', PARAM_INT);
        $resultid = required_param('resultid', PARAM_INT);
        if (!isset($sessions[$sessionid])) {
            throw new moodle_exception('error_unknown_session', 'local_web3talents');
        }
        if (!$DB->record_exists('local_w3t_room_result', ['id' => $resultid, 'courseid' => $course->id])) {
            throw new moodle_exception('error_unknown_room_result', 'local_web3talents');
        }

        if ($action === 'assignmentor') {
            require_capability('local/web3talents:manage', $coursecontext);
            require_capability('local/web3talents:assignroommentors', $coursecontext);
            $roomid = required_param('roomid', PARAM_INT);
            $mentorid = required_param('mentorid', PARAM_INT);
            mentor_grading_service::assign_mentor($sessionid, $resultid, $roomid, $mentorid, (int)$USER->id);
            redirect(new moodle_url($url, ['sessionid' => $sessionid, 'resultid' => $resultid]), get_string('mentor_room_assignment_saved', 'local_web3talents'), null, \core\output\notification::NOTIFY_SUCCESS);
        }

        if ($action === 'savegrades') {
            require_capability('local/web3talents:gradeassignedroom', $coursecontext);
            $roomid = required_param('roomid', PARAM_INT);
            $assignments = mentor_grading_service::get_assignments_by_room($sessionid, $resultid);
            $assignment = $assignments[$roomid] ?? null;
            if (!$canassign && (!$assignment || (int)$assignment->mentorid !== (int)$USER->id)) {
                throw new moodle_exception('error_not_assigned_room', 'local_web3talents');
            }

            $grades = required_param_array('grade', PARAM_RAW_TRIMMED);
            $notes = optional_param_array('notes', [], PARAM_TEXT);
            $rows = [];
            foreach ($grades as $userid => $grade) {
                $rows[(int)$userid] = [
                    'grade' => $grade === '-1' ? null : mentor_grading_service::normalise_grade($grade),
                    'notes' => $notes[$userid] ?? '',
                ];
            }
            $statuses = optional_param_array('attendance', [], PARAM_ALPHA);
            mentor_grading_service::save_grades_and_attendance($sessionid, $resultid, $roomid, $rows,
                $statuses, (int)$USER->id);
            redirect(new moodle_url($url, ['sessionid' => $sessionid, 'resultid' => $resultid]),
                get_string($canattendance ? 'mentor_grades_attendance_saved' : 'mentor_grades_saved', 'local_web3talents'),
                null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } catch (Throwable $exception) {
        redirect(new moodle_url($url, ['sessionid' => $sessionid, 'resultid' => $resultid]), $exception->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$PAGE->set_url($url);
$PAGE->set_context($coursecontext);
$PAGE->set_title(get_string('mentor_grading', 'local_web3talents'));
$PAGE->set_heading(get_string('mentor_grading', 'local_web3talents'));
$PAGE->requires->js(new moodle_url('/local/web3talents/mentor_grading.js'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('mentor_grading', 'local_web3talents'));
echo html_writer::tag('p', get_string('mentor_grading_intro', 'local_web3talents'), ['class' => 'lead']);
if ($canassign) {
    echo html_writer::tag('p', get_string('mentor_grading_admin_help', 'local_web3talents'));
}
echo html_writer::div(get_string('mentor_grading_rubric', 'local_web3talents'), 'card card-body mb-4');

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
        'url' => new moodle_url('/local/web3talents/room_assignments.php'),
        'label' => get_string('room_assignments', 'local_web3talents'),
        'capability' => 'local/web3talents:manage',
        'context' => local_web3talents_admin_context(),
    ],
]);

if ($unknownsession) {
    echo $OUTPUT->notification(get_string('error_unknown_session', 'local_web3talents'), \core\output\notification::NOTIFY_WARNING);
}
if ($unknownresult) {
    echo $OUTPUT->notification(get_string('error_unknown_room_result', 'local_web3talents'), \core\output\notification::NOTIFY_WARNING);
}

if (!$sessions || !$sessionid) {
    echo $OUTPUT->notification(get_string('no_sessions', 'local_web3talents'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}
$sessionoptions = [];
foreach ($sessions as $session) {
    $sessionoptions[(int)$session->id] = format_string($session->name) . ' - ' . userdate($session->sessiondate, get_string('strftimedatetimeshort'));
}
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false), 'class' => 'mb-3']);
echo html_writer::label(get_string('select_session', 'local_web3talents'), 'sessionid', false, ['class' => 'me-2']);
echo html_writer::select($sessionoptions, 'sessionid', $sessionid, false, ['id' => 'sessionid', 'class' => 'form-select d-inline-block w-auto me-2']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'resultid', 'value' => $resultid]);
echo html_writer::tag('button', get_string('view'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');

if (!$resultid) {
    echo $OUTPUT->notification(get_string('grading_preparation_help', 'local_web3talents'), \core\output\notification::NOTIFY_INFO);
    echo html_writer::link(new moodle_url('/local/web3talents/mentor_availability.php'),
        get_string('mentor_availability', 'local_web3talents'), ['class'=>'btn btn-secondary']);
    echo $OUTPUT->footer();
    exit;
}

$state = room_assignment_service::get_result_state($resultid);
if (!empty($state['result']->sessionid) && (int)$state['result']->sessionid !== $sessionid) {
    echo $OUTPUT->notification(get_string('room_mentor_wrong_session', 'local_web3talents'),
        \core\output\notification::NOTIFY_WARNING);
    echo html_writer::link(new moodle_url($url, ['sessionid' => $state['result']->sessionid, 'resultid' => $resultid]),
        get_string('select_session', 'local_web3talents'), ['class' => 'btn btn-secondary']);
    echo $OUTPUT->footer();
    exit;
}
$assignments = mentor_grading_service::get_assignments_by_room($sessionid, $resultid);
$grades = mentor_grading_service::get_grades_by_user($sessionid, $resultid);
$attendance = participation_service::get_attendance_by_user($sessionid);
$attendancestudents = $canattendance
    ? \local_web3talents\local\mentor_room_access::attendance_students($sessionid, (int)$USER->id) : [];
$mentors = participation_service::get_mentors($course);
$mentoroptions = [0 => get_string('unassigned', 'local_web3talents')];
foreach ($mentors as $mentor) {
    $mentoroptions[(int)$mentor->id] = fullname($mentor);
}

if ($canassign) {
    echo $OUTPUT->box_start('generalbox mb-4');
    echo $OUTPUT->heading(get_string('mentor_room_assignments_admin', 'local_web3talents'), 3);
    echo html_writer::tag('p', s($sessions[$sessionid]->name) . ' · ' . userdate($sessions[$sessionid]->sessiondate),
        ['class' => 'fw-bold']);
    $assignmenttable = new html_table();
    $assignmenttable->head = [
        get_string('room', 'local_web3talents'),
        get_string('mentor', 'local_web3talents'),
        get_string('actions', 'local_web3talents'),
    ];
    foreach ($state['rooms'] as $roomstate) {
        $roomid = (int)$roomstate['room']->id;
        $assignment = $assignments[$roomid] ?? null;
        $form = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-flex gap-2']) .
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'assignmentor']) .
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sessionid', 'value' => $sessionid]) .
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'resultid', 'value' => $resultid]) .
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'roomid', 'value' => $roomid]) .
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
            html_writer::select($mentoroptions, 'mentorid', $assignment->mentorid ?? 0, false, ['class' => 'form-select']) .
            html_writer::tag('button', get_string('savechanges'), ['type' => 'submit', 'class' => 'btn btn-secondary btn-sm']) .
            html_writer::end_tag('form');
        $assignmenttable->data[] = [
            s($roomstate['room']->roomname),
            $assignment && isset($mentors[(int)$assignment->mentorid]) ? fullname($mentors[(int)$assignment->mentorid]) : get_string('unassigned', 'local_web3talents'),
            $form,
        ];
    }
    echo html_writer::table($assignmenttable);
    echo $OUTPUT->box_end();
}

$visiblerooms = $canassign ? $state['rooms'] : mentor_grading_service::rooms_for_mentor($state, $assignments, (int)$USER->id);
if (!$visiblerooms) {
    echo $OUTPUT->notification(get_string('no_assigned_mentor_room', 'local_web3talents'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$gradeoptions = [-1 => get_string('not_graded', 'local_web3talents')];
for ($halfpoints = mentor_grading_service::MIN_GRADE * 2; $halfpoints <= mentor_grading_service::MAX_GRADE * 2; $halfpoints++) {
    $value = number_format($halfpoints / 2, 1, '.', '');
    $gradeoptions[$value] = rtrim(rtrim($value, '0'), '.');
}

foreach ($visiblerooms as $roomstate) {
    $roomid = (int)$roomstate['room']->id;
    $assignment = $assignments[$roomid] ?? null;
    echo $OUTPUT->box_start('generalbox mb-4');
    echo $OUTPUT->heading(s($roomstate['room']->roomname), 3);
    echo html_writer::tag('p', get_string('assigned_mentor', 'local_web3talents') . ' ' .
        ($assignment && isset($mentors[(int)$assignment->mentorid]) ? fullname($mentors[(int)$assignment->mentorid]) : get_string('unassigned', 'local_web3talents')));

    $studentrows = [];
    foreach ($roomstate['assignments'] as $roomgroup) {
        foreach ($roomgroup['members'] as $member) {
            $studentrows[(int)$member->id] = [
                'user' => $member,
                'topic' => $roomgroup['topic'] ? $roomgroup['topic']->name : get_string('none'),
                'group' => $roomgroup['pgroup']->name,
            ];
        }
    }

    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'savegrades']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sessionid', 'value' => $sessionid]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'resultid', 'value' => $resultid]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'roomid', 'value' => $roomid]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);

    $table = new html_table();
    $table->head = [
        get_string('student', 'local_web3talents'),
        get_string('email', 'local_web3talents'),
        get_string('topic', 'local_web3talents'),
        get_string('partner_group', 'local_web3talents'),
        get_string('attendance_status', 'local_web3talents'),
        get_string('presentation_grade', 'local_web3talents'),
        get_string('mentor_notes', 'local_web3talents'),
    ];
    foreach ($studentrows as $userid => $row) {
        $grade = $grades[$userid] ?? null;
        $attendancerecord = $attendance[$userid] ?? null;
        $attendanceoptions = participation_service::attendance_statuses();
        if (!$attendancerecord) {
            $attendanceoptions = ['' => get_string('attendance_unrecorded', 'local_web3talents')] + $attendanceoptions;
        }
        $table->data[] = [
            fullname($row['user']),
            s($row['user']->email),
            format_string($row['topic']),
            format_string($row['group']),
            isset($attendancestudents[$userid])
                ? html_writer::select($attendanceoptions, "attendance[{$userid}]", $attendancerecord->status ?? '',
                    false, ['class' => 'form-select', 'aria-label' => get_string('attendance_status', 'local_web3talents') . ': ' . fullname($row['user'])])
                : s($attendanceoptions[$attendancerecord->status ?? ''] ?? get_string('attendance_unrecorded', 'local_web3talents')),
            html_writer::select($gradeoptions, "grade[{$userid}]", $grade ? number_format((float)$grade->grade, 1, '.', '') : -1, false, ['class' => 'form-select', 'aria-label' => get_string('presentation_grade', 'local_web3talents') . ': ' . fullname($row['user'])]),
            html_writer::empty_tag('input', ['name' => "notes[{$userid}]", 'type' => 'text', 'class' => 'form-control',
                'aria-label' => get_string('mentor_notes', 'local_web3talents') . ': ' . fullname($row['user']),
                'value' => $grade->notes ?? '']),
        ];
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive');
    echo html_writer::tag('button', get_string($canattendance ? 'save_grades_attendance' : 'save_grades', 'local_web3talents'),
        ['type' => 'submit', 'class' => 'btn btn-primary']);
    echo html_writer::end_tag('form');
    echo $OUTPUT->box_end();
}

echo $OUTPUT->footer();
