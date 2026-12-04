<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Mentor availability page.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/web3talents/lib.php');

use local_web3talents\local\participation_service;
use local_web3talents\output\availability_responses;

$course = participation_service::get_configured_course();
require_login($course);

$coursecontext = context_course::instance($course->id);
require_capability('local/web3talents:manageownavailability', $coursecontext);

$url = new moodle_url('/local/web3talents/mentor_availability.php');
$action = optional_param('action', '', PARAM_ALPHAEXT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    try {
        if ($action === 'saveavailability') {
            $sessions = participation_service::get_sessions((int)$course->id);
            $availability = optional_param_array('availability', [], PARAM_ALPHA);
            $notes = optional_param_array('notes', [], PARAM_TEXT);
            $rows = [];
            foreach ($sessions as $session) {
                $sessionid = (int)$session->id;
                // A blank/unsubmitted row is not a tentative response. This also protects
                // sessions added while a mentor has an older form open.
                if (empty($availability[$sessionid])) {
                    continue;
                }
                $rows[$sessionid] = [
                    'availability' => $availability[$sessionid] ?? participation_service::AVAILABILITY_TENTATIVE,
                    'notes' => $notes[$sessionid] ?? '',
                ];
            }
            participation_service::save_availability_bulk((int)$USER->id, $rows);
            redirect($url, get_string('mentor_availability_saved', 'local_web3talents'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } catch (Throwable $exception) {
        redirect($url, $exception->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$sessions = participation_service::get_sessions((int)$course->id);
uasort($sessions, static fn($a, $b) => [$a->sessiondate, $a->id] <=> [$b->sessiondate, $b->id]);
$mentors = participation_service::get_mentors($course);
$statuses = participation_service::availability_statuses();

$PAGE->set_url($url);
$PAGE->set_context($coursecontext);
$PAGE->set_title(get_string('mentor_availability', 'local_web3talents'));
$PAGE->set_heading(get_string('mentor_availability', 'local_web3talents'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('mentor_availability', 'local_web3talents'));
echo html_writer::tag('p', get_string('mentor_availability_intro', 'local_web3talents'), ['class' => 'lead']);

echo local_web3talents_action_bar([
    [
        'url' => new moodle_url('/local/web3talents/index.php'),
        'label' => get_string('pluginname', 'local_web3talents'),
        'capability' => 'local/web3talents:manage',
        'context' => local_web3talents_admin_context(),
    ],
    [
        'url' => new moodle_url('/local/web3talents/participation.php'),
        'label' => get_string('participation', 'local_web3talents'),
        'capability' => 'local/web3talents:manageparticipation',
        'context' => $coursecontext,
    ],
    [
        'url' => new moodle_url('/local/web3talents/mentor_grading.php'),
        'label' => get_string('mentor_grading', 'local_web3talents'),
        'capability' => ['local/web3talents:assignroommentors', 'local/web3talents:gradeassignedroom'],
        'context' => $coursecontext,
    ],
]);

if (!$sessions) {
    echo $OUTPUT->notification(get_string('no_sessions', 'local_web3talents'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'saveavailability']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);

$table = new html_table();
$table->head = [
    get_string('session', 'local_web3talents'),
    get_string('session_date', 'local_web3talents'),
    get_string('your_availability', 'local_web3talents'),
    get_string('notes', 'local_web3talents'),
    get_string('mentor_responses', 'local_web3talents'),
];

foreach ($sessions as $session) {
    $availability = participation_service::get_availability_by_user((int)$session->id);
    $own = $availability[(int)$USER->id] ?? null;
    $table->data[] = [
        format_string($session->name),
        userdate($session->sessiondate, get_string('strftimedatetimeshort')),
        html_writer::select(['' => get_string('choose')] + $statuses, "availability[{$session->id}]", $own->availability ?? '', false, ['class' => 'form-select']),
        html_writer::empty_tag('input', ['name' => "notes[{$session->id}]", 'type' => 'text', 'class' => 'form-control', 'value' => $own->notes ?? '']),
        availability_responses::render($mentors, $availability),
    ];
}

echo html_writer::table($table);
echo html_writer::tag('button', get_string('save_availability', 'local_web3talents'), ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');

echo $OUTPUT->footer();
