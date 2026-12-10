<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Create and review buddy groups independently of weekly topic polls.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/local/web3talents/lib.php');

use local_web3talents\local\topic_round_service;

admin_externalpage_setup('local_web3talents_buddy_groups');

$context = context_system::instance();
$capcontext = local_web3talents_admin_context();
require_capability('local/web3talents:manage', $capcontext);

$course = topic_round_service::get_configured_course();
$url = new moodle_url('/local/web3talents/buddy_groups.php');
$action = optional_param('action', '', PARAM_ALPHAEXT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    try {
        if ($action === 'createpartnerset') {
            $setname = required_param('setname', PARAM_TEXT);
            $groupsraw = required_param('groups', PARAM_RAW_TRIMMED);
            $parsed = topic_round_service::parse_partner_group_lines($groupsraw);
            if ($parsed['errors']) {
                redirect(
                    $url,
                    get_string('error_partner_set_invalid', 'local_web3talents') . html_writer::alist($parsed['errors']),
                    null,
                    \core\output\notification::NOTIFY_ERROR
                );
            }
            $teamlock = \core\lock\lock_config::get_lock_factory('local_web3talents')->get_lock('team-activation-' . $course->id, 10);
            if (!$teamlock) { throw new moodle_exception('team_draft_busy', 'local_web3talents'); }
            try {
                if (topic_round_service::has_open_round((int)$course->id)) {
                    throw new moodle_exception('team_draft_open_round', 'local_web3talents');
                }
                topic_round_service::create_partner_set_with_groups((int)$course->id, $setname, $parsed['groups']);
            } finally { $teamlock->release(); }
            redirect($url, get_string('partner_set_saved', 'local_web3talents'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } catch (Throwable $exception) {
        redirect($url, $exception->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$state = topic_round_service::get_partner_set_state((int)$course->id);
$active = topic_round_service::get_active_partner_set((int)$course->id);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_title(get_string('buddy_groups_title', 'local_web3talents'));
$PAGE->set_heading(get_string('buddy_groups_title', 'local_web3talents'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('buddy_groups_title', 'local_web3talents'));
echo local_web3talents_action_bar([[
    'url' => new moodle_url('/local/web3talents/index.php'),
    'label' => get_string('dashboard_back', 'local_web3talents'),
]]);
echo html_writer::tag('p', get_string('buddy_groups_intro', 'local_web3talents'));
if ($active) {
    echo html_writer::div(html_writer::link(new moodle_url('/local/web3talents/topic_rounds.php'),
        get_string('create_topic_poll', 'local_web3talents')), 'mb-3');
}

echo $OUTPUT->box_start('generalbox mb-4');
echo $OUTPUT->heading('Automatic team draft', 3);
echo html_writer::tag('p', 'Generate teams of three from enrolled participants, review and edit them, then activate when ready. Later drafts try to avoid previous teammates. Generating a draft does not publish teams or open topic selection.');
echo html_writer::link(new moodle_url('/local/web3talents/team_drafts.php'), 'Generate / review team draft', ['class' => 'btn btn-primary']);
echo $OUTPUT->box_end();
echo $OUTPUT->box_start('generalbox');
echo $OUTPUT->heading(get_string('manual_partner_setup', 'local_web3talents'), 3);
echo html_writer::tag('p', get_string('manual_partner_setup_help', 'local_web3talents'));
if ($active) {
    echo html_writer::div(get_string('manual_partner_setup_warning', 'local_web3talents'), 'alert alert-warning');
}
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'createpartnerset']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::label(get_string('partner_set_name', 'local_web3talents'), 'setname');
echo html_writer::empty_tag('input', ['id' => 'setname', 'name' => 'setname', 'type' => 'text', 'class' => 'form-control mb-2', 'value' => 'Partner Set ' . userdate(time(), '%Y-%m-%d')]);
echo html_writer::label(get_string('partner_groups_textarea', 'local_web3talents'), 'groups');
echo html_writer::tag('textarea', '', [
    'id' => 'groups',
    'name' => 'groups',
    'class' => 'form-control mb-2',
    'rows' => 5,
    'placeholder' => get_string('partner_groups_placeholder', 'local_web3talents'),
]);
echo html_writer::tag('button', get_string('create_activate_partner_set', 'local_web3talents'), ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form');
echo $OUTPUT->box_end();

echo $OUTPUT->heading(get_string('partner_sets', 'local_web3talents'), 3);
foreach ($state['sets'] as $set) {
    echo $OUTPUT->box_start('generalbox mb-3');
    echo $OUTPUT->heading(format_string($set->name) . ((int)$set->active ? ' - ' . get_string('active') : ''), 4);
    $groups = $state['groups'][(int)$set->id] ?? [];
    if (!$groups) {
        echo html_writer::tag('p', get_string('none'));
    }
    foreach ($groups as $group) {
        $members = array_map('fullname', $group->members);
        echo html_writer::tag('p', s($group->name) . ': ' . s(implode(', ', $members)));
    }
    echo $OUTPUT->box_end();
}

echo $OUTPUT->footer();
