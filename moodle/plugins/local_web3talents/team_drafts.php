<?php
/** Admin-only generation, review and explicit activation of team drafts. */
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/lib.php');
use local_web3talents\local\team_draft_service as drafts;
use local_web3talents\local\team_generator;
use local_web3talents\local\topic_round_service;
admin_externalpage_setup('local_web3talents_buddy_groups');
$course = topic_round_service::get_configured_course();
require_capability('local/web3talents:manage', context_course::instance($course->id));
$url = new moodle_url('/local/web3talents/team_drafts.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    try {
        $action = required_param('action', PARAM_ALPHA);
        if ($action === 'generate') {
            drafts::generate($course);
            redirect($url, 'Private draft generated. No teams have been activated.', null, \core\output\notification::NOTIFY_SUCCESS);
        } else if ($action === 'discard') {
            drafts::discard((int)$course->id);
            redirect($url);
        } else if ($action === 'save' || $action === 'activate') {
            $revision = required_param('revision', PARAM_ALPHANUM);
            $name = required_param('setname', PARAM_TEXT);
            $assignments = required_param_array('team', PARAM_INT);
            if ($action === 'save') {
                drafts::save($course, $revision, $name, $assignments);
                redirect($url, 'Draft saved. Review the refreshed preview before activating.', null, \core\output\notification::NOTIFY_SUCCESS);
            }
            if (!optional_param('confirm', 0, PARAM_BOOL)) {
                throw new moodle_exception('team_draft_confirm', 'local_web3talents');
            }
            drafts::activate($course, $revision, $name, $assignments);
            redirect(new moodle_url('/local/web3talents/buddy_groups.php'),
                'Teams activated. Students can now see their team. Topic selection has not been opened and no emails were sent.',
                null, \core\output\notification::NOTIFY_SUCCESS);
        } else { throw new moodle_exception('invalidrequest'); }
    } catch (Throwable $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}
$PAGE->set_url($url);
$PAGE->set_title('Team draft');
$PAGE->set_heading('Team draft');
$PAGE->set_cacheable(false);
$students = drafts::participants($course);
$draft = drafts::get((int)$course->id);
echo $OUTPUT->header();
echo $OUTPUT->heading('Automatic teams: draft and review');
echo html_writer::link(new moodle_url('/local/web3talents/buddy_groups.php'), get_string('back_buddy_groups', 'local_web3talents'), ['class' => 'btn btn-secondary mb-3']);
echo html_writer::tag('p', count($students) . ' eligible activated participants, including manually enrolled students who have finished account setup. Pending account setups, mentors, admins, suspended users and test accounts are excluded.');
echo html_writer::tag('p', 'Generate teams of three, then review and move participants between teams before activating. A final pair or team of four avoids leaving anyone alone. Later drafts minimise repeated teammates across previous team sets; zero repeats cannot always be guaranteed.');
echo $OUTPUT->notification('Drafts are private to your current admin login session. They are not visible to students and do not replace active teams. Logging out may discard the draft. Only Activate reviewed teams publishes it.', 'info');
echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'generate']), $draft ? 'Reshuffle and replace this draft' : 'Generate team draft', 'post');
if ($draft) {
    echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'discard']), 'Discard draft', 'post');
    if ($draft['fingerprint'] !== drafts::fingerprint($course)) {
        echo $OUTPUT->notification(get_string('team_draft_stale', 'local_web3talents'), 'warning');
    } else {
        $history = drafts::history((int)$course->id);
        $score = team_generator::score($draft['groups'], $history);
        echo $OUTPUT->heading('Saved draft preview', 3);
        echo html_writer::tag('p', count($draft['groups']) . ' teams. Previous teammate pairings in this draft (weighted by past occurrences): ' . $score . '.');
        $summary = new html_table();
        $summary->head = ['Team', 'Participants', 'Review notes'];
        $options = [];
        foreach ($draft['groups'] as $index => $members) {
            $label = 'Team ' . ($index + 1);
            $options[$index] = $label;
            $repeats = team_generator::score([$members], $history);
            $notes = count($members) === 3 ? [] : [count($members) . ' members (not three)'];
            if ($repeats) { $notes[] = $repeats . ' previous teammate pairing(s)'; }
            $summary->data[] = [s($label), implode('<br>', array_map(fn($id) => s(fullname($students[$id])), $members)), s(implode('; ', $notes))];
        }
        echo html_writer::table($summary);
        echo $OUTPUT->heading('Edit team membership', 3);
        echo html_writer::tag('p', 'Change the team beside each name to move or swap participants. Keep every team between two and four people. Save changes to refresh the preview before activating.');
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'revision', 'value' => $draft['revision']]);
        echo html_writer::label('Team set name (for example: Topics 1–3)', 'team-set-name');
        echo html_writer::empty_tag('input', ['id' => 'team-set-name', 'name' => 'setname', 'value' => $draft['name'], 'maxlength' => 255, 'class' => 'form-control mb-3', 'required' => 'required']);
        $assignments = drafts::assignments($draft['groups']);
        $table = new html_table();
        $table->head = ['Participant', 'Email', 'Team'];
        foreach ($students as $student) {
            $table->data[] = [s(fullname($student)), s($student->email), html_writer::select($options,
                'team[' . $student->id . ']', $assignments[$student->id], false,
                ['class' => 'form-select', 'aria-label' => 'Team for ' . fullname($student)])];
        }
        echo html_writer::table($table);
        echo html_writer::tag('button', 'Save changes and refresh preview', ['name' => 'action', 'value' => 'save', 'type' => 'submit', 'class' => 'btn btn-secondary mb-3']);
        echo html_writer::div(html_writer::checkbox('confirm', 1, false,
            'I have reviewed this saved draft. Activate it and replace the current teams. Existing rounds and team history remain saved.'), 'mb-3');
        echo html_writer::tag('button', 'Activate reviewed teams', ['name' => 'action', 'value' => 'activate', 'type' => 'submit', 'class' => 'btn btn-primary']);
        echo html_writer::end_tag('form');
    }
}
echo $OUTPUT->footer();
