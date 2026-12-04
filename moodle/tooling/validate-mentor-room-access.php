<?php
/** Read-only deployment checks. Does not change attendance, grades, roles or email state. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
use local_web3talents\local\participation_service as participation;
use local_web3talents\local\mentor_room_access as access;
$course = participation::get_configured_course();
$context = context_course::instance($course->id);
$mentors = participation::get_mentors($course);
$sessions = participation::get_sessions($course->id);
$restricted = 0;
$assigned = 0;
foreach ($mentors as $mentor) {
    if (has_capability('local/web3talents:manage', $context, $mentor)) {
        continue; // An explicit administrator retains administrator access.
    }
    $restricted++;
    foreach ($sessions as $session) {
        $roster = access::attendance_students((int)$session->id, (int)$mentor->id);
        if ($roster) { $assigned++; }
    }
}
echo json_encode([
    'mentor_accounts_with_room_restricted_access' => $restricted,
    'mentor_session_assignments_with_students' => $assigned,
    'sessions' => count($sessions),
    'admin_roster_count' => $sessions ? count(access::attendance_students((int)reset($sessions)->id, (int)get_admin()->id)) : 0,
    'grading_max' => \local_web3talents\local\mentor_grading_service::MAX_GRADE,
    'background_activation_email_enabled' => (bool)get_config('local_web3talents', 'activation_emails_enabled'),
], JSON_PRETTY_PRINT) . PHP_EOL;
