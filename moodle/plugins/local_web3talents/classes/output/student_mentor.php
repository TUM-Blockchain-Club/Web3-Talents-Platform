<?php
namespace local_web3talents\output;

use local_web3talents\local\room_assignment_service;
use local_web3talents\local\room_mentor_service;
use local_web3talents\local\topic_round_service;

/** A student's own room mentor, never the whole mentor roster or private email addresses. */
class student_mentor {
    public static function render(\stdClass $course, \stdClass $round): string {
        global $DB, $USER;
        $context = \context_course::instance($course->id);
        if ((int)$round->courseid !== (int)$course->id || $round->status !== topic_round_service::STATUS_FINALIZED
                || !is_enrolled($context, $USER, '', true)
                || !has_capability('local/web3talents:viewstudentrooms', $context)) { return ''; }
        $group = topic_round_service::get_partner_group_for_user((int)$round->partnersetid, (int)$USER->id);
        $result = room_assignment_service::get_latest_result((int)$round->id);
        if (!$group || !$result || (int)$result->courseid !== (int)$course->id) { return ''; }
        $placement = $DB->get_record('local_w3t_room_group', ['resultid' => $result->id, 'pgroupid' => $group->id]);
        if (!$placement) { return ''; }
        $mentor = room_mentor_service::contacts($result)[(int)$placement->roomid] ?? null;
        $content = \html_writer::tag('strong', get_string('your_room_mentor', 'local_web3talents')) . ': ';
        if ($mentor) {
            $content .= \html_writer::link(new \moodle_url('/user/view.php', ['id' => $mentor->id, 'course' => $course->id]),
                s(fullname($mentor))) . '. ' . get_string('your_room_mentor_help', 'local_web3talents');
        } else {
            $content .= get_string('your_room_mentor_pending', 'local_web3talents');
        }
        return \html_writer::div($content, 'mt-3 mb-3', ['data-region' => 'my-room-mentor']);
    }
}
