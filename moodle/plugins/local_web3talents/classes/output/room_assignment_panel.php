<?php
// This file is part of Moodle - http://moodle.org/
namespace local_web3talents\output;

defined('MOODLE_INTERNAL') || die();

/**
 * Shared room tables and checks for full-page and asynchronous responses.
 *
 * @package local_web3talents
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class room_assignment_panel {
    /** Render the current saved state. @param array $state Result state. @return string */
    public static function render(array $state): string {
        $url = new \moodle_url('/local/web3talents/room_assignments.php');
        $canmove = has_capability('local/web3talents:managerooms',
            \context_course::instance($state['round']->courseid));
        $html = \html_writer::start_div('mb-4', ['data-region' => 'room-checks']);
        $html .= \html_writer::tag('h3', get_string('room_assignment_checks', 'local_web3talents'));
        if ($state['warnings']) {
            $html .= \html_writer::tag('p', get_string('room_assignment_checks_help', 'local_web3talents'));
            $html .= \html_writer::div(\html_writer::alist(array_map('s', $state['warnings'])), 'alert alert-warning');
        } else {
            $html .= \html_writer::div(get_string('room_assignment_checks_ok', 'local_web3talents'), 'alert alert-success');
        }
        $html .= \html_writer::end_div();
        $contacts = \local_web3talents\local\room_mentor_service::contacts($state['result']);
        $sessionid = \local_web3talents\local\room_mentor_service::session_id($state['result']);
        $uncovered = array_filter($state['rooms'], fn($room) => !isset($contacts[(int)$room['room']->id]));
        if ($uncovered) {
            $html .= \html_writer::div(get_string('room_mentors_uncovered', 'local_web3talents', count($uncovered)),
                'alert alert-warning');
        }
        if ($sessionid) {
            $session = \local_web3talents\local\participation_service::get_session($sessionid);
            $html .= \html_writer::tag('p', s($session->name) . ' · ' . userdate($session->sessiondate));
        }
        $coursecontext = \context_course::instance($state['round']->courseid);
        if ($sessionid && has_capability('local/web3talents:manage', $coursecontext)
                && has_capability('local/web3talents:assignroommentors', $coursecontext)) {
            $html .= \html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false),
                'class' => 'mb-3', 'data-region' => 'room-auto-assign-mentors']);
            foreach (['action' => 'autoassignmentors', 'roundid' => $state['round']->id,
                    'resultid' => $state['result']->id, 'sesskey' => sesskey()] as $name => $value) {
                $html .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
            }
            $html .= \html_writer::tag('button', get_string('auto_assign_available_mentors', 'local_web3talents'),
                ['type' => 'submit', 'class' => 'btn btn-primary']);
            $html .= \html_writer::tag('p', get_string('room_auto_assign_mentors_help', 'local_web3talents'),
                ['class' => 'text-muted mt-2']);
            $html .= \html_writer::end_tag('form');
        }
        $html .= \html_writer::link(new \moodle_url('/local/web3talents/mentor_grading.php',
            ['resultid' => $state['result']->id] + ($sessionid ? ['sessionid' => $sessionid] : [])),
            get_string('room_mentors_manage', 'local_web3talents'), ['class' => 'btn btn-secondary mb-3']);
        $options = [];
        foreach ($state['rooms'] as $roomstate) {
            $options[(int)$roomstate['room']->id] = $roomstate['room']->roomname;
        }
        foreach ($state['rooms'] as $roomstate) {
            $html .= \html_writer::start_div('generalbox mb-3', ['data-room-id' => $roomstate['room']->id]);
            $html .= \html_writer::tag('h3', s($roomstate['room']->roomname));
            $mentor = $contacts[(int)$roomstate['room']->id] ?? null;
            $html .= \html_writer::tag('p', get_string('your_room_mentor', 'local_web3talents') . ': '
                . ($mentor ? s(fullname($mentor)) : get_string('your_room_mentor_pending', 'local_web3talents')));
            $table = new \html_table();
            $table->head = [get_string('group', 'local_web3talents'), get_string('members', 'local_web3talents'),
                get_string('topic', 'local_web3talents'), get_string('assignment_reason', 'local_web3talents')];
            if ($canmove) {
                $table->head[] = get_string('move_to_room', 'local_web3talents');
            }
            foreach ($roomstate['assignments'] as $assignment) {
                $row = [s($assignment['pgroup']->name), s(implode(', ', array_map('fullname', $assignment['members']))),
                    $assignment['topic'] ? format_string($assignment['topic']->name) : get_string('none'),
                    s($assignment['reason'])];
                if ($canmove) {
                    $groupid = (int)$assignment['pgroup']->id;
                    $form = \html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false),
                        'class' => 'd-flex gap-2', 'data-room-move' => $groupid]);
                    foreach (['action' => 'move', 'roundid' => $state['round']->id, 'resultid' => $state['result']->id,
                        'pgroupid' => $groupid, 'sesskey' => sesskey()] as $name => $value) {
                        $form .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
                    }
                    $form .= \html_writer::select($options, 'targetroomid', $roomstate['room']->id, false,
                        ['id' => 'move-room-' . $groupid, 'class' => 'form-select',
                            'aria-label' => get_string('room_move_label', 'local_web3talents', $assignment['pgroup']->name)]);
                    $form .= \html_writer::tag('button', get_string('move', 'local_web3talents'),
                        ['type' => 'submit', 'class' => 'btn btn-secondary btn-sm']);
                    $form .= \html_writer::end_tag('form');
                    $row[] = $form;
                }
                $table->data[] = $row;
            }
            $html .= \html_writer::table($table) . \html_writer::end_div();
        }
        return $html;
    }
}
