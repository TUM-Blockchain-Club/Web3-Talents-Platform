<?php
/**
 * Find course images without alt text and add reviewed alt texts. Dry run by default; no emails are sent.
 *
 * 1. Dry run, write a review file:
 *      php add-image-alt-texts.php --write-map=/tmp/alt-texts.json
 *    Every image whose <img> has no alt attribute is listed with its location, file and nearby text.
 * 2. Fill in "alt" for each entry: a short description of what the image shows, or "" for a purely
 *    decorative image (it is then skipped by screen readers). Entries left as null are not changed.
 * 3. Apply with the fingerprint printed by the dry run:
 *      php add-image-alt-texts.php --map=/tmp/alt-texts.json --apply --expect-state=<fingerprint>
 *
 * Only the alt attribute is inserted; the rest of the stored HTML is kept byte for byte.
 */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/clilib.php');
require_once(__DIR__ . '/lib/image-alt.php');

[$options, $unknown] = cli_get_params(['apply' => false, 'expect-state' => '', 'map' => '', 'write-map' => ''], []);
if ($unknown) { cli_error('Unknown option: ' . implode(', ', array_keys($unknown))); }
$CFG->noemailever = true;
\core\session\manager::set_user(get_admin());
$course = \local_web3talents\local\participation_service::get_configured_course();

/**
 * Every stored HTML field of the course that can hold images, keyed by "table:id:field".
 *
 * @return array<string, array{table: string, id: int, field: string, html: string, label: string}>
 */
function w3t_alt_fields(stdClass $course): array {
    global $DB;
    $fields = [];
    $add = static function (string $table, stdClass $record, string $field, string $label) use (&$fields): void {
        if (isset($record->$field) && is_string($record->$field) && $record->$field !== '') {
            $fields["{$table}:{$record->id}:{$field}"] = ['table' => $table, 'id' => (int)$record->id,
                'field' => $field, 'html' => $record->$field, 'label' => $label];
        }
    };
    $add('course', $DB->get_record('course', ['id' => $course->id], 'id, fullname, summary', MUST_EXIST),
        'summary', 'Course summary');
    foreach ($DB->get_records('course_sections', ['course' => $course->id], 'section', 'id, section, name, summary') as $s) {
        $add('course_sections', $s, 'summary', 'Section ' . $s->section . ($s->name ? ': ' . $s->name : '') . ' description');
    }
    $columns = [];
    foreach (get_fast_modinfo($course)->get_cms() as $cm) {
        $table = $cm->modname;
        $columns[$table] ??= $DB->get_columns($table);
        $record = $DB->get_record($table, ['id' => $cm->instance], '*', IGNORE_MISSING);
        if (!$record) { continue; }
        $name = ucfirst($table) . ' "' . $cm->name . '"';
        if (isset($columns[$table]['intro'])) { $add($table, $record, 'intro', $name . ' description'); }
        if ($table === 'page') { $add('page', $record, 'content', $name . ' content'); }
        if ($table === 'book') {
            foreach ($DB->get_records('book_chapters', ['bookid' => $record->id], 'pagenum', 'id, title, content') as $ch) {
                $add('book_chapters', $ch, 'content', $name . ' chapter "' . $ch->title . '"');
            }
        }
    }
    ksort($fields);
    return $fields;
}

$fields = w3t_alt_fields($course);
$fingerprint = hash('sha256', json_encode(array_map(static fn($f) => $f['html'], $fields)));
$entries = []; $withalt = 0; $decorative = 0;
foreach ($fields as $key => $field) {
    foreach (w3t_alt_images($field['html']) as $n => $img) {
        if ($img['alt'] === null) {
            $entries[] = ['location' => $key, 'index' => $n, 'where' => $field['label'], 'src' => $img['src'],
                'context' => $img['context'], 'alt' => null];
        } else if (trim($img['alt']) === '') {
            $decorative++;
        } else {
            $withalt++;
        }
    }
}

if ($options['write-map'] !== '') {
    $json = json_encode(['course' => (int)$course->id, 'expected_state' => $fingerprint, 'images' => $entries],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (file_put_contents($options['write-map'], $json . PHP_EOL, LOCK_EX) === false) { cli_error('Cannot write map'); }
}

$planned = [];
if ($options['map'] !== '') {
    $map = json_decode((string)@file_get_contents($options['map']), true);
    if (!is_array($map) || !isset($map['images']) || !is_array($map['images'])) { cli_error('Map is not readable JSON'); }
    $current = [];
    foreach ($entries as $entry) { $current[$entry['location'] . '#' . $entry['index']] = $entry; }
    foreach ($map['images'] as $item) {
        $id = ($item['location'] ?? '') . '#' . ($item['index'] ?? '');
        if (!array_key_exists('alt', $item) || $item['alt'] === null) { continue; }
        if (!isset($current[$id]) || $current[$id]['src'] !== ($item['src'] ?? null)) {
            cli_error('Map entry ' . $id . ' no longer matches the course; write a new map');
        }
        if (!is_string($item['alt']) || mb_strlen($item['alt']) > 250 || preg_match('/[<>]/', $item['alt'])) {
            cli_error('Alt text for ' . $id . ' must be plain text up to 250 characters');
        }
        $planned[$item['location']][(int)$item['index']] = trim($item['alt']);
    }
}

$plan = ['apply' => (bool)$options['apply'], 'expected_state' => $fingerprint, 'course' => (int)$course->id,
    'images_missing_alt' => count($entries), 'images_with_alt' => $withalt, 'images_marked_decorative' => $decorative,
    'alt_texts_to_add' => array_sum(array_map('count', $planned)), 'fields_to_update' => count($planned),
    'emails' => 0];
if ($options['map'] === '') {
    $plan['missing'] = array_map(static fn($e) => $e['where'] . ' -> ' . $e['src'], $entries);
}
echo json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
if (!$options['apply']) { exit; }
if (!$planned) { cli_error('Nothing to apply; pass --map with filled-in alt texts'); }
if (!hash_equals($fingerprint, (string)$options['expect-state'])) { cli_error('State changed or fingerprint missing; review a new dry run'); }

$before = array_intersect_key($fields, $planned);
$backupdir = $CFG->dataroot . '/web3talents-private/image-alt-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3));
if (!mkdir($backupdir, 0700, true)) { cli_error('Cannot create backup'); }
$backup = $backupdir . '/before.json';
if (file_put_contents($backup, json_encode($before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
    cli_error('Cannot write backup');
}
chmod($backup, 0600);

$tx = $DB->start_delegated_transaction();
try {
    $now = w3t_alt_fields($course);
    if (!hash_equals($fingerprint, hash('sha256', json_encode(array_map(static fn($f) => $f['html'], $now))))) {
        throw new RuntimeException('Concurrent edit detected; review again');
    }
    foreach ($planned as $key => $alts) {
        $field = $fields[$key];
        $html = w3t_alt_insert($field['html'], $alts);
        if ($field['table'] === 'course_sections') {
            $section = $DB->get_record('course_sections', ['id' => $field['id']], '*', MUST_EXIST);
            course_update_section($course->id, $section, ['summary' => $html]);
        } else {
            $update = (object)['id' => $field['id'], $field['field'] => $html];
            $columns = $DB->get_columns($field['table']);
            if (isset($columns['timemodified'])) { $update->timemodified = time(); }
            if ($field['table'] === 'page') {
                $update->revision = (int)$DB->get_field('page', 'revision', ['id' => $field['id']]) + 1;
            }
            $DB->update_record($field['table'], $update);
        }
        $stored = $DB->get_field($field['table'], $field['field'], ['id' => $field['id']], MUST_EXIST);
        if ($stored !== $html || strip_tags($stored) !== strip_tags($field['html'])) {
            throw new RuntimeException('Verification failed for ' . $key);
        }
    }
    $tx->allow_commit();
} catch (Throwable $e) { $tx->rollback($e); }
rebuild_course_cache($course->id, true);
echo 'Alt texts added and verified. Recoverable backup: ' . $backup . PHP_EOL;
