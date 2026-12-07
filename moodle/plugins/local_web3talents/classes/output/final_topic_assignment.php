<?php
namespace local_web3talents\output;

use local_web3talents\local\room_assignment_service;
use local_web3talents\local\topic_round_service;

/** Show the signed-in student's actual allocation, not their earlier preference. */
class final_topic_assignment {
    public static function render(\stdClass $course, \stdClass $round): string {
        global $DB, $USER;
        $context = \context_course::instance($course->id);
        if ((int)$round->courseid !== (int)$course->id || $round->status !== topic_round_service::STATUS_FINALIZED
                || !is_enrolled($context, $USER, '', true)
                || !has_capability('local/web3talents:viewstudentrooms', $context)) {
            return '';
        }
        $group = topic_round_service::get_partner_group_for_user((int)$round->partnersetid, (int)$USER->id);
        // Scope to this round: a previous week's allocation must never appear here.
        $result = room_assignment_service::get_latest_result((int)$round->id);
        if (!$group || !$result || (int)$result->courseid !== (int)$course->id) { return ''; }
        $placement = $DB->get_record('local_w3t_room_group', ['resultid' => $result->id, 'pgroupid' => $group->id]);
        if (!$placement) { return ''; }
        $topic = $DB->get_record('local_w3t_topic', ['id' => $placement->topicid, 'roundid' => $round->id]);
        $room = $DB->get_record('local_w3t_room', ['id' => $placement->roomid, 'resultid' => $result->id]);
        if (!$topic || !$room) { return ''; }
        $content = \html_writer::tag('h3', get_string('final_topic_assignment', 'local_web3talents'));
        $content .= \html_writer::tag('p', get_string('final_topic_assignment_details', 'local_web3talents',
            (object)['team' => s($group->name), 'topic' => s($topic->name), 'room' => s($room->roomname)]));
        $content .= \html_writer::tag('p', get_string('final_topic_assignment_help', 'local_web3talents'));
        $content .= student_mentor::render($course, $round);
        $content .= \html_writer::link(new \moodle_url('/local/web3talents/my_room.php'),
            get_string('my_room_assignment', 'local_web3talents'), ['class' => 'btn btn-primary']);
        return \html_writer::div($content, 'card card-body mb-4', ['id' => 'w3t-final-topic-assignment']);
    }
}
