<?php
/** Loaded inside the isolated regression test transaction only. */
if (!defined('CLI_SCRIPT') || $CFG->dbname !== 'reviewtest' || empty($CFG->noemailever)) {
    throw new RuntimeException('Isolated test only');
}
use local_web3talents\local\participation_service as attendance;
use local_web3talents\local\mentor_room_access as access;
use local_web3talents\local\zoom_attendance_service as zoom;
function mentor_denied(callable $action, string $label): void {
    $denied = false;
    try { $action(); } catch (moodle_exception $e) { $denied = true; }
    mentor_check($denied, $label);
}
$admin = (int)get_admin()->id;
\core\session\manager::set_user(get_admin());
$course = attendance::get_configured_course();
require_once($CFG->dirroot . '/user/lib.php');
$manual = enrol_get_plugin('manual');
$instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
if (!$instance) {
    $instanceid = $manual->add_instance($course);
} else {
    $instanceid = (int)$instance->id;
}
foreach (['student', 'student', 'student', 'editingteacher', 'editingteacher'] as $index => $role) {
    $username = 'scope.test.' . time() . '.' . $index;
    $userid = user_create_user((object)['username' => $username, 'auth' => 'manual', 'confirmed' => 1,
        'firstname' => 'Scope', 'lastname' => 'Test ' . $index, 'email' => $username . '@example.invalid',
        'mnethostid' => $CFG->mnet_localhost_id, 'password' => AUTH_PASSWORD_NOT_CACHED], false, false);
    $roleid = (int)$DB->get_field('role', 'id', ['shortname' => $role], MUST_EXIST);
    $manual->enrol_user($DB->get_record('enrol', ['id' => $instanceid], '*', MUST_EXIST), $userid, $roleid);
}
$studentids = array_keys(attendance::get_students($course));
$mentorids = array_keys(attendance::get_mentors($course));
mentor_check(count($studentids) >= 3 && count($mentorids) >= 2, 'Isolated course has test actors');
[$student1, $student2, $student3] = array_map('intval', array_slice($studentids, 0, 3));
[$mentor1, $mentor2] = array_map('intval', array_slice($mentorids, 0, 2));
$now = time();
$times = ['timecreated' => $now, 'timemodified' => $now];
$session = attendance::create_session($course->id, 'Room access test ' . $now, $now, '', $admin);
$sessionid = (int)$session->id;
$empty = attendance::create_session($course->id, 'Unassigned test ' . $now, $now, '', $admin);
$pset = $DB->insert_record('local_w3t_pset', $times + ['courseid' => $course->id, 'name' => 'Scope test']);
$round = $DB->insert_record('local_w3t_round', $times + ['courseid' => $course->id, 'partnersetid' => $pset,
    'name' => 'Scope test', 'opentime' => $now, 'closetime' => $now + 3600]);
$resultid = $DB->insert_record('local_w3t_room_result', $times + ['courseid' => $course->id, 'roundid' => $round,
    'roomcount' => 2, 'generatedby' => $admin]);
$rooms = [];
foreach ([[$student1, $student2], [$student3]] as $index => $members) {
    $room = $DB->insert_record('local_w3t_room', ['resultid' => $resultid, 'roomname' => 'Scope room ' . $index]);
    $rooms[] = (int)$room;
    $group = $DB->insert_record('local_w3t_pgroup', $times + ['partnersetid' => $pset, 'name' => 'Group ' . $index]);
    foreach ($members as $userid) {
        $DB->insert_record('local_w3t_pmember', ['pgroupid' => $group, 'userid' => $userid, 'timecreated' => $now]);
    }
    $topic = $DB->insert_record('local_w3t_topic', $times + ['roundid' => $round, 'name' => 'Test ' . $index]);
    $DB->insert_record('local_w3t_room_group', ['resultid' => $resultid, 'roomid' => $room,
        'pgroupid' => $group, 'topicid' => $topic, 'assignmentreason' => 'chosen']);
    $DB->insert_record('local_w3t_room_mentor', $times + ['sessionid' => $sessionid, 'resultid' => $resultid,
        'roomid' => $room, 'mentorid' => $index ? $mentor2 : $mentor1, 'assignedby' => $admin]);
}
[$room1, $room2] = $rooms;
$state = \local_web3talents\local\room_assignment_service::get_result_state($resultid);
mentor_check(count(access::attendance_students($sessionid, $mentor1)) === 2
    && !isset(access::attendance_students($sessionid, $mentor1)[$student3]), 'Attendance roster contains only assigned-room students');
mentor_check(count(access::attendance_students($sessionid, $admin)) === count($studentids), 'Admin retains the full course roster');
mentor_check(access::attendance_students($empty->id, $mentor1) === [], 'No assignment never falls back to the full course');
mentor_denied(fn() => access::attendance_students($sessionid, $student1), 'Student cannot access mentor attendance');
mentor_denied(fn() => attendance::create_session($course->id, 'Forbidden', $now, '', $mentor1), 'Mentor cannot create a session');
mentor_denied(fn() => attendance::update_session($sessionid, 'Forbidden', $now, '', $mentor1), 'Mentor cannot edit a session');
attendance::update_session($sessionid, $session->name, $now + 60, 'Admin edit', $admin);
mentor_check(attendance::get_session($sessionid)->notes === 'Admin edit', 'Admin can edit sessions');
mentor_denied(fn() => zoom::review($sessionid, 0, $student1, $mentor1), 'Mentor cannot access course-wide Zoom identity review');
attendance::save_attendance_bulk($sessionid, [$student1 => ['status' => 'present', 'notes' => 'Own room']], $mentor1);
mentor_check(attendance::get_attendance_by_user($sessionid)[$student1]->status === 'present', 'Mentor can mark their own student');
mentor_denied(fn() => attendance::save_attendance_bulk($sessionid,
    [$student1 => ['status' => 'absent'], $student3 => ['status' => 'present']], $mentor1), 'Forged mixed-room attendance batch rejected');
mentor_check(attendance::get_attendance_by_user($sessionid)[$student1]->status === 'present', 'Rejected batch has no partial attendance writes');
mentor_denied(fn() => attendance::save_attendance($sessionid, $student3, 'present', 0, '', $mentor1), 'Single attendance write cannot bypass scope');
$DB->set_field('local_w3t_attendance', 'participation', 4, ['sessionid' => $sessionid, 'userid' => $student1]);
attendance::save_attendance($sessionid, $student1, 'late', 1, 'Updated attendance', $mentor1);
mentor_check((int)attendance::get_attendance_by_user($sessionid)[$student1]->participation === 4, 'Retired score cannot be changed and history is preserved');
mentor_denied(fn() => \local_web3talents\local\mentor_grading_service::save_grade(
    $sessionid, $resultid, $room2, $student3, 5, '', $mentor1), 'Mentor cannot grade another room');
mentor_denied(fn() => \local_web3talents\local\mentor_grading_service::save_grade(
    $empty->id, $resultid, $room1, $student1, 5, '', $mentor1), 'Another session grants no grading access');
$source = file_get_contents($CFG->dirroot . '/local/web3talents/participation.php');
mentor_check(!str_contains($source, '"participation[') && !str_contains($source, "required_param_array('participation'"),
    'Legacy participation control and request field removed');
