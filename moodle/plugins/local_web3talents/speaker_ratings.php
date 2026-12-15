<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Admin-only report of lecture speaker ratings. Nothing here is sent to speakers.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_web3talents\local\participation_service;
use local_web3talents\local\speaker_rating_service;

admin_externalpage_setup('local_web3talents_speaker_ratings');
$course = participation_service::get_configured_course();
require_capability('local/web3talents:manage', context_course::instance($course->id));
$report = speaker_rating_service::get_report($course);

$url = new moodle_url('/local/web3talents/speaker_ratings.php');
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('speaker_ratings', 'local_web3talents'));
$PAGE->set_heading(get_string('speaker_ratings', 'local_web3talents'));
$PAGE->set_cacheable(false);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('speaker_ratings', 'local_web3talents'));
echo html_writer::link(new moodle_url('/local/web3talents/index.php'), '← Back to admin dashboard',
    ['class' => 'btn btn-secondary mb-3']);
echo html_writer::tag('p', get_string('speaker_ratings_intro', 'local_web3talents', (object)[
    'link' => (new moodle_url('/local/web3talents/rate_lecture.php'))->out(false),
    'days' => speaker_rating_service::WINDOW_DAYS,
]));

if (!$report['lectures']) {
    echo $OUTPUT->notification(get_string('speaker_ratings_no_lectures', 'local_web3talents'),
        \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$datefmt = get_string('strftimedate', 'langconfig');
$table = new html_table();
$table->attributes['class'] = 'generaltable w3t-rating-report';
$table->head = [
    get_string('speaker_ratings_lecture', 'local_web3talents'),
    get_string('speaker_ratings_average', 'local_web3talents'),
    get_string('speaker_ratings_responses', 'local_web3talents'),
    get_string('speaker_ratings_distribution', 'local_web3talents'),
    get_string('speaker_ratings_comments', 'local_web3talents'),
];
foreach ($report['lectures'] as $row) {
    $session = $row['session'];
    $average = $row['average'] === null ? '—'
        : html_writer::tag('strong', number_format($row['average'], 1)) . ' / 5';
    $bars = [];
    for ($stars = 5; $stars >= 1; $stars--) {
        $n = $row['distribution'][$stars];
        $pct = $row['count'] ? round(100 * $n / $row['count']) : 0;
        $bars[] = html_writer::div(
            html_writer::span($stars . '★', 'w3t-dist-label')
            . html_writer::span(html_writer::span('', 'w3t-dist-fill', ['style' => 'width:' . $pct . '%']), 'w3t-dist-track')
            . html_writer::span((string)$n, 'w3t-dist-count'), 'w3t-dist-row');
    }
    $comments = '—';
    if ($row['comments']) {
        $list = array_map(static fn(array $c): string => html_writer::span(str_repeat('★', $c['rating']), 'w3t-dist-label')
            . ' ' . s($c['text']), $row['comments']);
        $comments = html_writer::tag('details',
            html_writer::tag('summary', get_string('speaker_ratings_show_comments', 'local_web3talents', count($list)))
            . html_writer::alist($list, ['class' => 'list-unstyled mt-2 mb-0']));
    }
    $table->data[] = [
        format_string($session->name) . '<br>' . html_writer::span(userdate($session->sessiondate, $datefmt), 'text-muted small'),
        $average,
        $row['count'] . ' / ' . $report['students'],
        html_writer::div(implode('', $bars), 'w3t-dist'),
        $comments,
    ];
}
echo html_writer::div(html_writer::table($table), 'table-responsive');
echo $OUTPUT->footer();
