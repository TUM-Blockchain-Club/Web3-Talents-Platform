<?php
/** Isolated regression for automatically allocated topics; all fixtures roll back. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
use local_web3talents\output\final_topic_assignment as card;
use local_web3talents\local\topic_round_service as topics;
function finalcheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
$tx = $DB->start_delegated_transaction(); $rollback = new RuntimeException('Intentional rollback');
try {
    $admin = get_admin(); \core\session\manager::set_user($admin);
    $now = time(); $times = ['timecreated' => $now, 'timemodified' => $now];
    $course = create_course((object)['fullname' => 'Final allocation fixture', 'shortname' => 'final-topic-' . $now,
        'category' => $DB->get_field_sql('SELECT MIN(id) FROM {course_categories}')]);
    $manual = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
    $instance->customint1 = ENROL_DO_NOT_SEND_EMAIL;
    $role = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    $users = [];
    for ($i = 0; $i < 2; $i++) {
        $id = user_create_user((object)['username' => 'final-topic.' . $now . '.' . $i, 'auth' => 'manual',
            'confirmed' => 1, 'firstname' => 'Synthetic', 'lastname' => 'Learner', 'email' => "final{$i}@example.invalid",
            'mnethostid' => $CFG->mnet_localhost_id, 'password' => AUTH_PASSWORD_NOT_CACHED], false, false);
        $manual->enrol_user($instance, $id, $role); $users[] = $DB->get_record('user', ['id' => $id]);
    }
    $set = $DB->insert_record('local_w3t_pset', $times + ['courseid' => $course->id, 'name' => 'Fixture', 'active' => 1]);
    $group = topics::create_partner_group($set, 'Team 23 <test>', [$users[0]->id]);
    $round = topics::create_round($course->id, $set, 'Fixture round', $now - 100, $now + 100);
    $options = array_values($DB->get_records('local_w3t_topic', ['roundid' => $round->id], 'sortorder'));
    \core\session\manager::set_user($users[0]);
    finalcheck(card::render($course, $round) === '', 'Open round keeps normal topic selection');
    $round->status = topics::STATUS_FINALIZED; $DB->update_record('local_w3t_round', $round);
    finalcheck(card::render($course, $round) === '', 'Finalized round without rooms does not fabricate assignment');
    $result = $DB->insert_record('local_w3t_room_result', $times + ['courseid' => $course->id, 'roundid' => $round->id,
        'roomcount' => 1, 'generatedby' => $admin->id]);
    $room = $DB->insert_record('local_w3t_room', ['resultid' => $result, 'roomname' => 'Room2', 'sortorder' => 1]);
    $DB->insert_record('local_w3t_room_group', ['resultid' => $result, 'roomid' => $room, 'pgroupid' => $group->id,
        'topicid' => $options[3]->id, 'assignmentreason' => 'no-choice-balanced', 'sortorder' => 1]);
    $html = card::render($course, $round);
    finalcheck(str_contains($html, s($options[3]->name)) && str_contains($html, 'Room2'), 'Automatic assignment shown without an original choice');
    finalcheck(str_contains($html, 'Team 23 &lt;test&gt;') && !str_contains($html, '<test>'), 'Team names HTML escaped');
    \core\session\manager::set_user($admin);
    $ingroup = function(int $topicid) use ($DB, $round, $users): bool {
        $groupid = $DB->get_field('local_w3t_fgroup', 'moodlegroupid', ['roundid' => $round->id, 'topicid' => $topicid]);
        return $groupid && $DB->record_exists('groups_members', ['groupid' => $groupid, 'userid' => $users[0]->id]);
    };
    $sync = topics::sync_room_topic_groups($result, false);
    finalcheck($sync === ['added' => 1, 'removed' => 0] && $ingroup((int)$options[3]->id), 'Automatically assigned team joins its topic group');
    finalcheck(topics::sync_room_topic_groups($result, false) === ['added' => 0, 'removed' => 0], 'Topic group sync is idempotent');
    $placement = $DB->get_record('local_w3t_room_group', ['resultid' => $result, 'pgroupid' => $group->id], '*', MUST_EXIST);
    $placement->topicid = $options[2]->id; $DB->update_record('local_w3t_room_group', $placement);
    $sync = topics::sync_room_topic_groups($result, false);
    finalcheck($sync === ['added' => 1, 'removed' => 1] && $ingroup((int)$options[2]->id) && !$ingroup((int)$options[3]->id),
        'Changed assignment moves the team to the new topic group');
    finalcheck(!$DB->record_exists('groups_members', ['userid' => $users[1]->id]), 'Participants outside the team are not added');
    $placement->topicid = $options[3]->id; $DB->update_record('local_w3t_room_group', $placement);
    \core\session\manager::set_user($users[0]);
    $DB->insert_record('local_w3t_choice', ['roundid' => $round->id, 'topicid' => $options[0]->id,
        'pgroupid' => $group->id, 'selectedby' => $users[0]->id, 'timeselected' => $now, 'timemodified' => $now]);
    finalcheck(card::render($course, $round) === $html, 'Final allocation takes precedence over original preference');
    $later = topics::create_round($course->id, $set, 'Later round', $now + 200, $now + 300);
    $later->status = topics::STATUS_FINALIZED; $DB->update_record('local_w3t_round', $later);
    finalcheck(card::render($course, $later) === '', 'Earlier allocation cannot leak into a later round');
    $wrongcourse = clone $course; $wrongcourse->id = SITEID;
    finalcheck(card::render($wrongcourse, $round) === '', 'Cross-course round rejected');
    \core\session\manager::set_user($users[1]);
    finalcheck(card::render($course, $round) === '', 'Unassigned participant cannot see another team allocation');
} finally {
    try { $tx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
echo "Fixtures rolled back; no emails sent.\n";
