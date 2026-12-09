<?php
namespace local_web3talents\output;

defined('MOODLE_INTERNAL') || die();

/** Admin-only manual mentor assignment within the room-management workflow. */
class room_mentor_editor {
    public static function render(array $state): string {
        global $DB;
        $courseid = (int)$state['result']->courseid;
        $context = \context_course::instance($courseid);
        if (!has_capability('local/web3talents:manage', $context)
                || !has_capability('local/web3talents:assignroommentors', $context)) {
            return '';
        }
        $sessionid = \local_web3talents\local\room_mentor_service::session_id($state['result']);
        if (!$sessionid) { return ''; }
        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        $mentors = \local_web3talents\local\participation_service::get_mentors($course);
        $assignments = \local_web3talents\local\mentor_grading_service::get_assignments_by_room(
            $sessionid, (int)$state['result']->id);
        $options = [0 => get_string('unassigned', 'local_web3talents')];
        foreach ($mentors as $mentor) { $options[(int)$mentor->id] = fullname($mentor); }
        $url = new \moodle_url('/local/web3talents/room_assignments.php');
        $table = new \html_table();
        $table->head = [get_string('room', 'local_web3talents'), get_string('mentor', 'local_web3talents'),
            get_string('actions', 'local_web3talents')];
        foreach ($state['rooms'] as $roomstate) {
            $room = $roomstate['room'];
            $mentorid = (int)($assignments[$room->id]->mentorid ?? 0);
            $form = \html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false),
                'class' => 'd-flex gap-2']);
            foreach (['action' => 'assignmentor', 'roundid' => $state['round']->id,
                    'resultid' => $state['result']->id, 'roomid' => $room->id, 'sesskey' => sesskey()] as $name => $value) {
                $form .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
            }
            $form .= \html_writer::select($options, 'mentorid', $mentorid, false,
                ['class' => 'form-select', 'aria-label' => get_string('mentor', 'local_web3talents') . ': ' . $room->roomname]);
            $form .= \html_writer::tag('button', get_string('savechanges'),
                ['type' => 'submit', 'class' => 'btn btn-secondary btn-sm']) . \html_writer::end_tag('form');
            $table->data[] = [s($room->roomname), s($options[$mentorid] ?? $options[0]), $form];
        }
        return \html_writer::div(\html_writer::tag('h3', get_string('mentor_room_assignments_admin', 'local_web3talents'))
            . \html_writer::div(\html_writer::table($table), 'table-responsive'), 'mb-4',
            ['data-region' => 'room-mentor-editor']);
    }
}
