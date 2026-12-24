<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Web3 Talents theme hook callbacks.
 *
 * @package    theme_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => \core\hook\output\before_http_headers::class,
        'callback' => [\theme_web3talents\festive::class, 'decorate'],
    ],
];
