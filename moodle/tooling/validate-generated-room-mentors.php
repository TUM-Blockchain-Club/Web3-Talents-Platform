<?php
/** Isolated regression: generation, available-only mentors, student visibility and permissions. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
use local_web3talents\local\room_mentor_service as workflow;
use local_web3talents\local\room_assignment_service as rooms;
use local_web3talents\local\topic_round_service as topics;
use local_web3talents\local\participation_service as participation;
use local_web3talents\local\mentor_grading_service as grading;
use local_web3talents\output\student_mentor as contact;
function rmcheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
function rmdenied(callable $fn, string $label): void {
    $denied = false;
    try { $fn(); } catch (moodle_exception $e) { $denied = true; }
    rmcheck($denied, $label);
}
$tx = $DB->start_delegated_transaction(); $rollback = new RuntimeException('Intentional rollback');
try {
    $admin = get_admin(); \core\session\manager::set_user($admin);
    $now = time(); $times = ['timecreated' => $now, 'timemodified' => $now];
    $course = create_course((object)['fullname' => 'Generated mentors fixture', 'shortname' => 'room-mentors-' . $now,
        'category' => $DB->get_field_sql('SELECT MIN(id) FROM {course_categories}')]);
    $manual = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
    $instance->customint1 = ENROL_DO_NOT_SEND_EMAIL;
    $mentorrole = $DB->record_exists('role', ['shortname' => 'web3tmentor']) ? 'web3tmentor' : 'editingteacher';
    $users = [];
    for ($i = 0; $i < 13; $i++) {
        $role = $DB->get_field('role', 'id', ['shortname' => $i < 8 ? 'student' : $mentorrole], MUST_EXIST);
        $id = user_create_user((object)['username' => 'room-mentors.' . $now . '.' . $i, 'auth' => 'manual',
            'confirmed' => 1, 'firstname' => 'Synthetic', 'lastname' => 'Person ' . $i, 'email' => "mentorfixture{$i}@example.invalid",
            'mnethostid' => $CFG->mnet_localhost_id, 'password' => AUTH_PASSWORD_NOT_CACHED], false, false);
        $manual->enrol_user($instance, $id, $role); $users[] = $DB->get_record('user', ['id' => $id]);
    }
    $set = $DB->insert_record('local_w3t_pset', $times + ['courseid' => $course->id, 'name' => 'Fixture', 'active' => 1]);
    foreach (array_slice($users, 0, 8) as $i => $user) {
        topics::create_partner_group($set, 'Test team ' . $i, [$user->id]);
    }
    $round = topics::create_round($course->id, $set, 'Fixture round', $now - 100, $now + 100);
    $round->status = topics::STATUS_FINALIZED; $DB->update_record('local_w3t_round', $round);
    $session = participation::create_session($course->id, 'Presentation fixture', $now + WEEKSECS, '', $admin->id);
    $other = participation::create_session($course->id, 'Other session', $now + 2 * WEEKSECS, '', $admin->id);
    foreach ([8 => 'available', 9 => 'tentative', 10 => 'unavailable', 12 => 'available'] as $i => $status) {
        $DB->insert_record('local_w3t_mavail', $times + ['sessionid' => $session->id, 'userid' => $users[$i]->id,
            'availability' => $status, 'notes' => '']);
    }
    $DB->set_field('user', 'suspended', 1, ['id' => $users[12]->id]);
    rmdenied(fn() => workflow::generate($round->id, 2, 0, $admin->id), 'Missing presentation session rejected');
    $DB->set_field('local_w3t_session', 'courseid', SITEID, ['id' => $other->id]);
    rmdenied(fn() => workflow::generate($round->id, 2, $other->id, $admin->id), 'Foreign-course session rejected');
    $DB->set_field('local_w3t_session', 'courseid', $course->id, ['id' => $other->id]);
    rmdenied(fn() => workflow::generate($round->id, 2, $session->id, $users[0]->id), 'Student cannot generate');
    rmdenied(fn() => workflow::generate($round->id, 2, $session->id, $users[8]->id), 'Mentor cannot generate');
    $result = workflow::generate($round->id, 2, $session->id, $admin->id);
    $assigned = grading::get_assignments_by_room($session->id, $result->id);
    rmcheck(count($assigned) === 1 && (int)reset($assigned)->mentorid === (int)$users[8]->id,
        'Only Available mentor assigned; tentative, unavailable, unanswered and suspended excluded');
    rmcheck((int)$DB->get_field('local_w3t_room_result', 'sessionid', ['id' => $result->id]) === (int)$session->id,
        'Presentation session persisted with allocation');
    $state = rooms::get_result_state($result->id);
    $panel = \local_web3talents\output\room_assignment_panel::render($state);
    rmcheck(str_contains($panel, get_string('room_mentors_uncovered', 'local_web3talents', 1)), 'Uncovered room flagged to admin');
    rmcheck(str_contains($panel, 'data-region="room-auto-assign-mentors"')
        && str_contains($panel, 'value="autoassignmentors"'), 'Room page offers admin auto-assignment');
    rmcheck(str_contains($panel, 'data-region="room-mentor-editor"')
        && str_contains($panel, 'value="assignmentor"') && str_contains($panel, 'name="mentorid"')
        && !str_contains($panel, '/mentor_grading.php'), 'Admin room page contains manual mentor editor, not a detour to grading');
    foreach ([0, 8] as $i) {
        \core\session\manager::set_user($users[$i]);
        rmcheck(!str_contains(\local_web3talents\output\room_assignment_panel::render($state),
            'data-region="room-auto-assign-mentors"'), 'Non-admin cannot see room auto-assignment button');
        rmdenied(fn() => workflow::fill_available($course->id, $result->id, $round->id, $users[$i]->id),
            'Non-admin cannot submit room auto-assignment');
        rmcheck(\local_web3talents\output\room_mentor_editor::render($state) === '',
            'Non-admin cannot see manual mentor editor');
        rmdenied(fn() => workflow::assign($course->id, $result->id, $round->id,
            (int)reset($assigned)->roomid, $users[8]->id, $users[$i]->id), 'Non-admin cannot submit manual mentor assignment');
    }
    \core\session\manager::set_user($admin);
    rmdenied(fn() => workflow::fill_available(SITEID, $result->id, $round->id, $admin->id),
        'Room action rejects a foreign-course result');
    rmdenied(fn() => workflow::fill_available($course->id, $result->id, $round->id + 1, $admin->id),
        'Room action rejects a mismatched round');
    $roomid = (int)reset($assigned)->roomid;
    rmdenied(fn() => workflow::assign(SITEID, $result->id, $round->id, $roomid, $users[8]->id, $admin->id),
        'Manual assignment rejects foreign-course results');
    rmdenied(fn() => workflow::assign($course->id, $result->id, $round->id + 1, $roomid, $users[8]->id, $admin->id),
        'Manual assignment rejects mismatched rounds');
    rmdenied(fn() => workflow::assign($course->id, $result->id, $round->id, -1, $users[8]->id, $admin->id),
        'Manual assignment rejects a room outside the saved allocation');
    $originalgroups = $DB->get_records('local_w3t_room_group', ['resultid' => $result->id], 'id');
    workflow::assign($course->id, $result->id, $round->id, $roomid, 0, $admin->id);
    rmcheck(!isset(grading::get_assignments_by_room($session->id, $result->id)[$roomid]), 'Admin can clear a room mentor');
    workflow::assign($course->id, $result->id, $round->id, $roomid, $users[8]->id, $admin->id);
    rmcheck((int)grading::get_assignments_by_room($session->id, $result->id)[$roomid]->mentorid === (int)$users[8]->id
        && $originalgroups == $DB->get_records('local_w3t_room_group', ['resultid' => $result->id], 'id'),
        'Admin assignment uses the saved session and leaves student teams unchanged');
    $placement = $DB->get_record('local_w3t_room_group', ['resultid' => $result->id, 'roomid' => $roomid], '*', IGNORE_MULTIPLE);
    $studentid = $DB->get_field('local_w3t_pmember', 'userid', ['pgroupid' => $placement->pgroupid]);
    \core\session\manager::set_user($DB->get_record('user', ['id' => $studentid]));
    $html = contact::render($course, $round);
    rmcheck(str_contains($html, fullname($users[8])) && str_contains($html, '/user/view.php')
        && !str_contains($html, $users[8]->email), 'Own mentor and profile shown without private email');
    rmcheck(str_contains(\local_web3talents\output\team_card::render($course), fullname($users[8]))
        && str_contains(\local_web3talents\output\final_topic_assignment::render($course, $round), fullname($users[8])),
        'Mentor visible on team card and final topic card');
    $wrong = clone $course; $wrong->id = SITEID;
    rmcheck(contact::render($wrong, $round) === '', 'Cross-course contact hidden');
    $open = clone $round; $open->status = topics::STATUS_OPEN;
    rmcheck(contact::render($course, $open) === '', 'No old mentor leaks into open selection');
    \core\session\manager::set_user($admin);
    rmdenied(fn() => grading::auto_assign_available_mentors($other->id, $result->id, $admin->id),
        'Cannot use another session availability on bound rooms');
    $DB->set_field('local_w3t_mavail', 'availability', 'available', ['sessionid' => $session->id, 'userid' => $users[9]->id]);
    $placements = $DB->get_records('local_w3t_room_group', ['resultid' => $result->id], 'id');
    $counts = workflow::fill_available($course->id, $result->id, $round->id, $admin->id);
    rmcheck($counts['created'] === 1 && $placements == $DB->get_records('local_w3t_room_group',
        ['resultid' => $result->id], 'id'), 'Room action fills one vacancy without moving teams');
    $filled = grading::get_assignments_by_room($session->id, $result->id);
    rmcheck(count($filled) === 2 && (int)$filled[$roomid]->mentorid === (int)$users[8]->id,
        'Fill gaps uses newly available mentors without moving existing mentor');
    \core\session\manager::set_user($DB->get_record('user', ['id' => $studentid]));
    rmcheck(!str_contains(contact::render($course, $round), fullname($users[9])), 'Student never sees another room mentor');
    \core\session\manager::set_user($admin);
    rmcheck(count(\local_web3talents\local\mentor_room_access::attendance_students($session->id, $users[8]->id)) === 4,
        'Generated mentor assignment grants only that room attendance access');
    workflow::fill_available($course->id, $result->id, $round->id, $admin->id);
    rmcheck(count(grading::get_assignments_by_room($session->id, $result->id)) === 2, 'Repeated auto-fill is idempotent');
    // The weekly checklist does not wait for grades of a demo account placed in a room.
    $studentcount = static fn(): int => (int)(\local_web3talents\local\weekly_status_service::facts((int)$course->id)['students'] ?? -1);
    rmcheck($studentcount() === 8, 'Weekly checklist counts every placed student');
    set_config('demo_accounts', $users[7]->email, 'local_web3talents');
    rmcheck($studentcount() === 7, 'Weekly checklist leaves a placed demo account out');
    set_config('demo_accounts', '', 'local_web3talents');
    $new = workflow::generate($round->id, 2, $session->id, $admin->id);
    rmcheck(!$DB->record_exists('local_w3t_room_mentor', ['resultid' => $result->id])
        && count(grading::get_assignments_by_room($session->id, $new->id)) === 2,
        'Regeneration replaces stale mentor assignments along with rooms');
    $empty = workflow::generate($round->id, 2, $other->id, $admin->id);
    rmcheck(workflow::session_id($empty) === (int)$other->id && workflow::contacts($empty) === [],
        'No available mentors leaves explicit pending coverage, retaining chosen session');
    \core\session\manager::set_user($DB->get_record('user', ['id' => $studentid]));
    rmcheck(str_contains(contact::render($course, $round), 'Not assigned yet'), 'Student sees honest pending state');
    \core\session\manager::set_user($admin);
    set_config('fundamentals_course_shortname', $course->shortname, 'local_web3talents');
    $_SERVER['REQUEST_METHOD'] = 'GET'; $_GET = ['roundid' => $round->id];
    ob_start(); require($CFG->dirroot . '/local/web3talents/room_assignments.php'); $page = ob_get_clean();
    rmcheck(str_contains($page, 'id="mentor-sessionid"') && str_contains($page, 'name="sessionid"')
        && str_contains($page, 'available mentors') && str_contains($page, get_string('room_mentors_uncovered', 'local_web3talents', 2)),
        'Admin generation page renders session selector, availability counts and coverage warning');
    $doc = new DOMDocument();
    @$doc->loadHTML($page);
    $xpath = new DOMXPath($doc);
    $form = '//form[@id="room-generation" and @method="post" and not(ancestor::details)]';
    $settings = $form . '/fieldset[@id="room-generation-settings"]';
    rmcheck($xpath->query($form . '/button[@type="submit" and normalize-space(.)="Regenerate rooms"]')->length === 1 &&
        $xpath->query($settings . '//select[@name="sessionid" and not(ancestor::details)]/option[@selected and @value="' . $other->id . '"]')->length === 1 &&
        $xpath->query($settings . '//input[@name="roomcount" and @value="2" and not(ancestor::details)]')->length === 1,
        'Regeneration is primary and its saved session and room count are always visible');
    $details = '//details[@id="room-details" and not(@open)]';
    rmcheck($xpath->query($details . '//*[@id="room-assignment-panel"]')->length === 1 &&
        $xpath->query($details . '//a[contains(@href, "downloadinternal")]')->length === 1,
        'The allocation, mentor tools and exports are collapsed by default');
    foreach (['Generate and adjust hidden', 'Latest finalized round:', 'Choose the presentation session for this topic round',
            'Review these warnings before the session', 'Presentation session (for mentor availability)'] as $copy) {
        rmcheck(!str_contains($page, $copy), 'Obsolete room help is absent: ' . $copy);
    }
    rmcheck(str_contains($page, 'data-region="room-auto-assign-mentors"'),
        'Full room page includes the auto-assignment form');
    rmcheck(str_contains($page, 'data-region="room-mentor-editor"'),
        'Full admin room page includes the manual mentor editor');
} catch (\Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage() . PHP_EOL . $e->getTraceAsString() . PHP_EOL;
    throw $e;
} finally {
    try { $tx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
echo "Fixtures rolled back; no emails sent.\n";
