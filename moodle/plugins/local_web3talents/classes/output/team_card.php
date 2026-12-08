<?php
namespace local_web3talents\output;

/** Only the signed-in student's active team, independent of topic-selection windows. */
class team_card {
    public static function render(\stdClass $course): string {
        global $USER;
        $context = \context_course::instance($course->id);
        if (!is_enrolled($context, $USER, '', true)
                || !has_capability('local/web3talents:viewstudentrooms', $context)) {
            return '';
        }
        $set = \local_web3talents\local\topic_round_service::get_active_partner_set((int)$course->id);
        $group = $set ? \local_web3talents\local\topic_round_service::get_partner_group_for_user((int)$set->id, (int)$USER->id) : null;
        $content = \html_writer::tag('h3', 'My team', ['class' => 'h4']);
        if (!$group) {
            $content .= \html_writer::tag('p', 'Your team has not been published yet. It will appear here once the organisers activate the team allocation. You do not need to create your own team.', ['class' => 'mb-0']);
        } else {
            $content .= \html_writer::tag('p', \html_writer::tag('strong', s($group->name)) . ' · ' . s($set->name));
            $items = [];
            foreach (\local_web3talents\local\topic_round_service::get_partner_group_members((int)$group->id) as $member) {
                if (!$member->suspended && is_enrolled($context, $member, '', true)) {
                    $items[] = \html_writer::tag('li', s(fullname($member)) . ((int)$member->id === (int)$USER->id ? ' (you)' : ''));
                }
            }
            $content .= \html_writer::tag('ul', implode('', $items));
            $round = \local_web3talents\local\topic_round_service::get_current_round((int)$course->id);
            if ($round) { $content .= student_mentor::render($course, $round); }
            $content .= \html_writer::tag('p', 'Coordinate with your teammates through the cohort WhatsApp community. Agree on a subtopic together; one member selects it for the whole team when selection opens.', ['class' => 'mb-0']);
        }
        return \html_writer::div($content, 'card card-body mb-4');
    }
}
