<?php
/** Read-only deployed guide/access checks; no test enrolments or emails. */
define('CLI_SCRIPT',true);require('/var/www/html/config.php');
use local_web3talents\local\participation_service as participation;
use local_web3talents\local\mentor_grading_service as grading;
function guide_check($ok,$label){if(!$ok){throw new RuntimeException('FAIL: '.$label);}echo 'PASS: '.$label.PHP_EOL;}
$course=participation::get_configured_course();$ctx=context_course::instance($course->id);
$mentor=$DB->get_record('course_modules',['course'=>$course->id,'idnumber'=>'w3t-mentor-guide'],'*',MUST_EXIST);
$workflow=$DB->get_record('page',['course'=>$course->id,'name'=>'Course Home And Weekly Workflow'],'*',MUST_EXIST);
$pcm=get_coursemodule_from_instance('page',$workflow->id,$course->id,false,MUST_EXIST);
$students=participation::get_students($course);$mentors=participation::get_mentors($course);
guide_check(count($students)>0 && count($mentors)>0,'Actual student and mentor populations available');
foreach($students as $u){
 $info=get_fast_modinfo($course,$u->id);
 guide_check(!$info->get_cm($mentor->id)->uservisible && !$info->get_cm($mentor->id)->available,'Mentor page/file availability denied for student '.$u->id);
 guide_check($info->get_cm($pcm->id)->uservisible,'Participant guide accessible for student '.$u->id);
}
foreach($mentors as $u){guide_check(get_fast_modinfo($course,$u->id)->get_cm($mentor->id)->uservisible,'Mentor guide accessible for mentor '.$u->id);}
guide_check(get_fast_modinfo($course,get_admin()->id)->get_cm($mentor->id)->uservisible,'Mentor guide accessible to administrator');
$fs=get_file_storage();
foreach([[$pcm->id,'Web3_Talents_Participant_Guide_2026-27.pdf','7e3358102516d8afab271d0491808f1dca9c079c1066b9cc8e34d73a22036f4c'],[$mentor->id,'Web3_Talents_Mentor_Guide_2026-27.pdf','82a6840a8b848bf2a30292681ae4c20996cabcd839f68ebef0eb3ad0a44f2578']] as [$cmid,$name,$hash]){
 $f=$fs->get_file(context_module::instance($cmid)->id,'mod_page','content',0,'/',$name);
 guide_check($f && hash('sha256',$f->get_content())===$hash,'Stored PDF matches supplied original: '.$name);
}
guide_check(grading::MAX_GRADE===6 && grading::normalise_grade('2.5')===2.5,'0-6 half-point grading active');
$col=$DB->get_columns('local_w3t_room_grade')['grade'];guide_check($col->meta_type==='N' && $col->scale==1,'Grade database column retains one decimal place');
guide_check(!str_contains(get_string('mentor_grading_intro','local_web3talents'),'0-7'),'No stale 0-7 grading introduction');
guide_check(str_contains($workflow->content,'13 January') && str_contains($workflow->content,'CEST') && str_contains($workflow->content,'Topics 7-10'),'Workflow reflects schedule and rotation details');
echo json_encode(['students_verified'=>count($students),'mentors_verified'=>count($mentors),'mentor_cmid'=>$mentor->id,'participant_cmid'=>$pcm->id,'existing_grade_count'=>$DB->count_records('local_w3t_room_grade'),'emails'=>0],JSON_PRETTY_PRINT).PHP_EOL;
