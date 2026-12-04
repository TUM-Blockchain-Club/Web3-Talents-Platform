<?php
/** Upload the approved November guides and align course copy. No messages or enrolment changes. */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->libdir . '/clilib.php');
use local_web3talents\local\mentor_tools_access;
[$options,$unknown] = cli_get_params(['apply'=>false,'participant'=>'','mentor'=>''],[]);
if ($unknown || !$options['participant'] || !$options['mentor']) { cli_error('Use --participant=/path.pdf --mentor=/path.pdf [--apply]'); }
$CFG->noemailever=true; $CFG->nosmsever=true;
\core\session\manager::set_user(get_admin());
$course=\local_web3talents\local\participation_service::get_configured_course();
if ((int)$course->id!==2) { cli_error('Unexpected course'); }
foreach (['participant','mentor'] as $key) {
    if (!is_readable($options[$key]) || file_get_contents($options[$key],false,null,0,5)!=='%PDF-') { cli_error('Invalid '.$key.' PDF'); }
}
$page=$DB->get_record('page',['course'=>2,'name'=>'Course Home And Weekly Workflow'],'*',MUST_EXIST);
$cm=get_coursemodule_from_instance('page',$page->id,2,false,MUST_EXIST);
$parent=$DB->get_record('course_modules',['course'=>2,'idnumber'=>'w3t-mentor-tools'],'*',MUST_EXIST);
$section=$DB->get_record('course_sections',['course'=>2,'component'=>'mod_subsection','itemid'=>$parent->instance],'*',MUST_EXIST);
$accessgroup=$DB->get_record('groups',['courseid'=>2,'idnumber'=>mentor_tools_access::GROUP_IDNUMBER],'*',MUST_EXIST);
$restriction=json_encode(['op'=>'&','c'=>[['type'=>'group','id'=>(int)$accessgroup->id]],'showc'=>[false]]);
if ($parent->availability!==$restriction || $section->availability!==$restriction) { cli_error('Mentor restrictions differ'); }
$topics=[
 ['The Need for Decentralization & Digital Trust','2026-12-02','2026-12-09'],
 ['Cryptography: Hashing, Keys & Signatures','2026-12-16','2026-12-23'],
 ['Wallets, Peer-to-Peer Networks & Propagation','2027-01-13','2027-01-20'],
 ['Bitcoin: Data Structure & Transactions','2027-01-27','2027-02-03'],
 ['Proof-of-Work, Proof-of-Stake & the Blockchain Trilemma','2027-02-10','2027-02-17'],
 ['Ethereum: The World Computer','2027-02-24','2027-03-03'],
 ['Smart Contracts, Gas, Token Standards & Oracles','2027-03-10','2027-03-17'],
 ['Tokenomics','2027-03-24','2027-03-31'],
 ['Stablecoins, Real World Assets & DeFi Intro','2027-04-07','2027-04-14'],
 ['Taxation in Crypto','2027-04-21','2027-04-28'],
];
$calendar='<div class="table-responsive"><table class="table"><caption>2026-27 session calendar. All sessions start at 18:00 Berlin time.</caption><thead><tr><th scope="col">Topic</th><th scope="col">Lecture &amp; kickoff</th><th scope="col">Presentation &amp; debrief</th></tr></thead><tbody>';
foreach ($topics as $i=>[$title,$lecture,$presentation]) {
    $calendar.='<tr><th scope="row">'.($i+1).'. '.s($title).(in_array($i,[3,6])?' (new teams)':'').'</th><td>'.date('d.m.Y',strtotime($lecture)).'</td><td>'.date('d.m.Y',strtotime($presentation)).'</td></tr>';
}
$calendar.='</tbody></table></div>';
$filename='Web3_Talents_Participant_Guide_2026-27.pdf';
$content=<<<HTML
<div id="w3t-participant-guide-2026-27"><h3>Participant guide</h3><p>Read the updated guide for the 2026-27 cohort.</p><p><a href="@@PLUGINFILE@@/{$filename}">Download the Participant Guide (PDF)</a></p></div>
<h3>Key logistics</h3><p><strong>Wednesdays at 18:00 Berlin time, from 2 December 2026 to 28 April 2027.</strong> The programme is fully online, with 20 sessions lasting approximately 1-1.5 hours. Allow approximately 5-7 hours per week including preparation.</p>
<p><strong>No sessions on 30 December or 6 January. Sessions resume on 13 January.</strong> Follow Berlin local time throughout: CET in winter and CEST after the spring clock change.</p>
<p>Use <strong>Join live session on Zoom</strong> at the top of Overview. <strong>Always use the same full name and email in Zoom and Moodle</strong> so attendance and breakout-room matching work correctly. Cameras must be on during sessions, as stated in the Participant Guide.</p>
<h3>Communication and course tools</h3><p><strong>Our cohort WhatsApp community is the main communication channel.</strong> Use it for updates, reminders, questions and team coordination.</p><p><a href="https://chat.whatsapp.com/LAYZdrkfg5tAxZVVyILj9e">Join the cohort WhatsApp community</a></p><p>Moodle holds worksheets, subtopics, topic selection, room assignments and recordings. Find available recordings in <strong>Recordings</strong> at the top of Overview.</p>
<h3>Your team and subtopic</h3><p>The team structure is groups of three, formed at kickoff. Keep the same team for <strong>Topics 1-3</strong>, change teams for <strong>Topics 4-6</strong>, and change again for <strong>Topics 7-10</strong>. Each topic has four subtopics.</p><p>When selection opens, use <strong>Choose Weekly Topic</strong> to select for your team. The organisers open each round and publish room allocations. Check <strong>My room assignment</strong> once allocations are published; mentors are assigned by room, so you will work with different mentors.</p>
<h3>Week A: Lecture &amp; topic kickoff</h3><ul><li>Housekeeping and introductions: up to 15 minutes.</li><li>Expert lecture: approximately one hour, followed by at least 15 minutes of Q&amp;A.</li><li>After the lecture, use your released worksheet to research and prepare your subtopic asynchronously.</li></ul><p><strong>Worksheets release at 19:30 Berlin time on each topic's lecture date.</strong> Prepare a <strong>10-15 minute presentation</strong> and at least one original diagram, timeline or comparison table. Do not just copy images; use primary sources such as whitepapers and developer documentation wherever possible.</p>
<h3>Week B: Presentation &amp; debrief</h3><ul><li>A host gives a 15-minute crypto-news briefing in the main room.</li><li>Breakout rooms contain up to four teams of three plus one mentor: up to 13 people. Teams represent different subtopics; incomplete rooms may cover fewer than four.</li><li>Each team presents for 10-15 minutes with brief mentor comments between presentations.</li><li>Stay in the breakout room for the mentor-led debrief and Q&amp;A, lasting at least 15 minutes.</li></ul><p>Mentors record individual attendance and performance during presentation weeks. Points contribute to certification eligibility. The programme's planned certificate formats are PDF and NFT; issuance is coordinated by the organising team after the cohort.</p><p>Breakout rooms are recorded only if everyone in the room agrees.</p>
<h3>Session calendar</h3>{$calendar}
HTML;
$mentorfilename='Web3_Talents_Mentor_Guide_2026-27.pdf';
$mentorcontent=<<<HTML
<h3>Mentor guide</h3><p><a href="@@PLUGINFILE@@/{$mentorfilename}">Download the updated Mentor Guide (PDF)</a></p><p>This page and its PDF are restricted to mentors and administrators.</p>
<h3>Your commitment</h3><p>Mentors are needed in every presentation-and-debrief session, starting on <strong>9 December 2026</strong>, at <strong>18:00 Berlin time</strong>. There are ten presentation sessions through 28 April 2027. Lecture attendance is optional but recommended. Sessions last approximately 1-1.5 hours.</p>
<p>Coordinate availability in the cohort <a href="https://chat.whatsapp.com/LAYZdrkfg5tAxZVVyILj9e">WhatsApp community</a>. Also keep <strong>My mentor availability</strong> in Moodle up to date because room allocation uses those entries. Organisers publish rooms and assign one mentor per room; your participants appear after that step.</p>
<h3>During a presentation session</h3><p>After the host's 15-minute news briefing, supervise a room of up to four teams of three. Each team presents a different subtopic for 10-15 minutes. Correct misunderstandings, comment briefly between presentations, and finish with at least 15 minutes of debrief and Q&amp;A. Not every room will have all four teams. Record a breakout only with everyone's agreement.</p>
<h3>Scoring sheet in Moodle</h3><p>Use <strong>Grading and feedback</strong> to record an individual score and feedback for every participant in your assigned room. Use <strong>Attendance</strong> for attendance; Zoom matching does not determine presentation quality or camera scores.</p>
HTML;
$mentorcontent.=get_string('mentor_grading_rubric','local_web3talents');
$mentorcontent.='<h3>Session calendar</h3>'.$calendar.'<p>No sessions on 30 December or 6 January. Sessions resume on 13 January. All times follow Europe/Berlin, including the spring change to CEST.</p>';
echo json_encode(['workflow_cmid'=>$cm->id,'mentor_section'=>$section->id,'participant_sha256'=>hash_file('sha256',$options['participant']),'mentor_sha256'=>hash_file('sha256',$options['mentor']),'apply'=>(bool)$options['apply'],'emails'=>0],JSON_PRETTY_PRINT).PHP_EOL;
if (!$options['apply']) { exit; }
if ((int)get_config('local_web3talents','version') < 2026113000) { cli_error('Upgrade grading first'); }
$fs=get_file_storage();$pctx=context_module::instance($cm->id);
$backupdir=$CFG->dataroot.'/web3talents-backups/guides-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
if(!mkdir($backupdir,0700,true)){cli_error('Backup directory failed');}
file_put_contents($backupdir.'/before.json',json_encode(['workflow'=>$page,'sections'=>$DB->get_records('course_sections',['course'=>2]),'sessions'=>$DB->get_records('local_w3t_session',['courseid'=>2])],JSON_PRETTY_PRINT));chmod($backupdir.'/before.json',0600);
$old=$fs->get_file($pctx->id,'mod_page','content',0,'/',$filename);
if($old){$old->copy_content_to($backupdir.'/previous-participant-guide.pdf');chmod($backupdir.'/previous-participant-guide.pdf',0600);}
$tx=$DB->start_delegated_transaction();
if($old && $old->get_contenthash()!==sha1_file($options['participant'])){$old->delete();$old=null;}
if(!$old){$fs->create_file_from_pathname(['contextid'=>$pctx->id,'component'=>'mod_page','filearea'=>'content','itemid'=>0,'filepath'=>'/','filename'=>$filename,'mimetype'=>'application/pdf','userid'=>$USER->id],$options['participant']);}
$DB->update_record('page',(object)['id'=>$page->id,'content'=>$content,'contentformat'=>FORMAT_HTML,'revision'=>(int)$page->revision+1,'timemodified'=>time()]);
$mcm=$DB->get_record('course_modules',['course'=>2,'idnumber'=>'w3t-mentor-guide']);
if(!$mcm){
 $added=add_moduleinfo((object)['modulename'=>'page','module'=>$DB->get_field('modules','id',['name'=>'page'],MUST_EXIST),'section'=>$section->section,'name'=>'Mentor Guide and Session Workflow','cmidnumber'=>'w3t-mentor-guide','visible'=>1,'visibleoncoursepage'=>1,'availability'=>$restriction,'completion'=>0,'groupmode'=>0,'groupingid'=>0,'intro'=>'Read the mentor guide, scoring rubric and session workflow.','introformat'=>FORMAT_HTML,'content'=>$mentorcontent,'contentformat'=>FORMAT_HTML,'display'=>0,'displayoptions'=>serialize(['printintro'=>0,'printlastmodified'=>0])],$course);
 $mcm=$DB->get_record('course_modules',['id'=>$added->coursemodule],'*',MUST_EXIST);
}else{
 if($mcm->section!=$section->id || $mcm->availability!==$restriction){throw new RuntimeException('Unexpected existing guide restriction');}
 $previous=$DB->get_record('page',['id'=>$mcm->instance],'*',MUST_EXIST);file_put_contents($backupdir.'/previous-mentor-page.json',json_encode($previous));chmod($backupdir.'/previous-mentor-page.json',0600);
 $DB->update_record('page',(object)['id'=>$mcm->instance,'content'=>$mentorcontent,'contentformat'=>FORMAT_HTML,'revision'=>(int)$previous->revision+1,'timemodified'=>time()]);
}
$mctx=context_module::instance($mcm->id);$mfile=$fs->get_file($mctx->id,'mod_page','content',0,'/',$mentorfilename);
if($mfile && $mfile->get_contenthash()!==sha1_file($options['mentor'])){$mfile->copy_content_to($backupdir.'/previous-mentor-guide.pdf');chmod($backupdir.'/previous-mentor-guide.pdf',0600);$mfile->delete();$mfile=null;}
if(!$mfile){$fs->create_file_from_pathname(['contextid'=>$mctx->id,'component'=>'mod_page','filearea'=>'content','itemid'=>0,'filepath'=>'/','filename'=>$mentorfilename,'mimetype'=>'application/pdf','userid'=>$USER->id],$options['mentor']);}
$first=(int)explode(',',$section->sequence)[0];if($first && $first!=$mcm->id){\core_courseformat\formatactions::cm($course)->move_before($mcm->id,$first);}
$DB->set_field('page','displayoptions',serialize(['printintro'=>0,'printlastmodified'=>0]),['id'=>$mcm->instance]);
foreach($DB->get_records('local_w3t_session',['courseid'=>2]) as $session){
 if(str_contains($session->notes,'0 to 7')){$DB->update_record('local_w3t_session',(object)['id'=>$session->id,'notes'=>str_replace('0 to 7','0 to 6 (half-point scores allowed; follow the Mentor Guide rubric)',$session->notes),'timemodified'=>time()]);}
}
$tx->allow_commit();rebuild_course_cache(2,true);
echo json_encode(['participant_page'=>$CFG->wwwroot.'/mod/page/view.php?id='.$cm->id,'mentor_page'=>$CFG->wwwroot.'/mod/page/view.php?id='.$mcm->id,'backup'=>$backupdir,'emails'=>0],JSON_PRETTY_PRINT).PHP_EOL;
