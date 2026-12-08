<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('CI fixture only');
}
require_once($CFG->dirroot . '/course/lib.php');
\core\session\manager::set_user(get_admin());
$shortname = 'ci-fundamentals';
if (!$DB->record_exists('course', ['shortname' => $shortname])) {
    create_course((object)['fullname' => 'CI Fundamentals', 'shortname' => $shortname,
        'category' => $DB->get_field_sql('SELECT MIN(id) FROM {course_categories}')]);
}
set_config('fundamentals_course_shortname', $shortname, 'local_web3talents');
echo "Synthetic course ready; mail disabled.\n";
