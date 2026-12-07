<?php
/** Content-only refresh. Dry run by default; apply requires the reviewed state fingerprint. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/clilib.php');
[$options, $unknown] = cli_get_params(['apply' => false, 'expect-state' => ''], []);
if ($unknown) { cli_error('Unknown option'); }
$CFG->noemailever = true;
$course = \local_web3talents\local\participation_service::get_configured_course();
if ((int)$course->id !== 2 || $CFG->wwwroot !== 'https://moodle.web3-talents.com') {
    cli_error('Unexpected site/course');
}
$content = require(__DIR__ . '/content/supplementary-resources.php');

function w3t_supplement_snapshot(): array {
    global $DB;
    $snapshot = ['section' => $DB->get_record('course_sections', ['id' => 53, 'course' => 2], '*', MUST_EXIST),
        'pages' => [], 'modules' => $DB->get_records('course_modules', ['course' => 2], 'id')];
    if ($snapshot['section']->name !== 'Supplementary resources') { throw new RuntimeException('Section identity changed'); }
    foreach ([45, 46, 47, 48, 49, 50] as $cmid) {
        $type = $cmid === 50 ? 'url' : 'page';
        $cm = get_coursemodule_from_id($type, $cmid, 2, false, MUST_EXIST);
        if ((int)$cm->section !== 53) { throw new RuntimeException('Resource moved; review again'); }
        $record = $DB->get_record($type, ['id' => $cm->instance, 'course' => 2], '*', MUST_EXIST);
        if ($type === 'page') { $snapshot['pages'][$cmid] = $record; }
        else { $snapshot['reference'] = $record; }
    }
    return $snapshot;
}

$before = w3t_supplement_snapshot();
$fingerprint = hash('sha256', json_encode($before));
$changes = []; $wordcounts = [];
foreach ($content['pages'] as $cmid => $replacement) {
    // Validate the authored material before any writes, even in a dry run.
    $html = $replacement['content'];
    if (str_word_count(strip_tags($html)) < 150 || substr_count($html, '<h3>') < 3
            || !str_contains($html, 'https://') || preg_match('/<script|shared-drive|for launch|\bTODO\b/i', $html)) {
        throw new RuntimeException('Incomplete or unsafe notes: ' . $cmid);
    }
    $doc = new DOMDocument(); $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    foreach ($doc->getElementsByTagName('a') as $link) {
        $href = $link->getAttribute('href');
        if (!preg_match('#^https://(ethereum\.org|bitcoin\.org)/#', $href)) {
            throw new RuntimeException('Unexpected reference URL');
        }
    }
    libxml_clear_errors(); libxml_use_internal_errors($previous);
    $page = $before['pages'][$cmid];
    $displayoptions = unserialize($page->displayoptions, ['allowed_classes' => false]) ?: [];
    if ($page->name !== $replacement['name'] || $page->intro !== $replacement['intro']
            || $page->content !== $html || !empty($displayoptions['printlastmodified'])) { $changes[] = $cmid; }
    $wordcounts[$cmid] = str_word_count(strip_tags($html));
}
foreach ($content['reference'] as $field => $value) {
    if ($before['reference']->$field !== $value) { $changes[] = 50; break; }
}
if ($before['section']->summary !== $content['sectionintro']) { $changes[] = 'section-description'; }
$plan = ['apply' => (bool)$options['apply'], 'expected_state' => $fingerprint, 'changes' => $changes,
    'note_word_counts' => $wordcounts, 'activity_ids_preserved' => true, 'worksheet_release_changes' => 0, 'emails' => 0];
echo json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
if (!$options['apply']) { exit; }
if (!hash_equals($fingerprint, (string)$options['expect-state'])) { cli_error('State changed or fingerprint missing; review a new dry run'); }
if (!$changes) { echo "Already current; no writes\n"; exit; }
$backupdir = $CFG->dataroot . '/web3talents-private/supplementary-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3));
if (!mkdir($backupdir, 0700, true)) { throw new RuntimeException('Cannot create backup'); }
$backup = $backupdir . '/before.json';
if (file_put_contents($backup, json_encode($before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
    throw new RuntimeException('Cannot write backup');
}
chmod($backup, 0600);
$tx = $DB->start_delegated_transaction();
try {
    if (!hash_equals($fingerprint, hash('sha256', json_encode(w3t_supplement_snapshot())))) {
        throw new RuntimeException('Concurrent edit detected; review again');
    }
    foreach ($content['pages'] as $cmid => $replacement) {
        if (!in_array($cmid, $changes, true)) { continue; }
        $page = $before['pages'][$cmid];
        $displayoptions = unserialize($page->displayoptions, ['allowed_classes' => false]) ?: [];
        $displayoptions['printlastmodified'] = 0;
        $DB->update_record('page', (object)(['id' => $page->id] + $replacement + [
            'introformat' => FORMAT_HTML, 'contentformat' => FORMAT_HTML,
            'revision' => (int)$page->revision + 1, 'displayoptions' => serialize($displayoptions), 'timemodified' => time()]));
    }
    if (in_array(50, $changes, true)) {
        $DB->update_record('url', (object)(['id' => $before['reference']->id] + $content['reference'] +
            ['introformat' => FORMAT_HTML, 'timemodified' => time()]));
    }
    if (in_array('section-description', $changes, true)) {
        course_update_section(2, $before['section'], ['summary' => $content['sectionintro'], 'summaryformat' => FORMAT_HTML]);
    }
    $after = w3t_supplement_snapshot();
    if (json_encode($before['modules']) !== json_encode($after['modules'])) {
        throw new RuntimeException('Unexpected change to course activity settings or release restrictions');
    }
    foreach (['sequence', 'visible', 'availability', 'section', 'name'] as $field) {
        if ($before['section']->$field !== $after['section']->$field) { throw new RuntimeException('Section structure changed'); }
    }
    foreach ($content['pages'] as $cmid => $replacement) {
        foreach ($replacement as $field => $value) {
            if ($after['pages'][$cmid]->$field !== $value) { throw new RuntimeException('Content verification failed'); }
        }
    }
    $tx->allow_commit();
} catch (Throwable $e) { $tx->rollback($e); }
rebuild_course_cache(2, true);
echo 'Updated and verified. Recoverable backup: ' . $backup . PHP_EOL;
