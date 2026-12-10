<?php
/** Isolated grading persistence checks. Never runs against the production DB. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled.');
}
use local_web3talents\local\mentor_grading_service as grading;
use local_web3talents\local\participation_service as attendance;
function mentor_check(bool $ok,string $label): void {
    if (!$ok) { throw new RuntimeException('FAIL: '.$label); }
    echo 'PASS: '.$label.PHP_EOL;
}
$before=$DB->count_records('local_w3t_room_grade');
$beforeattendance=$DB->count_records('local_w3t_attendance');
$transaction=$DB->start_delegated_transaction();
$rollback=new RuntimeException('Intentional isolated fixture rollback');
try {
    require(__DIR__ . '/mentor-room-test-fixture.php');
    $lecturesession = attendance::create_session($course->id, 'Fixture lecture', time(), '', $admin);
    mentor_denied(fn() => grading::save_grade($lecturesession->id, $resultid, $room1, $student1, 4, '', $admin),
        'An administrator cannot write a lecture grade');
    if (in_array('--lecture', $argv, true)) {
        \core\session\manager::set_user(get_admin());
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['sessionid' => $lecturesession->id];
        ob_start(); require($CFG->dirroot . '/local/web3talents/mentor_grading.php'); $html = ob_get_clean();
        mentor_check(str_contains($html, get_string('lecture_attendance_only', 'local_web3talents'))
            && !str_contains($html, 'value="savegrades"') && str_contains($html, 'participation.php?sessionid=' . $lecturesession->id),
            'An old lecture grading link offers attendance without a grade form');
        return;
    }
    $originalassignments = grading::get_assignments_by_room($sessionid, $resultid);
    mentor_denied(fn() => grading::assign_mentor($sessionid, $resultid, $room2, $mentor1, $mentor1),
        'Mentor cannot assign themselves to another room through the service');
    mentor_denied(fn() => grading::assign_mentor($sessionid, $resultid, $room1, 0, $mentor1),
        'Mentor cannot clear their own room assignment');
    mentor_denied(fn() => grading::auto_assign_available_mentors($sessionid, $resultid, $mentor1),
        'Mentor cannot trigger automatic mentor assignment');
    mentor_check(grading::get_assignments_by_room($sessionid, $resultid) == $originalassignments,
        'Rejected mentor assignment requests preserve all rooms');
    grading::save_grades_bulk($sessionid,$resultid,$room1,[$student1=>['grade'=>6,'notes'=>'Clear presentation'], $student2=>['grade'=>0,'notes'=>'Needs support']],$mentor1,$state);
    $grades=grading::get_grades_by_user($sessionid,$resultid);
    mentor_check(count($grades)===2 && (float)$grades[$student1]->grade===6.0 && (float)$grades[$student2]->grade===0.0
        && $grades[$student1]->notes==='Clear presentation','Scores 0 and 6 and feedback persist');
    $rejected=false;
    try { grading::save_grades_bulk($sessionid,$resultid,$room1,[$student1=>['grade'=>3],$student2=>['grade'=>8]],$mentor1,$state); }
    catch(moodle_exception $e) {$rejected=$e->errorcode==='error_invalid_room_grade';}
    $grades=grading::get_grades_by_user($sessionid,$resultid);
    mentor_check($rejected && (float)$grades[$student1]->grade===6.0,'Invalid bulk grade rejects the whole request');
    foreach ([7, -0.5, 1.25, 'not-a-score', '2.5oops', true, INF, NAN, ''] as $invalid) {
        $rejected=false;
        try { grading::save_grades_bulk($sessionid,$resultid,$room1,[$student1=>['grade'=>2.5],$student2=>['grade'=>$invalid]],$mentor1,$state); }
        catch(moodle_exception $e) {$rejected=$e->errorcode==='error_invalid_room_grade';}
        mentor_check($rejected && (float)grading::get_grades_by_user($sessionid,$resultid)[$student1]->grade===6.0, 'Invalid or non-half-point score rejected without partial writes');
    }
    for ($half=0;$half<=12;$half++) {
        grading::save_grades_bulk($sessionid,$resultid,$room1,[$student1=>['grade'=>number_format($half/2,1,'.',''),'notes'=>'Half-point check']],$mentor1,$state);
        mentor_check((float)grading::get_grades_by_user($sessionid,$resultid)[$student1]->grade===(float)($half/2), 'Half-point score '.$half.'/2 persists exactly');
    }
    $rejected=false;
    try { grading::save_grade($sessionid,$resultid,$room1,$student3,5,'',$mentor1,$state); }
    catch(moodle_exception $e) {$rejected=$e->errorcode==='error_grade_student_not_in_room';}
    mentor_check($rejected,'Students outside the assigned room are rejected');
    $rooms=grading::rooms_for_mentor($state,[$room1=>(object)['mentorid'=>$mentor1],$room2=>(object)['mentorid'=>$mentor2]],$mentor1);
    mentor_check(count($rooms)===1 && (int)$rooms[0]['room']->id===$room1,'Mentor view contains only their assigned room');
    grading::save_grade($sessionid,$resultid,$room1,$student1,2.5,'Updated feedback',$mentor1,$state);
    $grades=grading::get_grades_by_user($sessionid,$resultid);
    mentor_check(count($grades)===2 && (float)$grades[$student1]->grade===2.5 && $grades[$student1]->notes==='Updated feedback','Updating a half-point score does not duplicate or truncate it');
    grading::save_grade($sessionid,$resultid,$room1,$student1,null,'',$mentor1,$state);
    mentor_check(count(grading::get_grades_by_user($sessionid,$resultid))===1,'Not graded clears a previous grade');
    grading::save_grade($sessionid,$resultid,$room2,$student3,5.5,'Admin feedback',$admin);
    mentor_check((float)grading::get_grades_by_user($sessionid,$resultid)[$student3]->grade===5.5,'Admin can grade any room');
    $DB->set_field('local_w3t_room_result','courseid',SITEID,['id'=>$resultid]);
    mentor_denied(fn()=>grading::save_grade($sessionid,$resultid,$room1,$student1,5,'',$admin),'Cross-course result rejected even for admin');
    $DB->set_field('local_w3t_room_result','courseid',$course->id,['id'=>$resultid]);
    $DB->set_field('local_w3t_attendance','source','zoom',['sessionid'=>$sessionid,'userid'=>$student1]);
    $originalattendance=attendance::get_attendance_by_user($sessionid)[$student1];
    grading::save_grades_and_attendance($sessionid,$resultid,$room1,
        [$student1=>['grade'=>2.5,'notes'=>'Separate grade feedback']],[$student1=>'late',$student2=>''],$mentor1);
    mentor_check(attendance::get_attendance_by_user($sessionid)[$student1]==$originalattendance,
        'Saving unchanged Zoom attendance preserves source, notes and timestamps');
    mentor_check(!isset(attendance::get_attendance_by_user($sessionid)[$student2]),
        'Unrecorded attendance stays unrecorded, not absent');
    $beforecombined=grading::get_grades_by_user($sessionid,$resultid);
    foreach ([[$student1=>'absent',$student3=>'present'],[$student1=>'invalid']] as $forged) {
        mentor_denied(fn()=>grading::save_grades_and_attendance($sessionid,$resultid,$room1,
            [$student1=>['grade'=>6]],$forged,$mentor1),'Forged or invalid attendance rejects the combined save');
    }
    mentor_denied(fn()=>grading::save_grades_and_attendance($sessionid,$resultid,$room1,
        [$student1=>['grade'=>8]],[$student1=>'absent'],$mentor1),'Invalid grade rejects attendance update too');
    mentor_denied(fn()=>grading::save_grades_and_attendance($sessionid,$resultid,$room2,
        [$student3=>['grade'=>5]],[$student3=>'present'],$mentor1),'Combined save cannot target another mentor room');
    mentor_denied(fn()=>grading::save_grades_and_attendance($sessionid,$resultid,$room1,
        [],[$student1=>'present'],$student1),'Student cannot use combined grading and attendance');
    mentor_check($beforecombined==grading::get_grades_by_user($sessionid,$resultid)
        && attendance::get_attendance_by_user($sessionid)[$student1]==$originalattendance,
        'Rejected combined requests leave both records unchanged');
    grading::save_grades_and_attendance($sessionid,$resultid,$room1,
        [$student1=>['grade'=>2.5,'notes'=>'Contributed while absent'],$student2=>['grade'=>null]],
        [$student1=>'absent',$student2=>'excused'],$mentor1);
    $savedattendance=attendance::get_attendance_by_user($sessionid);
    mentor_check($savedattendance[$student1]->status==='absent' && $savedattendance[$student1]->source==='manual'
        && $savedattendance[$student1]->notes===$originalattendance->notes
        && (int)$savedattendance[$student1]->participation===4
        && (float)grading::get_grades_by_user($sessionid,$resultid)[$student1]->grade===2.5,
        'Combined save persists independent score and manual attendance without erasing attendance notes/history');
    mentor_check($savedattendance[$student2]->status==='excused'
        && !isset(grading::get_grades_by_user($sessionid,$resultid)[$student2]),
        'Attendance can be recorded without a grade');
    $rendergrading=in_array('--grading',$argv,true);
    $renderadmin=in_array('--admin',$argv,true);
    // A second allocated session has no assignment for this mentor; only an admin needs a picker.
    $secondround = $DB->insert_record('local_w3t_round', $times + ['courseid' => $course->id, 'partnersetid' => $pset,
        'name' => 'Second grading session', 'opentime' => $now, 'closetime' => $now + 3600]);
    $DB->insert_record('local_w3t_room_result', $times + ['courseid' => $course->id, 'roundid' => $secondround,
        'sessionid' => $empty->id, 'roomcount' => 1, 'generatedby' => $admin]);
    \core\session\manager::set_user($DB->get_record('user',['id'=>$renderadmin ? $admin : $mentor1],'*',MUST_EXIST));
    $_SERVER['REQUEST_METHOD']='GET';
    $_GET=['sessionid'=>$sessionid];
    ob_start();
    require($CFG->dirroot.'/local/web3talents/'.($rendergrading ? 'mentor_grading.php' : 'participation.php'));
    $html=ob_get_clean();
    if ($rendergrading && !$renderadmin) {
        mentor_check(!str_contains($html, 'Back to admin dashboard')
            && !str_contains($html, '/local/web3talents/room_assignments.php')
            && !str_contains($html, 'To assign or change room mentors'),
            'Mentor view hides admin navigation, room-management links and admin-only instructions');
        mentor_check(str_contains($html,'name="grade['.$student1.']"')
            && !str_contains($html,'name="grade['.$student3.']"')
            && !str_contains($html,'value="assignmentor"'),'Rendered mentor grading is restricted to their room');
        mentor_check(str_contains($html,'name="attendance['.$student1.']"')
            && !str_contains($html,'name="attendance['.$student3.']"')
            && str_contains($html,'Save grades and attendance'), 'Mentor can mark attendance directly beside their own-room grades');
    } else if ($rendergrading && $renderadmin) {
        mentor_check(!str_contains($html, 'Back to admin dashboard') && !str_contains($html, 'value="assignmentor"')
            && !str_contains($html, 'name="mentorid"'),
            'Admin grading omits dashboard navigation and room-assignment editing');
        mentor_check(str_contains($html,'name="attendance['.$student3.']"')
            && !str_contains($html,'value="autoassign"')
            && !str_contains($html,'Auto-assign available mentors'), 'Admin grading includes attendance but no duplicate auto-assignment button');
    } else if ($renderadmin) {
        mentor_check(str_contains($html,'value="createsession"') && str_contains($html,'value="updatesession"')
            && str_contains($html,'name="status['.$student3.']"')
            && !str_contains($html,'name="participation['),'Admin keeps session management and whole-course attendance, without legacy scoring');
    } else {
    mentor_check(str_contains($html,'name="status['.$student1.']"')
        && !str_contains($html,'name="status['.$student3.']"'),'Rendered mentor attendance shows only own-room controls');
    mentor_check(!str_contains($html,'value="createsession"') && !str_contains($html,'value="updatesession"')
        && !str_contains($html,'zoom_attendance.php') && !str_contains($html,'name="participation['),
        'Rendered mentor page has no session-management, global Zoom review, or legacy score controls');
    }
    if ($rendergrading) {
        mentor_check(str_contains($html, 'id="sessionid"') === $renderadmin
            && !str_contains($html, 'To assign or change room mentors'), 'Show picker only when multiple sessions can be graded');
        mentor_check(str_contains($html, 'Mentor notes') && !str_contains($html, 'Admin notes'),
            'Grading feedback is labelled Mentor notes');
    }
} finally {
    try {$transaction->rollback($rollback);} catch(RuntimeException $e) {if ($e!==$rollback) {throw $e;}}
}
mentor_check($before===$DB->count_records('local_w3t_room_grade'),'All synthetic grade changes rolled back');
mentor_check($beforeattendance===$DB->count_records('local_w3t_attendance'),'All synthetic attendance changes rolled back');
