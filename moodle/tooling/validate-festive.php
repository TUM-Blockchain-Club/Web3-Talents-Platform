<?php
// Checks when and where the New Year decorations appear. Needs no Moodle installation.
namespace core\hook\output { class before_http_headers {} }
namespace {
define('MOODLE_INTERNAL', true);
require(__DIR__ . '/../themes/web3talents/classes/festive.php');

use theme_web3talents\festive;

function check($condition, $label) { if (!$condition) throw new RuntimeException($label); echo "PASS $label\n"; }

foreach (['2026-11-30' => false, '2026-12-01' => true, '2026-12-31' => true, '2027-01-01' => true,
        '2027-01-14' => true, '2027-01-15' => false, '2027-07-01' => false] as $date => $expected) {
    check(festive::in_season(strtotime($date . ' 12:00')) === $expected,
        $date . ($expected ? ' is decorated' : ' is plain'));
}

class moodle_url { public function __construct(public string $path) {} }
function decorated(string $layout, string $pagetype, string $theme): bool {
    global $PAGE;
    $PAGE = new class {
        public $theme, $pagelayout, $pagetype, $requires;
        public $classes = [];
        public function add_body_class($class) { $this->classes[] = $class; }
    };
    $PAGE->theme = (object)['name' => $theme];
    $PAGE->pagelayout = $layout;
    $PAGE->pagetype = $pagetype;
    $PAGE->requires = new class { public $js = []; public function js($url) { $this->js[] = $url->path; } };
    festive::decorate(new \core\hook\output\before_http_headers());
    check(count($PAGE->classes) === count($PAGE->requires->js), "Class and script go together on $pagetype");
    return $PAGE->classes === ['w3t-festive'];
}
$season = festive::in_season(time());
check(decorated('course', 'course-view-topics', 'web3talents') === $season, 'Course page follows the season');
check(decorated('login', 'login-index', 'web3talents') === $season, 'Login page follows the season');
check(!decorated('incourse', 'mod-quiz-attempt', 'web3talents'), 'Running quiz attempts stay plain');
check(!decorated('secure', 'mod-quiz-view', 'web3talents'), 'Secure layout stays plain');
check(!decorated('course', 'course-view-topics', 'boost'), 'Other themes stay plain');
}
