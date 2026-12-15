<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Student form: rate the lecture speaker with 1-5 stars and an optional comment.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_web3talents\local\participation_service;
use local_web3talents\local\speaker_rating_service;

$course = participation_service::get_configured_course();
require_login($course);
$coursecontext = context_course::instance($course->id);
require_capability('local/web3talents:viewstudentrooms', $coursecontext);

$url = new moodle_url('/local/web3talents/rate_lecture.php');
$lectures = speaker_rating_service::get_rateable_lectures((int)$course->id);
$isstudent = speaker_rating_service::is_student($course, (int)$USER->id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    $sessionid = required_param('sessionid', PARAM_INT);
    $back = new moodle_url($url, ['sessionid' => $sessionid]);
    try {
        speaker_rating_service::save_rating($course, $sessionid, (int)$USER->id,
            optional_param('rating', 0, PARAM_INT), optional_param('comment', '', PARAM_TEXT));
        redirect($back, get_string('speaker_rating_saved', 'local_web3talents'), null,
            \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $exception) {
        redirect($back, $exception->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$mine = $isstudent ? speaker_rating_service::get_user_ratings((int)$USER->id, array_keys($lectures)) : [];
$sessionid = optional_param('sessionid', 0, PARAM_INT);
if (!isset($lectures[$sessionid])) {
    // Default to the newest lecture the student has not rated yet, else the newest one.
    $unrated = array_diff_key($lectures, $mine);
    $sessionid = (int)(array_key_first($unrated) ?? array_key_first($lectures) ?? 0);
}

$PAGE->set_url($url, $sessionid ? ['sessionid' => $sessionid] : []);
$PAGE->set_context($coursecontext);
$PAGE->set_title(get_string('speaker_rating_title', 'local_web3talents'));
$PAGE->set_heading(get_string('speaker_rating_title', 'local_web3talents'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('speaker_rating_title', 'local_web3talents'));

if (!$isstudent) {
    echo $OUTPUT->notification(get_string('speaker_rating_students_only', 'local_web3talents'),
        \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}
if (!$lectures) {
    echo $OUTPUT->notification(get_string('speaker_rating_none_open', 'local_web3talents', speaker_rating_service::WINDOW_DAYS),
        \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$lecture = $lectures[$sessionid];
$current = $mine[$sessionid] ?? null;
$datefmt = get_string('strftimedate', 'langconfig');

echo html_writer::start_div('w3t-rating card mb-4');
echo html_writer::start_div('card-body p-4');
echo html_writer::tag('h3', format_string($lecture->name), ['class' => 'h4 mb-1']);
echo html_writer::tag('p', userdate($lecture->sessiondate, $datefmt), ['class' => 'text-muted mb-3']);

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sessionid', 'value' => $sessionid]);

echo html_writer::start_tag('fieldset', ['class' => 'mb-3']);
echo html_writer::tag('legend', get_string('speaker_rating_question', 'local_web3talents'), ['class' => 'h6 fw-semibold']);
// Reverse DOM order lets CSS fill every star up to the hovered or checked one.
echo html_writer::start_div('w3t-stars');
for ($stars = 5; $stars >= 1; $stars--) {
    $id = 'w3t-star-' . $stars;
    $attrs = ['type' => 'radio', 'name' => 'rating', 'value' => $stars, 'id' => $id, 'required' => 'required'];
    if ($current && (int)$current->rating === $stars) {
        $attrs['checked'] = 'checked';
    }
    echo html_writer::empty_tag('input', $attrs);
    echo html_writer::tag('label', '★', ['for' => $id,
        'title' => get_string('speaker_rating_stars', 'local_web3talents', $stars),
        'aria-label' => get_string('speaker_rating_stars', 'local_web3talents', $stars)]);
}
echo html_writer::end_div();
echo html_writer::end_tag('fieldset');

echo html_writer::tag('label', get_string('speaker_rating_comment', 'local_web3talents'),
    ['for' => 'w3t-rating-comment', 'class' => 'form-label fw-semibold']);
echo html_writer::tag('textarea', s($current->comment ?? ''), ['id' => 'w3t-rating-comment', 'name' => 'comment',
    'rows' => 3, 'maxlength' => speaker_rating_service::MAX_COMMENT, 'class' => 'form-control mb-2']);
echo html_writer::tag('p', get_string('speaker_rating_privacy', 'local_web3talents'), ['class' => 'small text-muted']);
echo html_writer::tag('button', get_string($current ? 'speaker_rating_update' : 'speaker_rating_submit', 'local_web3talents'),
    ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');
echo html_writer::end_div();
echo html_writer::end_div();

if (count($lectures) > 1) {
    echo html_writer::tag('h3', get_string('speaker_rating_other', 'local_web3talents'), ['class' => 'h6']);
    $items = [];
    foreach ($lectures as $other) {
        if ((int)$other->id === $sessionid) {
            continue;
        }
        $status = isset($mine[$other->id])
            ? get_string('speaker_rating_yours', 'local_web3talents', (int)$mine[$other->id]->rating)
            : get_string('speaker_rating_not_rated', 'local_web3talents');
        $items[] = html_writer::link(new moodle_url($url, ['sessionid' => $other->id]), format_string($other->name))
            . ' · ' . userdate($other->sessiondate, $datefmt) . ' · ' . html_writer::span($status, 'text-muted');
    }
    echo html_writer::alist($items, ['class' => 'list-unstyled']);
}

echo $OUTPUT->footer();
