<?php
/** Actual CSV/XLSX export regressions in isolated CI only. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
use local_web3talents\local\room_assignment_service as exports;
function mentor_check(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    echo 'PASS: ' . $label . PHP_EOL;
}
function export_sheet(int $resultid): \PhpOffice\PhpSpreadsheet\Spreadsheet {
    $path = exports::write_internal_excel_file($resultid);
    try { return \PhpOffice\PhpSpreadsheet\IOFactory::load($path); }
    finally { unlink($path); }
}
$tx = $DB->start_delegated_transaction();
$rollback = new RuntimeException('Intentional fixture rollback');
try {
    require(__DIR__ . '/mentor-room-test-fixture.php');
    $before = $DB->get_records('local_w3t_room_mentor', ['resultid' => $resultid], 'id');
    $first = $DB->get_record('user', ['id' => $mentor1], '*', MUST_EXIST);
    $second = $DB->get_record('user', ['id' => $mentor2], '*', MUST_EXIST);
    $rows = exports::get_zoom_csv_rows($resultid);
    mentor_check($rows[0] === ['Pre-assign Room Name', 'Email Address'] && count($rows) === 6,
        'Zoom keeps its two-column schema and includes three students plus two mentors');
    $byemail = array_column(array_slice($rows, 1), 0, 1);
    mentor_check($byemail[strtolower($first->email)] === 'Scope room 0'
        && $byemail[strtolower($second->email)] === 'Scope room 1',
        'Each mentor is pre-assigned to their saved room');
    $studentemails = $DB->get_fieldset_select('user', 'email', 'id IN (' . implode(',', [$student1, $student2, $student3]) . ')');
    mentor_check(count(array_intersect($studentemails, array_keys($byemail))) === 3,
        'Student assignments are preserved');
    require_once($CFG->libdir . '/csvlib.class.php');
    $csv = csv_export_writer::print_array($rows, 'comma', '"', true);
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, $csv); rewind($stream);
    $parsed = [];
    while (($line = fgetcsv($stream, 0, ',', '"', '')) !== false) { $parsed[] = $line; }
    fclose($stream);
    mentor_check(array_slice($parsed, 1) === array_slice($rows, 1), 'Actual CSV serialization preserves mentor room rows');

    // Exported names are data, not spreadsheet formulas.
    $DB->set_field('user', 'firstname', '=1+1', ['id' => $mentor1]);
    $book = export_sheet($resultid);
    $sheet = $book->getActiveSheet();
    $data = $sheet->toArray(null, false, false, false);
    $start = array_search('Mentors', array_column($data, 0), true);
    mentor_check($start !== false && count($data) === $start + 4, 'A single mentor roster ends the workbook');
    mentor_check($book->getSheetCount() === 1 && $start >= 3
        && !array_filter(array_merge(...array_slice($data, $start - 3, 3)), fn($value) => $value !== null),
        'Three blank rows separate the team and mentor sections on the same sheet');
    $top = $sheet->getStyle([1, $start + 1])->getBorders();
    $topcorner = $top->getTop()->getBorderStyle() === 'medium' && $top->getLeft()->getBorderStyle() === 'medium';
    $bottom = $sheet->getStyle([2, count($data)])->getBorders();
    mentor_check($topcorner && $bottom->getBottom()->getBorderStyle() === 'medium'
        && $bottom->getRight()->getBorderStyle() === 'medium',
        'One outer border encloses the mentor heading through the last room');
    $topics = array_slice($data, 0, $start);
    $headers = array_filter($topics, fn($row) => $row[0] === 'Breakout Room #');
    mentor_check(count($headers) === 2 && !array_filter($headers,
        fn($row) => $row !== ['Breakout Room #', 'Person 1', 'Person 2', 'Person 3']),
        'Each topic has only room and participant columns');
    $firstlabel = '=1+1 ' . $first->lastname;
    mentor_check(!array_intersect([$firstlabel, fullname($second)], array_merge(...$topics)),
        'Mentor names are not repeated beside the groups');
    mentor_check(!array_intersect(array_merge($studentemails, [$first->email, $second->email]), array_merge(...$data)),
        'Internal workbook contains no student or mentor email addresses');
    mentor_check(array_slice($data[$start + 1], 0, 2) === ['Breakout Room #', 'Mentor']
        && array_slice($data[$start + 2], 0, 2) === ['Scope room 0', $firstlabel]
        && array_slice($data[$start + 3], 0, 2) === ['Scope room 1', fullname($second)],
        'Mentors are listed once with their saved rooms');
    mentor_check($sheet->getCell([2, $start + 3])->getDataType() === 's', 'Mentor name is stored as literal text');
    $book->disconnectWorksheets();
    $DB->set_field('user', 'firstname', $first->firstname, ['id' => $mentor1]);

    $duplicate = exports::get_result_state($resultid);
    $duplicate['rooms'][0]['assignments'][0]['members'][] = $first;
    mentor_check(count(exports::get_zoom_csv_rows($resultid, null, $duplicate)) === 6,
        'A person listed as both student and mentor in the same room is exported only once');
    $duplicate['rooms'][1]['assignments'][0]['members'][] = $first;
    mentor_denied(fn() => exports::get_zoom_csv_rows($resultid, null, $duplicate),
        'Conflicting room assignments for one Zoom email are rejected');
    $DB->set_field('user', 'email', 'invalid-email', ['id' => $mentor1]);
    mentor_denied(fn() => exports::get_zoom_csv_rows($resultid), 'Mentor email receives the same validation as student emails');
    $DB->set_field('user', 'email', $first->email, ['id' => $mentor1]);

    $DB->set_field('local_w3t_room_result', 'sessionid', $empty->id, ['id' => $resultid]);
    mentor_check(count(exports::get_zoom_csv_rows($resultid)) === 4,
        'Mentors from a different session are not exported');
    $DB->set_field('local_w3t_room_result', 'sessionid', $sessionid, ['id' => $resultid]);
    mentor_check($before == $DB->get_records('local_w3t_room_mentor', ['resultid' => $resultid], 'id'),
        'Downloading exports does not change mentor assignments');
    $DB->delete_records('local_w3t_room_mentor', ['resultid' => $resultid, 'roomid' => $room2]);
    mentor_check(count(exports::get_zoom_csv_rows($resultid)) === 5, 'Rooms without mentors still export all students');
    $book = export_sheet($resultid);
    $data = $book->getActiveSheet()->toArray(null, false, false, false);
    mentor_check(array_slice(end($data), 0, 2) === ['Scope room 1', 'Mentor not assigned yet'],
        'Mentor roster clearly flags an unassigned room');
    $book->disconnectWorksheets();
} finally {
    try { $tx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
echo "Fixtures rolled back; no emails sent.\n";
