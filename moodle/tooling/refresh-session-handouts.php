<?php
/** Replace the known launch placeholder with pointers to canonical, access-controlled materials. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/course/lib.php');
$apply = in_array('--apply', $argv, true);
$CFG->noemailever = true;
$course = \local_web3talents\local\participation_service::get_configured_course();
if ((int)$course->id !== 2 || $CFG->wwwroot !== 'https://moodle.web3-talents.com') {
    throw new RuntimeException('Unexpected site/course');
}
$cm = get_coursemodule_from_id('folder', 51, 2, false, MUST_EXIST);
$folder = $DB->get_record('folder', ['id' => $cm->instance, 'course' => 2], '*', MUST_EXIST);
if ($folder->name !== 'Session Handouts') { throw new RuntimeException('Unexpected folder'); }
$page = $DB->get_record('page', ['course' => 2, 'name' => 'Course Home And Weekly Workflow'], '*', MUST_EXIST);
$guidecm = get_coursemodule_from_instance('page', $page->id, 2, false, MUST_EXIST);
$guideurl = $CFG->wwwroot . '/mod/page/view.php?id=' . $guidecm->id;
$courseurl = $CFG->wwwroot . '/course/view.php?id=2';
$intro = '<p>Current materials for the 2026–27 cohort.</p><ul><li><a href="' . s($guideurl) . '">Participant Guide and Course Home / Weekly Workflow</a> — read the current guide, session calendar and preparation instructions.</li>'
    . '<li><a href="' . s($courseurl) . '">Weekly topics and group worksheets</a> — open your topic and its numbered subtopic. Worksheets become available after that topic’s lecture, according to the scheduled release.</li></ul>'
    . '<p>Session-specific slides and additional handouts will be added here when provided. Recordings are in the separate Recordings folder in Overview.</p>';
$text = "Web3 Talents — current course materials (2026–27)\n\nParticipant Guide, session calendar and weekly workflow:\n{$guideurl}\n\nWeekly worksheets:\n{$courseurl}\nOpen the relevant topic and numbered subtopic. Scheduled release restrictions still apply.\n\nSession-specific slides and additional handouts will be added when provided. Recordings are in the separate Recordings folder in Overview.\n";
$fs = get_file_storage(); $ctx = context_module::instance($cm->id);
$old = $fs->get_file($ctx->id, 'mod_folder', 'content', 0, '/', 'web3-talents-session-handouts.txt');
$new = $fs->get_file($ctx->id, 'mod_folder', 'content', 0, '/', 'Current-course-materials.txt');
if ($old && $old->get_contenthash() !== '741f32a0c4be424c39341a20a20a912fba866076') {
    throw new RuntimeException('Placeholder has changed; review before removing');
}
if ($new && $new->get_contenthash() !== sha1($text)) { throw new RuntimeException('Existing current-materials file differs'); }
echo json_encode(['apply' => $apply, 'old_placeholder' => (bool)$old, 'guide' => $guideurl, 'folder' => $cm->id]) . PHP_EOL;
if (!$apply) { exit; }
if (!$old && $new && $folder->intro === $intro) { echo "Already current\n"; exit; }
$backup = $CFG->dataroot . '/web3talents-private/handouts-' . date('Ymd-His');
if (!mkdir($backup, 0700, true)) { throw new RuntimeException('Cannot create backup'); }
file_put_contents($backup . '/folder.json', json_encode($folder)); chmod($backup . '/folder.json', 0600);
if ($old) { $old->copy_content_to($backup . '/web3-talents-session-handouts.txt'); chmod($backup . '/web3-talents-session-handouts.txt', 0600); }
$tx = $DB->start_delegated_transaction();
if (!$new) { $fs->create_file_from_string(['contextid' => $ctx->id, 'component' => 'mod_folder', 'filearea' => 'content', 'itemid' => 0,
    'filepath' => '/', 'filename' => 'Current-course-materials.txt', 'mimetype' => 'text/plain'], $text); }
if ($old) { $old->delete(); }
$DB->update_record('folder', (object)['id' => $folder->id, 'intro' => $intro, 'introformat' => FORMAT_HTML,
    'revision' => $folder->revision + 1, 'timemodified' => time()]);
$tx->allow_commit(); rebuild_course_cache(2, true);
echo 'Updated; recoverable backup: ' . $backup . PHP_EOL;
