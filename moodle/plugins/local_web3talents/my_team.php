<?php
/** Student's active team. Never accepts another user ID or exposes admin drafts. */
require_once(__DIR__ . '/../../config.php');
$course = \local_web3talents\local\participation_service::get_configured_course();
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/web3talents:viewstudentrooms', $context);
if (!is_enrolled($context, $USER, '', true) && !has_capability('local/web3talents:manage', $context)) {
    throw new moodle_exception('notenrolled', 'enrol');
}
$PAGE->set_url(new moodle_url('/local/web3talents/my_team.php'));
$PAGE->set_context($context);
$PAGE->set_title('My team');
$PAGE->set_heading('My team');
$PAGE->set_cacheable(false);
echo $OUTPUT->header();
echo $OUTPUT->heading('My team');
echo \local_web3talents\output\team_card::render($course);
echo html_writer::link(new moodle_url('/local/web3talents/choose_topic.php'), 'Choose weekly topic', ['class' => 'btn btn-primary me-2']);
echo html_writer::link(new moodle_url('/course/view.php', ['id' => $course->id]), 'Back to course', ['class' => 'btn btn-secondary']);
echo $OUTPUT->footer();
