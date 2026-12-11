<?php
/** Force-download the operating guide with the same access check as the dashboard. */
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_web3talents\output\admin_guide;

require_login();
require_capability('local/web3talents:manage', local_web3talents_admin_context());
require_once($CFG->libdir . '/pdflib.php');
require_once($CFG->libdir . '/filelib.php');

$dashboard = new moodle_url('/local/web3talents/index.php');
$bytes = admin_guide::render(new pdf(), $dashboard->out(false));
send_file($bytes, admin_guide::FILENAME, 0, 0, true, true, 'application/pdf');
