<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Admin page for hidden room generation and manual movement.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/local/web3talents/lib.php');

use local_web3talents\local\room_assignment_service;
use local_web3talents\local\topic_round_service;
use local_web3talents\local\room_mentor_service;
use local_web3talents\local\mentor_grading_service;

admin_externalpage_setup('local_web3talents_room_assignments');

$context = context_system::instance();
$course = topic_round_service::get_configured_course();
$coursecontext = context_course::instance($course->id);
require_capability('local/web3talents:manage', $coursecontext);
$url = new moodle_url('/local/web3talents/room_assignments.php');
$action = optional_param('action', '', PARAM_ALPHAEXT);
$selectedroundid = optional_param('roundid', 0, PARAM_INT);

if ($_SERVER['REQUEST_METHOD'] === 'GET' && in_array($action, ['downloadzoomcsv', 'downloadinternal'], true)) {
    require_sesskey();
    require_capability('local/web3talents:downloadzoomcsv', $coursecontext);

    $resultid = required_param('resultid', PARAM_INT);
    if (!$DB->record_exists('local_w3t_room_result', ['id' => $resultid, 'courseid' => $course->id])) {
        redirect($url, get_string('error_unknown_room_result', 'local_web3talents'), null, \core\output\notification::NOTIFY_ERROR);
    }

    try {
        $exportstate = room_assignment_service::get_result_state($resultid);
        if ($action === 'downloadzoomcsv') {
            require_once($CFG->libdir . '/csvlib.class.php');
            $records = room_assignment_service::get_zoom_csv_rows($resultid, (int)$USER->id, $exportstate);
            $csv = csv_export_writer::print_array($records, 'comma', '"', true);
            send_file(
                $csv,
                room_assignment_service::get_zoom_csv_filename($resultid, $exportstate),
                0,
                0,
                true,
                true,
                'text/csv'
            );
        }

        $filepath = room_assignment_service::write_internal_excel_file($resultid, (int)$USER->id, $exportstate);
        send_file(
            $filepath,
            room_assignment_service::get_internal_excel_filename($resultid, $exportstate),
            0,
            0,
            false,
            true,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
    } catch (Throwable $exception) {
        redirect($url, $exception->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    try {
        if ($action === 'assignmentor') {
            $roundid = required_param('roundid', PARAM_INT);
            room_mentor_service::assign((int)$course->id, required_param('resultid', PARAM_INT), $roundid,
                required_param('roomid', PARAM_INT), required_param('mentorid', PARAM_INT), (int)$USER->id);
            redirect(new moodle_url($url, ['roundid' => $roundid, 'showdetails' => 1]),
                get_string('mentor_room_assignment_saved', 'local_web3talents'), null,
                \core\output\notification::NOTIFY_SUCCESS);
        }
        if ($action === 'autoassignmentors') {
            $resultid = required_param('resultid', PARAM_INT);
            $roundid = required_param('roundid', PARAM_INT);
            $counts = room_mentor_service::fill_available((int)$course->id, $resultid, $roundid, (int)$USER->id);
            redirect(new moodle_url($url, ['roundid' => $roundid, 'showdetails' => 1]),
                get_string('mentor_rooms_auto_assigned', 'local_web3talents', $counts), null,
                \core\output\notification::NOTIFY_SUCCESS);
        }

        if ($action === 'generate') {
            require_capability('local/web3talents:managerooms', $coursecontext);
            $roundid = required_param('roundid', PARAM_INT);
            $roomcount = max(1, required_param('roomcount', PARAM_INT));
            $sessionid = required_param('sessionid', PARAM_INT);
            room_mentor_service::validate_session($sessionid, (int)$course->id);
            $confirmdiscard = optional_param('confirmdiscardgrades', 0, PARAM_BOOL);
            if (!$DB->record_exists('local_w3t_round', ['id' => $roundid, 'courseid' => $course->id])) {
                throw new moodle_exception('error_unknown_topic_round', 'local_web3talents');
            }

            $gradecount = room_assignment_service::count_result_grades($roundid);
            if ($gradecount > 0 && !$confirmdiscard) {
                $PAGE->set_url($url);
                $PAGE->set_context($context);
                $PAGE->set_title(get_string('room_assignments', 'local_web3talents'));
                $PAGE->set_heading(get_string('room_assignments', 'local_web3talents'));
                $continue = new \core\output\single_button(
                    new moodle_url($url, [
                        'action' => 'generate',
                        'roundid' => $roundid,
                        'roomcount' => $roomcount,
                        'sessionid' => $sessionid,
                        'confirmdiscardgrades' => 1,
                        'sesskey' => sesskey(),
                    ]),
                    get_string('regenerate_rooms_discard_grades', 'local_web3talents'),
                    'post'
                );
                $cancel = new \core\output\single_button(
                    new moodle_url($url, ['roundid' => $roundid]),
                    get_string('cancel'),
                    'get'
                );
                echo $OUTPUT->header();
                echo $OUTPUT->confirm(
                    get_string('regenerate_rooms_confirm', 'local_web3talents', $gradecount),
                    $continue,
                    $cancel
                );
                echo $OUTPUT->footer();
                exit;
            }

            room_mentor_service::generate($roundid, $roomcount, $sessionid, (int)$USER->id, (bool)$confirmdiscard);
            redirect(new moodle_url($url, ['roundid' => $roundid]), get_string('rooms_generated', 'local_web3talents'), null, \core\output\notification::NOTIFY_SUCCESS);
        }

        if ($action === 'move') {
            require_capability('local/web3talents:managerooms', $coursecontext);
            $resultid = required_param('resultid', PARAM_INT);
            $roundid = required_param('roundid', PARAM_INT);
            $pgroupid = required_param('pgroupid', PARAM_INT);
            $targetroomid = required_param('targetroomid', PARAM_INT);
            if (!$DB->record_exists('local_w3t_room_result', ['id' => $resultid, 'courseid' => $course->id, 'roundid' => $roundid])) {
                throw new moodle_exception('error_unknown_room_result', 'local_web3talents');
            }
            room_assignment_service::move_group($resultid, $pgroupid, $targetroomid);
            redirect(new moodle_url($url, ['roundid' => $roundid, 'showdetails' => 1]), get_string('room_group_moved', 'local_web3talents'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } catch (Throwable $exception) {
        redirect($url, $exception->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$rounds = $DB->get_records('local_w3t_round', [
    'courseid' => $course->id,
    'status' => topic_round_service::STATUS_FINALIZED,
], 'id DESC');
if (!$selectedroundid && $rounds) {
    // Start with the newest finalized round, even if rooms are not generated yet.
    $selectedroundid = (int)reset($rounds)->id;
}

$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title(get_string('room_assignments', 'local_web3talents'));
$PAGE->set_heading(get_string('room_assignments', 'local_web3talents'));
$PAGE->requires->js(new moodle_url('/local/web3talents/room_assignments.js'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('room_assignments', 'local_web3talents'));
echo local_web3talents_action_bar([
    [
        'url' => new moodle_url('/local/web3talents/index.php'),
        'label' => get_string('pluginname', 'local_web3talents'),
        'capability' => 'local/web3talents:manage',
        'context' => $coursecontext,
    ],
    [
        'url' => new moodle_url('/local/web3talents/topic_rounds.php'),
        'label' => get_string('topic_rounds', 'local_web3talents'),
        'capability' => 'local/web3talents:manage',
        'context' => $coursecontext,
    ],
    [
        'url' => new moodle_url('/local/web3talents/mentor_grading.php'),
        'label' => get_string('mentor_grading', 'local_web3talents'),
        'capability' => ['local/web3talents:assignroommentors', 'local/web3talents:gradeassignedroom'],
        'context' => $coursecontext,
    ],
]);

if (!$rounds) {
    echo $OUTPUT->notification(get_string('no_finalized_rounds', 'local_web3talents'), \core\output\notification::NOTIFY_WARNING);
    echo $OUTPUT->footer();
    exit;
}

$latestround = reset($rounds);
$selectedround = $rounds[$selectedroundid] ?? null;
if (!$selectedround) {
    echo $OUTPUT->notification(get_string('error_unknown_topic_round', 'local_web3talents'), \core\output\notification::NOTIFY_WARNING);
    $selectedround = reset($rounds);
    $selectedroundid = (int)$selectedround->id;
}
$viewingpast = $selectedroundid !== (int)$latestround->id;
if ($viewingpast) {
    echo html_writer::div(
        get_string('room_past_round_notice', 'local_web3talents', format_string($selectedround->name)) . ' ' .
        html_writer::link($url, get_string('room_back_to_latest', 'local_web3talents')),
        'alert alert-info'
    );
}

$groups = $DB->get_records('local_w3t_pgroup', ['partnersetid' => $selectedround->partnersetid]);
$topics = $DB->get_records('local_w3t_topic', ['roundid' => $selectedround->id]);
$recommendedroomcount = max(1, (int)ceil(count($groups) / max(1, count($topics))));
$existingresult = room_assignment_service::get_latest_result((int)$selectedround->id);
$selectedsessionid = room_mentor_service::default_session_id((int)$course->id,
    $existingresult ?: (object)['courseid' => $course->id, 'roundid' => $selectedround->id, 'sessionid' => 0]);
$sessionoptions = [];
foreach (\local_web3talents\local\participation_service::get_mentor_sessions((int)$course->id) as $session) {
    $available = count(mentor_grading_service::get_available_mentors($course, (int)$session->id));
    $sessionoptions[$session->id] = $session->name . ' · ' . userdate($session->sessiondate)
        . ' · ' . get_string('room_mentors_available_count', 'local_web3talents', $available);
}

$generatelabel = get_string($existingresult ? 'regenerate_rooms' : 'generate_rooms', 'local_web3talents');
if (!$sessionoptions) {
    echo html_writer::div(get_string('room_session_needed', 'local_web3talents'), 'mt-3');
} else {
    echo html_writer::start_tag('form', ['class' => 'mb-4', 'id' => 'room-generation', 'method' => 'post', 'action' => $url->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'generate']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'roundid', 'value' => $selectedround->id]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::start_tag('fieldset', ['class' => 'mb-3', 'id' => 'room-generation-settings']);
    echo html_writer::tag('legend', get_string('room_generation_settings', 'local_web3talents'), ['class' => 'h5 mb-2']);
    echo html_writer::start_div('row g-2');
    echo html_writer::start_div('col-12 col-md-8');
    echo html_writer::label(get_string('session', 'local_web3talents'), 'mentor-sessionid');
    echo html_writer::select($sessionoptions, 'sessionid', $selectedsessionid,
        ['' => get_string('choosedots')], ['id' => 'mentor-sessionid', 'class' => 'form-select', 'required' => 'required']);
    echo html_writer::end_div();
    echo html_writer::start_div('col-12 col-md-4');
    echo html_writer::label(get_string('room_count', 'local_web3talents'), 'roomcount');
    echo html_writer::empty_tag('input', ['id' => 'roomcount', 'name' => 'roomcount', 'type' => 'number', 'min' => 1,
        'class' => 'form-control', 'value' => $existingresult->roomcount ?? $recommendedroomcount]);
    echo html_writer::end_div();
    echo html_writer::end_div();
    echo html_writer::end_tag('fieldset');
    echo html_writer::tag('button', $generatelabel, ['type' => 'submit', 'class' => 'btn btn-primary btn-lg']);
    echo html_writer::end_tag('form');
}

$pastoptions = [];
foreach ($rounds as $round) {
    if ((int)$round->id !== (int)$latestround->id) {
        $pastoptions[(int)$round->id] = format_string($round->name);
    }
}
if ($pastoptions) {
    $historyattributes = ['class' => 'border rounded p-3 mb-4', 'id' => 'room-assignment-history'];
    if ($viewingpast) {
        $historyattributes['open'] = 'open';
    }
    echo html_writer::start_tag('details', $historyattributes);
    echo html_writer::tag('summary', get_string('past_room_assignments', 'local_web3talents'), ['class' => 'fw-bold']);
    echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false)]);
    echo html_writer::label(get_string('room_previous_round', 'local_web3talents'), 'roundid');
    echo html_writer::select($pastoptions, 'roundid', $viewingpast ? $selectedroundid : array_key_first($pastoptions),
        false, ['id' => 'roundid', 'class' => 'form-select mb-2']);
    echo html_writer::tag('button', get_string('room_view_selected_round', 'local_web3talents'),
        ['type' => 'submit', 'class' => 'btn btn-secondary']);
    echo html_writer::end_tag('form');
    echo html_writer::end_tag('details');
}

$result = $existingresult;
if (!$result) {
    echo $OUTPUT->notification(get_string('no_room_result', 'local_web3talents'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$state = room_assignment_service::get_result_state((int)$result->id);

$detailsattrs = ['id' => 'room-details', 'class' => 'border rounded p-3 mb-4'];
if (optional_param('showdetails', false, PARAM_BOOL)) {
    $detailsattrs['open'] = 'open';
}
echo html_writer::start_tag('details', $detailsattrs);
echo html_writer::tag('summary', get_string('room_details', 'local_web3talents'), ['class' => 'fw-bold mb-3']);
if (has_capability('local/web3talents:downloadzoomcsv', $coursecontext)) {
    echo html_writer::div(
        html_writer::link(
            new moodle_url($url, [
                'action' => 'downloadinternal',
                'roundid' => $selectedround->id,
                'resultid' => $result->id,
                'sesskey' => sesskey(),
            ]),
            get_string('download_internal_room_assignments', 'local_web3talents'),
            ['class' => 'btn btn-secondary']
        ) . ' ' .
        html_writer::link(
            new moodle_url($url, [
                'action' => 'downloadzoomcsv',
                'roundid' => $selectedround->id,
                'resultid' => $result->id,
                'sesskey' => sesskey(),
            ]),
            get_string('download_zoom_csv', 'local_web3talents'),
            ['class' => 'btn btn-primary']
        ),
        'mb-3'
    );
}

echo html_writer::div('', '', ['id' => 'room-move-status', 'role' => 'status', 'aria-live' => 'polite']);
echo html_writer::div(
    \local_web3talents\output\room_assignment_panel::render($state),
    '',
    [
        'id' => 'room-assignment-panel',
        'data-move-url' => (new moodle_url('/local/web3talents/move_room_group.php'))->out(false),
        'data-saving' => get_string('room_move_saving', 'local_web3talents'),
        'data-failure' => get_string('room_move_failed', 'local_web3talents'),
    ]
);

echo html_writer::end_tag('details');
echo $OUTPUT->footer();
