<?php
/** Isolated regression for lecture speaker ratings; fixtures always roll back. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
use local_web3talents\local\participation_service as participation;
use local_web3talents\local\speaker_rating_service as ratings;
function ratingcheck(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
function ratingdenied(callable $fn, string $code): bool {
    try { $fn(); return false; } catch (moodle_exception $e) { return $e->errorcode === $code; }
}

// Pure aggregation, no database.
$rows = ratings::summarise([7 => (object)['id' => 7, 'name' => 'Topic 1 — Lecture']], [
    (object)['sessionid' => 7, 'rating' => 5, 'comment' => 'Clear'], (object)['sessionid' => 7, 'rating' => 2, 'comment' => '  '],
    (object)['sessionid' => 7, 'rating' => 9, 'comment' => 'bad'], (object)['sessionid' => 8, 'rating' => 1, 'comment' => 'x']]);
ratingcheck($rows[7]['count'] === 2 && $rows[7]['average'] === 3.5 && $rows[7]['distribution'][5] === 1,
    'Average and distribution ignore invalid stars and other sessions');
ratingcheck($rows[7]['comments'] === [['rating' => 5, 'text' => 'Clear']], 'Blank comments skipped; comments carry no user');

$tx = $DB->start_delegated_transaction();
$rollback = new RuntimeException('Intentional rollback');
try {
    $admin = get_admin(); \core\session\manager::set_user($admin); $now = time();
    $course = create_course((object)['fullname' => 'Speaker rating fixture', 'shortname' => 'speaker-rating-' . $now,
        'category' => $DB->get_field_sql('SELECT MIN(id) FROM {course_categories}')]);
    set_config('fundamentals_course_shortname', $course->shortname, 'local_web3talents');
    $manual = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
    if (!$instance) { $instance = $DB->get_record('enrol', ['id' => $manual->add_instance($course)]); }
    $users = [];
    foreach (['student' => 'student', 'other' => 'student', 'demo' => 'student', 'mentor' => 'editingteacher'] as $key => $role) {
        $username = 'ratingfixture.' . $now . '.' . $key;
        $id = user_create_user((object)['username' => $username, 'auth' => 'manual', 'confirmed' => 1,
            'firstname' => 'Synthetic', 'lastname' => ucfirst($key), 'email' => $username . '@example.invalid',
            'mnethostid' => $CFG->mnet_localhost_id, 'password' => AUTH_PASSWORD_NOT_CACHED], false, false);
        $manual->enrol_user($instance, $id, (int)$DB->get_field('role', 'id', ['shortname' => $role]));
        $users[$key] = $DB->get_record('user', ['id' => $id]);
    }
    $demoid = (int)$users['demo']->id;
    ratingcheck(isset(participation::get_students($course)[$demoid]), 'An account not listed as demo is a normal student');
    set_config('demo_accounts', strtoupper($users['demo']->email), 'local_web3talents');
    ratingcheck(!isset(participation::get_students($course)[$demoid]) && count(participation::get_students($course)) === 2
        && \local_web3talents\local\demo_accounts::user_ids() === [$demoid], 'Demo account is left out of the cohort roster');
    $lecture = participation::create_session($course->id, 'Topic 1 — Lecture', $now - HOURSECS, '', $admin->id);
    $old = participation::create_session($course->id, 'Topic 0 — Lecture', $now - 20 * DAYSECS, '', $admin->id);
    $future = participation::create_session($course->id, 'Topic 2 — Lecture', $now + DAYSECS, '', $admin->id);
    $talk = participation::create_session($course->id, 'Topic 1 — Presentations', $now - HOURSECS, '', $admin->id);
    ratingcheck(array_keys(ratings::get_rateable_lectures($course->id, $now)) === [(int)$lecture->id],
        'Only started lectures inside the window are open');

    $sid = (int)$users['student']->id;
    $saved = ratings::save_rating($course, (int)$lecture->id, $sid, 4, '  Great examples  ', $now);
    ratingcheck((int)$saved->rating === 4 && $saved->comment === 'Great examples', 'Student rating saved with trimmed comment');
    ratings::save_rating($course, (int)$lecture->id, $sid, 5, '', $now);
    $mine = $DB->get_records('local_w3t_speaker_rating', ['sessionid' => $lecture->id, 'userid' => $sid]);
    ratingcheck(count($mine) === 1 && (int)reset($mine)->rating === 5 && reset($mine)->comment === null,
        'Second submission updates the same rating');
    ratingcheck(ratingdenied(fn() => ratings::save_rating($course, (int)$lecture->id, (int)$users['mentor']->id, 3, '', $now),
        'speaker_rating_error_not_student'), 'Mentors cannot rate');
    foreach ([$old, $future, $talk] as $closed) {
        ratingcheck(ratingdenied(fn() => ratings::save_rating($course, (int)$closed->id, $sid, 3, '', $now),
            'speaker_rating_error_closed'), 'Closed or non-lecture session rejected: ' . $closed->name);
    }
    ratingcheck(ratingdenied(fn() => ratings::save_rating($course, (int)$lecture->id, $sid, 6, '', $now),
        'speaker_rating_error_stars'), 'Stars outside 1-5 rejected');
    ratingcheck(ratingdenied(fn() => ratings::save_rating($course, (int)$lecture->id, $sid, 3,
        str_repeat('a', ratings::MAX_COMMENT + 1), $now), 'speaker_rating_error_comment'), 'Overlong comment rejected');
    ratings::save_rating($course, (int)$lecture->id, (int)$users['other']->id, 2, 'Too fast <b>pace</b>', $now);
    $log = $DB->get_records_select('local_web3talents_log', "eventtype LIKE 'speaker_rating_%' AND courseid = ?", [$course->id]);
    ratingcheck(count($log) === 3 && !str_contains(json_encode(array_column($log, 'metadata')), 'Great'),
        'Actions logged without rating content');

    ratingcheck(!isset(\local_web3talents\local\mentor_room_access::attendance_students((int)$lecture->id, (int)$admin->id)[$demoid])
        && ratingdenied(fn() => participation::save_attendance((int)$lecture->id, $demoid, 'present', 0, '', (int)$admin->id),
            'error_not_assigned_room'), 'Demo account cannot be marked for attendance');
    ratings::save_rating($course, (int)$lecture->id, $demoid, 1, 'Demo comment', $now);
    ratingcheck(count(ratings::get_user_ratings($demoid, [(int)$lecture->id])) === 1, 'Demo account can still use the rating form');

    $report = ratings::get_report($course);
    $row = $report['lectures'][$lecture->id];
    ratingcheck($report['students'] === 2 && $row['count'] === 2 && $row['average'] === 3.5 && !isset($report['lectures'][$talk->id])
        && !str_contains(json_encode($row['comments']), 'Demo'),
        'Admin report covers lectures only, with counts and average, without demo ratings');
    foreach (['student', 'mentor'] as $key) {
        \core\session\manager::set_user($users[$key]);
        $denied = false;
        try { ratings::get_report($course); } catch (required_capability_exception $e) { $denied = true; }
        ratingcheck($denied, ucfirst($key) . ' cannot open the report');
    }

    \core\session\manager::set_user($users['student']);
    $_SERVER['REQUEST_METHOD'] = 'GET'; $_GET = [];
    ob_start(); require($CFG->dirroot . '/local/web3talents/rate_lecture.php'); $html = ob_get_clean();
    ratingcheck(str_contains($html, 'name="sessionid" value="' . $lecture->id . '"') && preg_match('/value="5"[^>]*checked/', $html)
        && str_contains($html, 'Update rating'), 'Student form shows own saved rating');
    \core\session\manager::set_user($admin);
    // Fresh page state: the student page above already printed its header and footer.
    $PAGE = new moodle_page(); $OUTPUT = new bootstrap_renderer();
    ob_start(); require($CFG->dirroot . '/local/web3talents/speaker_ratings.php'); $html = ob_get_clean();
    $table = substr($html, (int)strpos($html, 'w3t-rating-report'));
    ratingcheck(str_contains($table, '3.5') && str_contains($table, 'Too fast &lt;b&gt;pace') && !str_contains($table, '<b>pace')
        && !str_contains($table, fullname($users['other'])) && !str_contains($table, 'Presentations'),
        'Admin report escapes comments, hides names and lists lectures only');
} finally {
    try { $tx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
echo "Fixtures rolled back; no emails sent.\n";
