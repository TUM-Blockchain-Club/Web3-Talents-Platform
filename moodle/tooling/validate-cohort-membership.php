<?php
/** Isolated fixture-only lifecycle. All changes roll back; outgoing mail disabled. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->libdir . '/grouplib.php');
require_once($CFG->dirroot . '/group/lib.php');
use local_web3talents\local\cohort_membership_service as membership;
function membercheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
function memberdenied(callable $fn, string $label): void {
    $denied = false; try { $fn(); } catch (moodle_exception $e) { $denied = true; }
    membercheck($denied, $label);
}
$before = [$DB->count_records('user'), $DB->count_records('user_enrolments')];
$tx = $DB->start_delegated_transaction(); $rollback = new RuntimeException('Intentional rollback');
try {
    $admin = get_admin(); \core\session\manager::set_user($admin);
    $category = $DB->get_field_sql('SELECT MIN(id) FROM {course_categories}');
    $course = create_course((object)['fullname' => 'Membership fixture', 'shortname' => 'membership-' . time(), 'category' => $category]);
    $other = create_course((object)['fullname' => 'Other cohort fixture', 'shortname' => 'other-membership-' . time(), 'category' => $category]);
    set_config('fundamentals_course_shortname', $course->shortname, 'local_web3talents');
    $ctx = context_course::instance($course->id); $otherctx = context_course::instance($other->id);
    $manual = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
    $otherinstance = $DB->get_record('enrol', ['courseid' => $other->id, 'enrol' => 'manual'], '*', MUST_EXIST);
    $instance->customint1 = ENROL_DO_NOT_SEND_EMAIL; $otherinstance->customint1 = ENROL_DO_NOT_SEND_EMAIL;
    $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    $id = user_create_user((object)['username' => 'membership.fixture.' . time(), 'auth' => 'manual', 'confirmed' => 1,
        'firstname' => 'Synthetic', 'lastname' => 'Participant', 'email' => 'membership@example.invalid',
        'mnethostid' => $CFG->mnet_localhost_id, 'firstaccess' => time(), 'password' => AUTH_PASSWORD_NOT_CACHED], false, false);
    $user = $DB->get_record('user', ['id' => $id]);
    $manual->enrol_user($instance, $id, $studentrole);
    $manual->enrol_user($otherinstance, $id, $studentrole);
    // Synthetic duplicate-method fixtures exercise defensive handling of migrated enrolments.
    $duplicate = clone $instance; unset($duplicate->id);
    $extraid = $DB->insert_record('enrol', $duplicate);
    $extra = $DB->get_record('enrol', ['id' => $extraid]);
    $manual->enrol_user($extra, $id, $studentrole);
    $oldid = $DB->insert_record('enrol', $duplicate);
    $old = $DB->get_record('enrol', ['id' => $oldid]);
    $manual->enrol_user($old, $id, $studentrole, 0, 0, ENROL_USER_SUSPENDED);
    $groupid = groups_create_group((object)['courseid' => $course->id, 'name' => 'Historical group']);
    groups_add_member($groupid, $id);
    $enrolcount = $DB->count_records('user_enrolments');
    $resetcount = $DB->count_records('user_password_resets');
    $preview = membership::preview($course->id, $id, 'remove');
    membercheck(is_enrolled($ctx, $id, '', true) && count($preview['changed']) === 2, 'Preview is read-only and covers every active manual enrolment');
    membership::apply($preview);
    membercheck(!is_enrolled($ctx, $id, '', true) && is_enrolled($otherctx, $id, '', true), 'Removal blocks only selected course, not other cohorts');
    membercheck(!isset(\local_web3talents\local\participant_setup_service::rows($course)[$id])
        && !isset(\local_web3talents\local\team_draft_service::participants($course)[$id]), 'Removed participant excluded from counts and future team drafts');
    membercheck($DB->get_record('user', ['id' => $id]) == $user && groups_is_member($groupid, $id)
        && user_has_role_assignment($id, $studentrole, $ctx->id) && $DB->count_records('user_enrolments') === $enrolcount,
        'User account, group membership, roles and enrolment records preserved');
    membercheck(isset(membership::removed($course->id)[$id]) && !membership::removed($other->id), 'Removed list is course scoped');
    memberdenied(fn() => \local_web3talents\local\direct_participant_service::preview('Synthetic', 'Participant', $user->email, $course->id),
        'Add participant cannot bypass the restore workflow');
    memberdenied(fn() => membership::apply($preview), 'Replayed removal rejected');
    $restore = membership::preview($course->id, $id, 'restore');
    membership::apply($restore);
    membercheck(is_enrolled($ctx, $id, '', true) && !membership::removed($course->id), 'Restore returns course access and clears removed marker');
    membercheck((int)$DB->get_field('user_enrolments', 'status', ['enrolid' => $oldid, 'userid' => $id]) === ENROL_USER_SUSPENDED,
        'Restore does not activate a previously suspended enrolment');
    membercheck(isset(\local_web3talents\local\participant_setup_service::rows($course)[$id])
        && isset(\local_web3talents\local\team_draft_service::participants($course)[$id]), 'Restored activated student returns to counts and team eligibility');
    memberdenied(fn() => membership::apply($restore), 'Replayed restore rejected');
    memberdenied(fn() => membership::preview($course->id, $admin->id, 'remove'), 'Administrator cannot be removed');
    $teacher = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']); role_assign($teacher, $id, $ctx->id);
    memberdenied(fn() => membership::preview($course->id, $id, 'remove'), 'Dual-role mentor protected');
    role_unassign($teacher, $id, $ctx->id);
    \core\session\manager::set_user($user);
    memberdenied(fn() => membership::preview($course->id, $id, 'remove'), 'Student cannot invoke preview');
    memberdenied(fn() => membership::apply($preview), 'Student cannot invoke mutation');
    \core\session\manager::set_user($admin);
    $preview = membership::preview($course->id, $id, 'remove');
    $manual->update_user_enrol($instance, $id, null, time() - 10);
    memberdenied(fn() => membership::apply($preview), 'Changed enrolment invalidates confirmation');
    membercheck(is_enrolled($ctx, $id, '', true), 'Stale preview has no partial suspension');
    membership::apply(membership::preview($course->id, $id, 'remove'));
    $manual->update_user_enrol($instance, $id, null, time() - 20);
    memberdenied(fn() => membership::preview($course->id, $id, 'restore'), 'External enrolment changes are not silently undone by restore');
    membercheck($DB->count_records('user_password_resets') === $resetcount, 'No password-reset links generated');
    $_GET = ['status' => 'removed']; $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start(); require($CFG->dirroot . '/local/web3talents/participant_setup.php'); $html = ob_get_clean();
    membercheck(str_contains($html, 'Restore access') && str_contains($html, 'Search name or email'), 'Removed tab renders restore action and search');
} finally {
    try { $tx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
membercheck([$DB->count_records('user'), $DB->count_records('user_enrolments')] === $before, 'All fixtures rolled back; no live participants or emails touched');
