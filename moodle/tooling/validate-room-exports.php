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
    $headers = array_values(array_filter($data, fn($row) => $row[0] === 'Breakout Room #'));
    mentor_check($headers[0] === ['Breakout Room #', 'Person 1', 'Person 2', 'Person 3', 'Mentor', 'Mentor email'],
        'Internal workbook preserves student columns and adds Mentor and Mentor email');
    $roomrows = array_filter($data, fn($row) => $row[0] === 'Scope room 0');
    mentor_check(count($roomrows) === 2, 'Mentor appears beside their room under every topic');
    foreach ($roomrows as $offset => $row) {
        mentor_check($row[4] === '=1+1 ' . $first->lastname && $row[5] === $first->email,
            'Workbook maps mentor name and email to the correct room');
        mentor_check($sheet->getCell([5, $offset + 1])->getDataType() === 's', 'Mentor name is stored as literal text');
    }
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
    foreach (array_filter($data, fn($row) => $row[0] === 'Scope room 1') as $row) {
        mentor_check($row[4] === 'Mentor not assigned yet' && empty($row[5]), 'Workbook clearly flags an unassigned mentor');
    }
    $book->disconnectWorksheets();
} finally {
    try { $tx->rollback($rollback); } catch (RuntimeException $e) { if ($e !== $rollback) { throw $e; } }
}
echo "Fixtures rolled back; no emails sent.\n";
