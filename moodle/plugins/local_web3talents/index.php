<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Web3 Talents admin landing page.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/local/web3talents/lib.php');

admin_externalpage_setup('local_web3talents');

$context = context_system::instance();
require_capability('local/web3talents:manage', local_web3talents_admin_context());

$PAGE->set_url(new moodle_url('/local/web3talents/index.php'));
$PAGE->set_context($context);
$PAGE->set_title(get_string('admin_dashboard', 'local_web3talents'));
$PAGE->set_heading(get_string('admin_dashboard', 'local_web3talents'));

// Keep this task-focused dashboard uncluttered. Only trim the secondary view:
// the underlying administration tree and its permission checks remain intact.
$secondarynav = $PAGE->secondarynav;
if ($secondarynav->get('modules')) {
    foreach (iterator_to_array($secondarynav->children) as $node) {
        if ($node->key !== 'modules') {
            $secondarynav->children->remove($node->key, $node->type);
        }
    }
}

$dashboard = new \local_web3talents\output\dashboard();

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_web3talents/dashboard', $dashboard->export_for_template($OUTPUT));
echo $OUTPUT->footer();
