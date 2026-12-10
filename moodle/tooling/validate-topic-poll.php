<?php
/** Test poll setup using the same delegated subsection names as the worksheet publisher. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
use local_web3talents\local\topic_round_service as rounds;

function pollcheck(bool $ok, string $label): void {
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    echo "PASS: $label\n";
}
function pollblocked(callable $fn, string $expected): void {
    try {
        $fn();
    } catch (moodle_exception $e) {
        pollcheck($e->errorcode === $expected, 'Blocked with ' . $expected);
        return;
    }
    throw new RuntimeException('Expected ' . $expected);
}

$completed = false;
register_shutdown_function(static function() use (&$completed): void {
    if (!$completed) {
        error_log('Poll assertions did not complete');
        exit(1);
    }
});
$tx = $DB->start_delegated_transaction();
$rollback = new RuntimeException('Roll back synthetic poll fixtures');
try {
    \core\session\manager::set_user(get_admin());
    $course = rounds::get_configured_course();
    $section = course_create_section($course);
    $name = '2. Keys & signatures';
    course_update_section($course, $section, ['name' => $name]);
    $section = $DB->get_record('course_sections', ['id' => $section->id], '*', MUST_EXIST);
    $titles = ['1: Wallets & custody', '2: "Hot" wallets', '3: Signatures', '4: Public keys'];
    $children = [];
    foreach ($titles as $i => $title) {
        [, , , , $moduleinfo] = prepare_new_moduleinfo_data($course, 'subsection', $section->section);
        $moduleinfo->name = 'Subtopic ' . ($i + 1);
        $cm = add_moduleinfo($moduleinfo, $course);
        $children[] = $DB->get_record('course_sections',
            ['course' => $course->id, 'component' => 'mod_subsection', 'itemid' => $cm->instance], '*', MUST_EXIST);
    }
    pollcheck(!isset(rounds::get_poll_sources($course)[$section->id]), 'Placeholder subtopics are excluded');
    foreach ($children as $i => $child) {
        course_update_section($course, $child, ['name' => $titles[$i]]);
    }
    // Move the fourth subsection to the start. Poll choices follow course order, independent of IDs.
    $cms = get_fast_modinfo($course)->get_section_info_by_id($section->id)->get_sequence_cm_infos();
    \core_courseformat\formatactions::cm($course)->move_before(end($cms)->id, reset($cms)->id);
    $ordered = [$titles[3], $titles[0], $titles[1], $titles[2]];
    $source = rounds::get_poll_sources($course)[$section->id] ?? [];
    pollcheck($source === ['name' => $name, 'topics' => $ordered], 'Uploaded poll name and choices follow the course layout');
    course_update_section($course, $children[1], ['visible' => 0]);
    pollcheck(!isset(rounds::get_poll_sources($course)[$section->id]), 'A hidden subtopic prevents incomplete prefills');
    course_update_section($course, $children[1], ['visible' => 1]);

    $set = rounds::create_partner_set($course->id, 'Fixture buddy groups');
    pollcheck(!rounds::has_open_round($course->id), 'Activating groups leaves the poll closed');
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = ['sectionid' => $section->id];
    ob_start();
    try {
        require($CFG->dirroot . '/local/web3talents/topic_rounds.php');
    } finally {
        $html = ob_get_clean();
    }
    $doc = new DOMDocument();
    @$doc->loadHTML($html);
    $xpath = new DOMXPath($doc);
    $form = $xpath->query('//form[input[@name="action" and @value="createround"]]')->item(0);
    pollcheck($form && strtolower($form->getAttribute('method')) === 'post', 'Preview has a separate submission to open the poll');
    $pollname = $xpath->query('.//input[@name="roundname"]', $form)->item(0)->getAttribute('value');
    $preview = [];
    foreach ($xpath->query('.//input[@name="topics[]"]', $form) as $input) {
        $preview[] = $input->getAttribute('value');
    }
    pollcheck($pollname === $name && $preview === $ordered, 'Editable preview preserves names, ampersands and quotes');
    pollcheck(!rounds::has_open_round($course->id) && !str_contains($html, 'value="createpartnerset"'),
        'Preview leaves voting closed and has no group creation form');

    $now = time();
    $publish = static fn($setid, $name, $topics) =>
        rounds::create_round($course->id, $setid, $name, $now, $now + HOURSECS, 2, $topics);
    $nextset = rounds::create_partner_set($course->id, 'Replacement groups');
    pollblocked(fn() => $publish($set->id, $pollname, $preview), 'poll_groups_changed');
    pollblocked(fn() => $publish($nextset->id, '', $preview), 'poll_names_invalid');
    pollblocked(fn() => $publish($nextset->id, $pollname, array_slice($preview, 1)), 'error_four_topics_required');
    $preview[0] = str_repeat('ä', 250);
    $round = $publish($nextset->id, $pollname, $preview);
    $state = rounds::get_round_state($course->id);
    pollcheck($round->name === $pollname && (int)$round->partnersetid === (int)$nextset->id &&
        array_column($state['topics'][$round->id], 'name') === $preview, 'Opening saves the reviewed choices against the active groups');
    pollblocked(fn() => $publish($nextset->id, $pollname, $preview), 'error_open_round_exists');
    pollcheck(rounds::finalize_round($round->id)->status === rounds::STATUS_FINALIZED,
        'Long reviewed titles still fit the generated Moodle groups at finalization');
    pollcheck(rounds::get_poll_sources($course)[$section->id] === $source, 'Editing a poll leaves uploaded course material untouched');
} finally {
    try { $tx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
$completed = true;
