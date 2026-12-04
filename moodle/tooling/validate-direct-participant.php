<?php
/** Isolated lifecycle checks, with all fixture records rolled back and email blocked. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
use local_web3talents\local\direct_participant_service as direct;
function directcheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
function directdenied(callable $fn, string $label): void {
    $denied = false;
    try { $fn(); } catch (moodle_exception $e) { $denied = true; }
    directcheck($denied, $label);
}
$before = [$DB->count_records('user'), $DB->count_records('user_enrolments'), $DB->count_records('local_web3talents_app')];
$tx = $DB->start_delegated_transaction();
$rollback = new RuntimeException('Intentional isolated fixture rollback');
try {
    $admin = get_admin(); \core\session\manager::set_user($admin);
    $course = create_course((object)['fullname' => 'Direct participant isolated fixture', 'shortname' => 'direct-fixture-' . time(),
        'category' => $DB->get_field_sql('SELECT MIN(id) FROM {course_categories}')]);
    set_config('fundamentals_course_shortname', $course->shortname, 'local_web3talents');
    $ctx = context_course::instance($course->id);
    $othercourse = create_course((object)['fullname' => 'Future cohort fixture', 'shortname' => 'future-cohort-' . time(),
        'category' => $course->category]);
    $otherctx = context_course::instance($othercourse->id);
    directcheck(isset(direct::available_courses()[$course->id], direct::available_courses()[$othercourse->id]),
        'Course selector lists both manageable cohorts');
    directdenied(fn() => direct::preview('Direct', 'Fixture', 'direct-fixture@example.invalid', SITEID), 'Site home cannot be selected as a course');
    $baseusers = $DB->count_records('user');
    $baseapps = $DB->count_records('local_web3talents_app');
    $resets = $DB->count_records('user_password_resets');
    $preview = direct::preview('Direct', 'Fixture', ' DIRECT-FIXTURE@example.invalid ');
    directcheck($preview['userid'] === 0 && $DB->count_records('user') === $baseusers, 'Preview is read-only and normalises email');
    directdenied(fn() => direct::preview('', 'Fixture', 'not-an-email'), 'Invalid identity rejected');
    directdenied(fn() => direct::add($preview, true), 'Email hold enforced before creating an account');
    directcheck($DB->count_records('user') === $baseusers, 'Blocked email request leaves no account');
    $result = direct::add($preview);
    $user = $DB->get_record('user', ['id' => $result['userid']], '*', MUST_EXIST);
    $password = $user->password;
    $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    directcheck($result['created'] && is_enrolled($ctx, $user, '', true)
        && user_has_role_assignment($user->id, $roleid, $ctx->id), 'New account is immediately enrolled as student');
    directcheck(strlen($password) > 40 && !ctype_xdigit($password)
        && get_user_preferences('auth_forcepasswordchange', 0, $user->id), 'Only a password hash is stored; setup required');
    directcheck($DB->count_records('local_web3talents_app') === $baseapps, 'No application record created');
    directcheck($DB->count_records('user_password_resets') === $resets && $result['mail'] === 'notrequested', 'No email or reset token when unchecked');
    directcheck(isset(\local_web3talents\local\participant_setup_service::rows()[$user->id]), 'Direct participant appears in dashboard roster');
    directcheck(!isset(\local_web3talents\local\team_draft_service::participants($course)[$user->id]), 'Direct participant must complete setup before becoming eligible for teams');
    directdenied(fn() => direct::add($preview), 'Replayed creation preview rejected');
    $existing = direct::preview('Do not', 'Overwrite', $user->email);
    $again = direct::add($existing);
    directcheck($again['alreadyenrolled'] && $DB->count_records('user') === $baseusers + 1, 'Already-enrolled account is a no-op, not a duplicate');
    directcheck($existing['firstname'] === 'Direct' && $DB->get_field('user', 'password', ['id' => $user->id]) === $password, 'Existing profile/password preserved');
    $plugin = enrol_get_plugin('manual');
    $instances = enrol_get_instances($course->id, true);
    $instance = reset($instances);
    $plugin->unenrol_user($instance, $user->id);
    $reuse = direct::preview('Ignored', 'Ignored', $user->email);
    $reused = direct::add($reuse);
    directcheck(!$reused['created'] && $reused['userid'] === (int)$user->id && is_enrolled($ctx, $user, '', true), 'Existing unenrolled account is reused and enrolled');
    $otherpreview = direct::preview('Ignored', 'Ignored', $user->email, $othercourse->id);
    $otherresult = direct::add($otherpreview);
    directcheck(!$otherresult['created'] && $otherresult['userid'] === (int)$user->id
        && is_enrolled($otherctx, $user, '', true) && is_enrolled($ctx, $user, '', true),
        'Existing account can enrol in another selected course without losing the first enrolment');
    $newpreview = direct::preview('Future', 'Participant', 'future-participant@example.invalid', $othercourse->id);
    $newresult = direct::add($newpreview);
    directcheck(is_enrolled($otherctx, $newresult['userid'], '', true) && !is_enrolled($ctx, $newresult['userid'], '', true),
        'New participant enrolled only in selected course, not default course');
    $mail = \local_web3talents\local\invitation_template::render_for_course($user, $othercourse,
        'https://example.invalid/setup', 'https://example.invalid/reset', 7 * DAYSECS);
    directcheck(str_contains($mail['html'], 'Future cohort fixture') && str_contains($mail['html'], 'id=' . $othercourse->id)
        && !str_contains($mail['html'], '2 December') && !str_contains($mail['html'], 'chat.whatsapp.com')
        && str_contains(strtolower($mail['text']), '7 days'), 'Optional email names and links the selected cohort without old dates or community links');
    role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $user->id, $ctx->id);
    \core\session\manager::set_user($user);
    directcheck(isset(direct::available_courses()[$course->id]) && !isset(direct::available_courses()[$othercourse->id]),
        'Course-scoped manager sees only courses they manage');
    directdenied(fn() => direct::preview('Future', 'Participant', 'unallowed@example.invalid', $othercourse->id),
        'Forged course selection rejected server-side');
    directdenied(fn() => direct::add($newpreview), 'Confirmation rechecks target course permission');
    \core\session\manager::set_user($admin);
    role_unassign($DB->get_field('role', 'id', ['shortname' => 'manager']), $user->id, $ctx->id);
    $disabledpreview = direct::preview('Disabled', 'Method', 'disabled-method@example.invalid', $othercourse->id);
    $DB->set_field('enrol', 'status', ENROL_INSTANCE_DISABLED, ['courseid' => $othercourse->id, 'enrol' => 'manual']);
    directcheck(!isset(direct::available_courses()[$othercourse->id]), 'Courses without enabled manual enrolment are excluded');
    directdenied(fn() => direct::add($disabledpreview), 'Disabled enrolment method between preview and confirmation rejected');
    $form = new \local_web3talents\form\direct_participant_form(new moodle_url('/local/web3talents/add_participant.php'));
    $html = $form->render();
    directcheck(str_contains($html, 'name="courseid"') && str_contains($html, 'Review participant'), 'Form renders course selector and review button');
    $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
    directdenied(fn() => direct::preview('Direct', 'Fixture', $user->email), 'Suspended account not silently reactivated');
    $DB->set_field('user', 'suspended', 0, ['id' => $user->id]);
    role_assign($DB->get_field('role', 'id', ['shortname' => 'editingteacher']), $user->id, $ctx->id);
    directdenied(fn() => direct::preview('Direct', 'Fixture', $user->email), 'Mentor account cannot accidentally gain student role');
    role_unassign($DB->get_field('role', 'id', ['shortname' => 'editingteacher']), $user->id, $ctx->id);
    \core\session\manager::set_user($user);
    directdenied(fn() => direct::preview('Blocked', 'User', 'blocked@example.invalid'), 'Student cannot preview/create accounts');
    directdenied(fn() => direct::add($reuse), 'Student cannot invoke enrolment service');
    \core\session\manager::set_user($admin);
    $DB->insert_record('local_web3talents_app', (object)['firstname' => 'Direct', 'lastname' => 'Fixture',
        'email' => $user->email, 'cohortid' => 'fixture', 'status' => 'rejected', 'source' => 'manual',
        'timecreated' => time(), 'timemodified' => time()]);
    directdenied(fn() => direct::preview('Direct', 'Fixture', $user->email), 'Existing application decision cannot be bypassed');
    $tx->rollback($rollback);
} catch (Throwable $e) {
    if ($e !== $rollback) { throw $e; }
}
directcheck($before === [$DB->count_records('user'), $DB->count_records('user_enrolments'), $DB->count_records('local_web3talents_app')], 'All fixture accounts and enrolments rolled back');
