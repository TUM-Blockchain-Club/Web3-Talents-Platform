<?php
/** Full isolated lifecycle: pure drafts, edits, activation, rotation and student privacy. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
use local_web3talents\local\team_draft_service as drafts;
use local_web3talents\local\team_generator as generator;
use local_web3talents\local\topic_round_service as rounds;
use local_web3talents\output\team_card;
function teamcheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
function teamdenied(callable $fn, string $label): void {
    $denied = false;
    try { $fn(); } catch (moodle_exception $e) { $denied = true; }
    teamcheck($denied, $label);
}
function teamcounts(): array {
    global $DB;
    return [$DB->count_records('local_w3t_pset'), $DB->count_records('local_w3t_pgroup'), $DB->count_records('local_w3t_pmember')];
}
for ($n = 2; $n <= 100; $n++) {
    $groups = generator::generate(range(1, $n), []);
    $flat = array_merge(...$groups); sort($flat);
    if ($flat !== range(1, $n) || array_map('count', $groups) !== generator::sizes($n)) {
        throw new RuntimeException('Generator coverage/size failure for ' . $n);
    }
}
teamcheck(true, 'Sizes 2–100 cover every participant once, with triples and no singleton');
$history = [];
for ($cycle = 0; $cycle < 3; $cycle++) {
    $groups = generator::generate(range(1, 84), $history);
    teamcheck(generator::score($groups, $history) === 0, 'Rotation ' . ($cycle + 1) . ' avoids all previous teammates for 84 students');
    foreach ($groups as $g) {
        foreach ($g as $i => $a) { foreach (array_slice($g, $i + 1) as $b) { $history[generator::pair_key($a, $b)] = 1; } }
    }
}
$unavoidable = generator::generate([1, 2, 3], ['1:2' => 1, '1:3' => 1, '2:3' => 1]);
teamcheck(generator::score($unavoidable, ['1:2' => 1, '1:3' => 1, '2:3' => 1]) === 3, 'Unavoidable repeats remain measurable');
$before = teamcounts();
$tx = $DB->start_delegated_transaction();
$rollback = new RuntimeException('Intentional isolated fixture rollback');
try {
    $admin = get_admin(); \core\session\manager::set_user($admin);
    $course = create_course((object)['fullname' => 'Team draft isolated fixture', 'shortname' => 'team-fixture-' . time(),
        'category' => $DB->get_field_sql('SELECT MIN(id) FROM {course_categories}')]);
    set_config('fundamentals_course_shortname', $course->shortname, 'local_web3talents');
    $context = context_course::instance($course->id);
    $manual = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
    if (!$instance) { $iid = $manual->add_instance($course); $instance = $DB->get_record('enrol', ['id' => $iid]); }
    $studentrole = (int)$DB->get_field('role', 'id', ['shortname' => 'student']);
    $teacherrole = (int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
    $users = [];
    for ($i = 0; $i < 12; $i++) {
        $username = 'draftfixture.' . time() . '.' . $i;
        $id = user_create_user((object)['username' => $username, 'auth' => 'manual', 'confirmed' => 1,
            'firstname' => 'Synthetic', 'lastname' => 'Learner' . $i, 'email' => $username . '@example.invalid',
            'mnethostid' => $CFG->mnet_localhost_id, 'firstaccess' => time(), 'password' => AUTH_PASSWORD_NOT_CACHED], false, false);
        $manual->enrol_user($instance, $id, $studentrole);
        $users[] = $DB->get_record('user', ['id' => $id]);
    }
    role_assign($teacherrole, $users[9]->id, $context->id);
    set_user_preference('web3talents_internal_test', 1, $users[10]);
    $DB->set_field('user', 'suspended', 1, ['id' => $users[11]->id]);
    $manual->enrol_user($instance, $admin->id, $studentrole);
    teamcheck(count(drafts::participants($course)) === 9, 'Includes manual students; excludes dual-role mentor, admin, suspended and test users');
    $originaladmins = $CFG->siteadmins;
    $CFG->siteadmins .= ',' . $users[0]->id . ',' . $users[1]->id;
    $key = 'participantadmins_' . $course->id;
    set_config($key, (string)$users[0]->id, 'local_web3talents');
    $eligible = drafts::participants($course);
    teamcheck(isset($eligible[$users[0]->id]) && !isset($eligible[$users[1]->id]) && !isset($eligible[$admin->id]),
        'Only explicitly included student admins remain in automatic drafts');
    require_once($CFG->dirroot . '/local/web3talents/lib.php');
    require_once($CFG->dirroot . '/blocks/moodleblock.class.php');
    require_once($CFG->dirroot . '/blocks/web3talents/block_web3talents.php');
    \core\session\manager::set_user($users[0]);
    $shortcuts = (new block_web3talents())->get_content()->text;
    teamcheck(str_contains($shortcuts, '/local/web3talents/index.php') && str_contains($shortcuts, 'my_team.php')
        && str_contains($shortcuts, 'choose_topic.php') && str_contains($shortcuts, 'my_room.php')
        && !str_contains($shortcuts, 'mentor_grading.php'), 'Dual-role admin keeps their own participant shortcuts');
    \core\session\manager::set_user($admin);
    set_user_preference('auth_forcepasswordchange', 1, $users[0]->id);
    $setup = \local_web3talents\local\participant_setup_service::rows($course);
    teamcheck($setup[$users[0]->id]->status === 'pending' && !isset(drafts::participants($course)[$users[0]->id]),
        'A pending student admin is counted but cannot enter the draft');
    unset_user_preference('auth_forcepasswordchange', $users[0]->id);
    unset_config($key, 'local_web3talents');
    $CFG->siteadmins = $originaladmins;
    $DB->set_field('user', 'firstaccess', 0, ['id' => $users[8]->id]);
    set_user_preference('auth_forcepasswordchange', 1, $users[7]->id);
    teamcheck(count(drafts::participants($course)) === 7
        && !isset(drafts::participants($course)[$users[8]->id]) && !isset(drafts::participants($course)[$users[7]->id]),
        'Pending first login and unfinished password setup excluded from automatic teams');
    $DB->set_field('user', 'firstaccess', time(), ['id' => $users[8]->id]);
    unset_user_preference('auth_forcepasswordchange', $users[7]->id);
    $base = teamcounts();
    $draft = drafts::generate($course);
    teamcheck(teamcounts() === $base && !rounds::get_active_partner_set($course->id), 'Generating draft writes no teams and activates nothing');
    $map = drafts::assignments($draft['groups']);
    set_user_preference('auth_forcepasswordchange', 1, $users[7]->id);
    teamdenied(fn() => drafts::activate($course, $draft['revision'], $draft['name'], $map),
        'Changed setup eligibility invalidates an already generated draft');
    unset_user_preference('auth_forcepasswordchange', $users[7]->id);
    $invalid = $map; unset($invalid[array_key_first($invalid)]);
    teamdenied(fn() => drafts::save($course, $draft['revision'], 'First cycle', $invalid), 'Omitted participant rejected');
    $invalid = $map; $invalid[$users[9]->id] = 0;
    teamdenied(fn() => drafts::save($course, $draft['revision'], 'First cycle', $invalid), 'Injected mentor rejected');
    $invalid = array_fill_keys(array_keys($map), 0);
    teamdenied(fn() => drafts::save($course, $draft['revision'], 'First cycle', $invalid), 'Oversized and empty teams rejected');
    $edited = $map;
    $a = $draft['groups'][0][0]; $b = $draft['groups'][1][0];
    [$edited[$a], $edited[$b]] = [$edited[$b], $edited[$a]];
    teamdenied(fn() => drafts::activate($course, $draft['revision'], $draft['name'], $edited), 'Unsaved edits cannot be activated');
    drafts::save($course, $draft['revision'], 'Topics 1–3', $edited);
    $saved = drafts::get($course->id);
    teamcheck(teamcounts() === $base && drafts::assignments($saved['groups']) === $edited, 'Review edits remain private and do not write actual teams');
    teamdenied(fn() => drafts::activate($course, $draft['revision'], $draft['name'], $map), 'Old browser revision rejected');
    \core\session\manager::set_user($users[0]);
    teamdenied(fn() => drafts::get($course->id), 'Students cannot read admin drafts');
    teamdenied(fn() => drafts::generate($course), 'Students cannot generate teams');
    teamdenied(fn() => drafts::activate($course, $saved['revision'], $saved['name'], $edited), 'Students cannot activate teams');
    teamcheck(str_contains(team_card::render($course), 'not been published'), 'Student sees no draft teammates before activation');
    \core\session\manager::set_user($admin);
    $set = drafts::activate($course, $saved['revision'], $saved['name'], $edited);
    teamcheck((int)rounds::get_active_partner_set($course->id)->id === (int)$set->id
        && drafts::get($course->id) === null, 'Explicit activation publishes saved teams and clears draft');
    teamcheck(count(drafts::history($course->id)) === 9, 'All three pairs per triple are retained in history');
    $next = drafts::generate($course);
    teamcheck(generator::score($next['groups'], drafts::history($course->id)) === 0, 'Next draft avoids previous teammates using persisted history');
    teamcheck((int)rounds::get_active_partner_set($course->id)->id === (int)$set->id, 'Reshuffling draft leaves active teams intact');
    $round = rounds::create_round($course->id, $set->id, 'Fixture round', time(), time() + 3600, 3);
    teamdenied(fn() => drafts::activate($course, $next['revision'], $next['name'], drafts::assignments($next['groups'])), 'Cannot replace teams during open topic selection');
    $DB->set_field('local_w3t_round', 'status', rounds::STATUS_CANCELLED, ['id' => $round->id]);
    $DB->set_field('user', 'suspended', 1, ['id' => $users[8]->id]);
    teamdenied(fn() => drafts::activate($course, $next['revision'], $next['name'], drafts::assignments($next['groups'])), 'Roster change invalidates activation');
    $DB->set_field('user', 'suspended', 0, ['id' => $users[8]->id]);
    drafts::discard($course->id);
    teamcheck((int)rounds::get_active_partner_set($course->id)->id === (int)$set->id, 'Discard does not change published teams');
    \core\session\manager::set_user($users[0]);
    $own = rounds::get_partner_group_for_user($set->id, $users[0]->id);
    $members = rounds::get_partner_group_members($own->id);
    $html = team_card::render($course);
    foreach (array_slice($users, 0, 9) as $user) {
        teamcheck(str_contains($html, s(fullname($user))) === isset($members[$user->id]), 'Student card exposes only own active teammates');
    }
    teamcheck(!str_contains($html, '@example.invalid'), 'Student card does not expose participant email addresses');
    \core\session\manager::set_user($admin);
    drafts::generate($course);
    $_SERVER['REQUEST_METHOD'] = 'GET'; $_GET = [];
    ob_start(); require($CFG->dirroot . '/local/web3talents/team_drafts.php'); $html = ob_get_clean();
    teamcheck(str_contains($html, 'Saved draft preview') && str_contains($html, 'Activate reviewed teams')
        && str_contains($html, 'Save changes and refresh preview'), 'Admin review page renders preview, editor and explicit activation');
} finally {
    try { $tx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
teamcheck(teamcounts() === $before, 'All isolated team fixtures rolled back');
