<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Admin page for weekly group-slot topic rounds.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/local/web3talents/lib.php');

use local_web3talents\local\topic_round_service;
use local_web3talents\output\status_badge;

admin_externalpage_setup('local_web3talents_topic_rounds');

$context = context_system::instance();
$capcontext = local_web3talents_admin_context();
require_capability('local/web3talents:manage', $capcontext);

$course = topic_round_service::get_configured_course();
$url = new moodle_url('/local/web3talents/topic_rounds.php');
$action = optional_param('action', '', PARAM_ALPHAEXT);

function web3t_topic_round_action_form(moodle_url $url, string $action, int $roundid, string $label): string {
    return html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline']) .
        html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $action]) .
        html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'roundid', 'value' => $roundid]) .
        html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
        html_writer::tag('button', $label, ['type' => 'submit', 'class' => 'btn btn-secondary btn-sm']) .
        html_writer::end_tag('form');
}

function web3t_topic_rounds_table(array $rounds, array $state, moodle_url $url): html_table {
    $roundtable = new html_table();
    $roundtable->head = [
        get_string('topic_round_name', 'local_web3talents'),
        get_string('status'),
        get_string('opens', 'local_web3talents'),
        get_string('closes', 'local_web3talents'),
        get_string('topic_choices', 'local_web3talents'),
        get_string('actions', 'local_web3talents'),
    ];
    foreach ($rounds as $round) {
        $topics = $state['topics'][(int)$round->id] ?? [];
        $topiclabels = [];
        foreach ($topics as $topic) {
            $topiclabels[] = format_string($topic->name) . ' ' . $topic->usedslots . '/' . $topic->slotlimit;
        }
        $actions = '';
        if ($round->status !== topic_round_service::STATUS_FINALIZED
                && $round->status !== topic_round_service::STATUS_CANCELLED) {
            $actions = web3t_topic_round_action_form($url, 'finalize', (int)$round->id, get_string('finalize_now', 'local_web3talents')) .
                ' ' .
                web3t_topic_round_action_form($url, 'cancelround', (int)$round->id, get_string('cancel_round', 'local_web3talents'));
        }
        $roundtable->data[] = [
            format_string($round->name),
            status_badge::render(get_string_manager()->string_exists('topic_round_status_' . $round->status, 'local_web3talents')
                ? get_string('topic_round_status_' . $round->status, 'local_web3talents') : $round->status,
                status_badge::round_tone($round->status)),
            \local_web3talents\local\display_date::datetime((int)$round->opentime),
            \local_web3talents\local\display_date::datetime((int)$round->closetime),
            implode(', ', $topiclabels),
            $actions,
        ];
    }
    return $roundtable;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    try {
        if ($action === 'createround') {
            $setid = required_param('partnersetid', PARAM_INT);
            $roundname = required_param('roundname', PARAM_TEXT);
            $defaultslots = required_param('defaultslots', PARAM_INT);
            $durationhours = required_param('durationhours', PARAM_INT);
            $topics = required_param_array('topics', PARAM_TEXT);
            $opentime = time();
            $closetime = $opentime + max(1, $durationhours) * HOURSECS;
            topic_round_service::create_round((int)$course->id, $setid, $roundname, $opentime, $closetime, max(1, $defaultslots), $topics);
            redirect($url, get_string('topic_round_saved', 'local_web3talents'), null, \core\output\notification::NOTIFY_SUCCESS);
        }

        if ($action === 'finalize' || $action === 'cancelround') {
            $roundid = required_param('roundid', PARAM_INT);
            if (!$DB->record_exists('local_w3t_round', ['id' => $roundid, 'courseid' => $course->id])) {
                throw new moodle_exception('error_unknown_topic_round', 'local_web3talents');
            }
            if ($action === 'finalize') {
                topic_round_service::finalize_round($roundid);
                redirect($url, get_string('topic_round_finalized', 'local_web3talents'), null, \core\output\notification::NOTIFY_SUCCESS);
            }
            topic_round_service::cancel_round($roundid, (int)$USER->id);
            redirect($url, get_string('topic_round_cancelled', 'local_web3talents'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } catch (Throwable $exception) {
        redirect($url, $exception->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$state = topic_round_service::get_round_state((int)$course->id);
$active = topic_round_service::get_active_partner_set((int)$course->id);
$hasopenround = $active && topic_round_service::has_open_round((int)$course->id, (int)$active->id);
$groupsurl = new moodle_url('/local/web3talents/buddy_groups.php');
$sectionid = optional_param('sectionid', 0, PARAM_INT);

$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title(get_string('create_topic_poll', 'local_web3talents'));
$PAGE->set_heading(get_string('create_topic_poll', 'local_web3talents'));

echo $OUTPUT->header();
echo local_web3talents_action_bar([[
    'url' => new moodle_url('/local/web3talents/index.php'),
    'label' => get_string('dashboard_back', 'local_web3talents'),
]]);
echo $OUTPUT->box_start('generalbox mb-4');
if ($active) {
    echo html_writer::tag('p', get_string('active_partner_set', 'local_web3talents', format_string($active->name)));
    if ($hasopenround) {
        echo $OUTPUT->notification(get_string('open_round_exists', 'local_web3talents'), \core\output\notification::NOTIFY_WARNING);
    } else {
        $sources = topic_round_service::get_poll_sources($course);
        $source = $sources[$sectionid] ?? null;
        if ($sectionid > 0 && !$source) {
            echo $OUTPUT->notification(get_string('poll_source_unavailable', 'local_web3talents'), 'warning');
        }
        if ($sources && !$source && $sectionid !== -1) {
            echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false)]);
            echo html_writer::label(get_string('poll_course_topic', 'local_web3talents'), 'poll-source');
            $options = array_map(static fn($item) => s($item['name']), $sources);
            echo html_writer::select($options, 'sectionid', '', ['' => get_string('choosedots')],
                ['id' => 'poll-source', 'class' => 'form-select mb-2', 'required' => 'required']);
            echo html_writer::tag('button', get_string('preview_topic_poll', 'local_web3talents'),
                ['type' => 'submit', 'class' => 'btn btn-primary']);
            echo html_writer::end_tag('form');
            echo html_writer::div(html_writer::link(new moodle_url($url, ['sectionid' => -1]),
                get_string('poll_manual', 'local_web3talents')), 'mt-3');
        } else {
            if (!$sources) {
                echo $OUTPUT->notification(get_string('poll_no_sources', 'local_web3talents'), 'info');
            } else {
                echo html_writer::div(html_writer::link($url, get_string('poll_change_source', 'local_web3talents')), 'mb-3');
            }
            $pollname = $source['name'] ?? '';
            $choices = $source['topics'] ?? array_fill(0, 4, '');
            echo html_writer::tag('p', get_string('poll_preview_help', 'local_web3talents'));
            echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'createround']);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'partnersetid', 'value' => $active->id]);
            echo html_writer::label(get_string('topic_round_name', 'local_web3talents'), 'roundname');
            echo html_writer::empty_tag('input', ['id' => 'roundname', 'name' => 'roundname', 'type' => 'text', 'class' => 'form-control mb-2', 'value' => $pollname, 'required' => 'required', 'maxlength' => 255]);
            echo html_writer::label(get_string('default_group_slots', 'local_web3talents'), 'defaultslots');
            $teamslots = max(1, (int)ceil($DB->count_records('local_w3t_pgroup', ['partnersetid' => $active->id]) / 4));
            echo html_writer::empty_tag('input', ['id' => 'defaultslots', 'name' => 'defaultslots', 'type' => 'number', 'min' => 1, 'class' => 'form-control mb-2', 'value' => $teamslots, 'aria-describedby' => 'defaultslots-help']);
            echo html_writer::tag('p', get_string('default_group_slots_help', 'local_web3talents'), ['id' => 'defaultslots-help', 'class' => 'form-text mb-3']);
            foreach ($choices as $index => $topicname) {
                $fieldid = 'topic_' . $index;
                echo html_writer::label(get_string('topic_number', 'local_web3talents', $index + 1), $fieldid);
                echo html_writer::empty_tag('input', ['id' => $fieldid, 'name' => 'topics[]', 'type' => 'text', 'class' => 'form-control mb-2', 'value' => $topicname, 'required' => 'required', 'maxlength' => 255]);
            }
            echo html_writer::label(get_string('voting_duration_hours', 'local_web3talents'), 'durationhours');
            echo html_writer::empty_tag('input', ['id' => 'durationhours', 'name' => 'durationhours', 'type' => 'number', 'min' => 1, 'class' => 'form-control mb-2', 'value' => 24]);
            echo html_writer::tag('button', get_string('open_topic_poll', 'local_web3talents'), ['type' => 'submit', 'class' => 'btn btn-primary']);
            echo html_writer::end_tag('form');
        }
    }
} else {
    echo html_writer::link($groupsurl, get_string('buddy_groups_title', 'local_web3talents'), ['class' => 'btn btn-secondary mb-2']);
    echo $OUTPUT->notification(get_string('no_active_partner_set', 'local_web3talents'), \core\output\notification::NOTIFY_WARNING);
}
echo $OUTPUT->box_end();

echo $OUTPUT->heading(get_string('topic_rounds', 'local_web3talents'), 3);
$recentrounds = array_slice($state['rounds'], 0, 3, true);
$olderrounds = array_slice($state['rounds'], 3, null, true);
if (!$recentrounds) {
    echo html_writer::tag('p', get_string('none'));
} else {
    echo html_writer::table(web3t_topic_rounds_table($recentrounds, $state, $url));
}
if ($olderrounds) {
    echo html_writer::start_tag('details', ['class' => 'mt-3']);
    echo html_writer::tag('summary', get_string('older_topic_rounds', 'local_web3talents', count($olderrounds)), ['class' => 'btn btn-secondary']);
    echo html_writer::table(web3t_topic_rounds_table($olderrounds, $state, $url));
    echo html_writer::end_tag('details');
}

echo $OUTPUT->footer();
