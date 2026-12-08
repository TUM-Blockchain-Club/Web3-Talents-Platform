<?php
/** Isolated regression for chronological presentation selection; fixtures always roll back. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest with email disabled');
}
require_once($CFG->dirroot.'/course/lib.php');
use local_web3talents\local\participation_service as participation;
use local_web3talents\local\room_mentor_service as mentors;
function sessioncheck(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
$tx=$DB->start_delegated_transaction(); $rollback=new RuntimeException('Intentional rollback');
try {
    $admin=get_admin(); \core\session\manager::set_user($admin); $now=time();
    $course=create_course((object)['fullname'=>'Mentor session fixture','shortname'=>'mentor-sessions-'.$now,
        'category'=>$DB->get_field_sql('SELECT MIN(id) FROM {course_categories}')]);
    $lecture=participation::create_session($course->id,'Topic 1 — Lecture',$now+1000,'',$admin->id);
    $first=participation::create_session($course->id,'Topic 1 — Presentations',$now+2000,'',$admin->id);
    $last=participation::create_session($course->id,'Topic 10 — Presentations',$now+100000,'',$admin->id);
    $times=['timecreated'=>$now,'timemodified'=>$now];
    $set=$DB->insert_record('local_w3t_pset',$times+['courseid'=>$course->id,'name'=>'Fixture','active'=>1]);
    $round=$DB->insert_record('local_w3t_round',$times+['courseid'=>$course->id,'partnersetid'=>$set,'name'=>'Topic 1',
        'status'=>'finalized','opentime'=>$now-1000,'closetime'=>$now+1500]);
    $rid=$DB->insert_record('local_w3t_room_result',$times+['courseid'=>$course->id,'roundid'=>$round,'roomcount'=>1,'generatedby'=>$admin->id]);
    $DB->insert_record('local_w3t_room',['resultid'=>$rid,'roomname'=>'Room1','sortorder'=>1]);
    $result=$DB->get_record('local_w3t_room_result',['id'=>$rid]);
    foreach ([$lecture,$first] as $session) {
        $DB->insert_record('local_w3t_mavail',$times+['sessionid'=>$session->id,'userid'=>$admin->id,'availability'=>'available','notes'=>'Keep this']);
    }
    $responses=$DB->get_records('local_w3t_mavail',[],'id');
    $sessions=participation::get_mentor_sessions($course->id);
    sessioncheck(array_map('intval',array_keys($sessions))===[(int)$first->id,(int)$last->id], 'Mentor list is chronological and omits lectures');
    sessioncheck(count(participation::get_sessions($course->id))===3,'Attendance calendar still includes lectures');
    sessioncheck(mentors::default_session_id($course->id,$result,$now)===(int)$first->id,'Legacy rooms default to Topic 1, not Topic 10');
    sessioncheck(mentors::default_session_id($course->id,$result,$now+200000)===(int)$first->id,'Historical allocation stays on its presentation');
    sessioncheck(mentors::default_session_id($course->id,null,$now)===(int)$first->id,'No allocation defaults to nearest upcoming presentation');
    $result->sessionid=$last->id;
    sessioncheck(mentors::default_session_id($course->id,$result,$now)===(int)$last->id,'Explicit session binding takes priority');
    $result->sessionid=0;
    $denied=false;
    try {mentors::validate_session($lecture->id,$course->id);} catch(moodle_exception $e){$denied=$e->errorcode==='mentor_presentation_required';}
    sessioncheck($denied,'Lecture rejected server-side for mentor assignment');
    set_config('fundamentals_course_shortname',$course->shortname,'local_web3talents');
    $_SERVER['REQUEST_METHOD']='GET'; $_GET=[];
    ob_start(); require($CFG->dirroot.'/local/web3talents/'.(in_array('--grading',$argv,true)?'mentor_grading.php':'mentor_availability.php')); $html=ob_get_clean();
    if (in_array('--grading',$argv,true)) {
        sessioncheck(str_contains($html,'name="sessionid" value="'.$first->id.'"')
            && !str_contains($html,'name="sessionid" value="'.$last->id.'"'),'Auto-assign forms carry Topic 1 session ID');
        // The CLI renderer omits page scripts; inspect the queued browser footer too.
        sessioncheck(str_contains($html.$PAGE->requires->get_end_code(),'mentor_grading.js'),'Session selector reload protection loaded');
    } else {
        sessioncheck(!str_contains($html,'name="availability['.$lecture->id.']"')
            && str_contains($html,'name="availability['.$first->id.']"')
            && str_contains($html,'name="availability['.$last->id.']"'),'Availability form offers presentations only');
    }
    sessioncheck($responses==$DB->get_records('local_w3t_mavail',[],'id'),'All previous responses retained');
} finally {
    try{$tx->rollback($rollback);}catch(RuntimeException $e){if($e!==$rollback)throw $e;}
}
echo "Fixtures rolled back; no emails sent.\n";
