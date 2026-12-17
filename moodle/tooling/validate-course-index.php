<?php
namespace core\hook\output { class before_http_headers {} }
namespace {
define('MOODLE_INTERNAL', true);
require(__DIR__ . '/../plugins/local_web3talents/classes/course_hooks.php');
$CFG = (object)['dirroot'=>__DIR__ . '/fixtures/dashboard'];
$SESSION = new stdClass();
$PAGE = new class {
    public $pagetype = 'course-view-topics';
    public $course;
    public $editing = false;
    public function user_is_editing() { return $this->editing; }
};
$PAGE->course = (object)['id'=>2];
$loggedin = true; $guest = false; $access = true;
$configuredcourse = (object)['id'=>2, 'fullname'=>'Blockchain Fundamentals 1', 'marker'=>2];
function isloggedin() { global $loggedin; return $loggedin; }
function isguestuser() { global $guest; return $guest; }
function can_access_course($course) { global $access; return $access; }
function local_web3talents_get_configured_course() { global $configuredcourse; return $configuredcourse; }
class course_modinfo {
    public $cms = [];
    public function get_section_info_all() { return [(object)['id'=>1, 'section'=>0], (object)['id'=>13, 'section'=>1],
        (object)['id'=>21, 'section'=>2], (object)['id'=>34, 'section'=>3], (object)['id'=>55, 'section'=>4]]; }
    public function get_cms() { return $this->cms; }
}
$modinfo = new course_modinfo();
function get_fast_modinfo($course) { global $modinfo; return $modinfo; }
$writes = [];
function course_get_format($course) { return new class {
    public function set_sections_preference($key, $value) { global $writes; $writes[] = [$key, $value]; }
}; }
function check($condition, $label) { if (!$condition) throw new RuntimeException($label); echo "PASS $label\n"; }
$hook = new \core\hook\output\before_http_headers();
\local_web3talents\course_hooks::initialise_index($hook);
check($writes === [['indexcollapsed', [1,13,21,34,55]], ['contentcollapsed', [13,34,55]]],
    'Index fully collapsed; only the general section and the highlighted topic stay open');
\local_web3talents\course_hooks::initialise_index($hook);
check(count($writes) === 2, 'Does not override choices on later navigation');
foreach (['editing','guest','loggedout','othercourse','otherpage','denied'] as $case) {
    $SESSION = new stdClass();
    $PAGE->editing = $case === 'editing'; $guest = $case === 'guest';
    $loggedin = $case !== 'loggedout'; $access = $case !== 'denied';
    $PAGE->course->id = $case === 'othercourse' ? 9 : 2;
    $PAGE->pagetype = $case === 'otherpage' ? 'mod-resource-view' : 'course-view-topics';
    \local_web3talents\course_hooks::initialise_index($hook);
    check(count($writes) === 2, $case . ' does not alter preferences');
}
$SESSION = new stdClass(); $writes = [];
$PAGE->editing = false; $guest = false; $loggedin = true; $access = true;
$PAGE->course->id = 2; $PAGE->pagetype = 'course-view-topics';
$configuredcourse->marker = 0;
\local_web3talents\course_hooks::initialise_index($hook);
check($writes[1] === ['contentcollapsed', [21,34,55]], 'Without a highlighted topic, the first topic stays open');

$SESSION = new stdClass(); $writes = [];
$configuredcourse->marker = 2;
$modinfo->cms = [(object)['idnumber'=>'w3t_choose_weekly_topic', 'sectionnum'=>4], (object)['idnumber'=>'', 'sectionnum'=>3]];
\local_web3talents\course_hooks::initialise_index($hook);
check($writes[1] === ['contentcollapsed', [13,34]], 'The section with "Choose weekly topic" stays open for students');

}
