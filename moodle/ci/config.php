<?php
// Synthetic CI configuration. Never use for a real deployment.
unset($CFG);
global $CFG;
$CFG = new stdClass();
$CFG->dbtype = 'pgsql';
$CFG->dblibrary = 'native';
$CFG->dbhost = 'db';
$CFG->dbname = 'reviewtest';
$CFG->dbuser = 'reviewtest';
$CFG->dbpass = 'ci-fixture-only';
$CFG->prefix = 'mdl_';
$CFG->dboptions = ['dbpersist' => false, 'dbport' => 5432, 'dbsocket' => false];
$CFG->wwwroot = 'http://localhost';
$CFG->dataroot = '/var/moodledata';
$CFG->dirroot = '/var/www/html/public';
$CFG->admin = 'admin';
$CFG->directorypermissions = 02777;
$CFG->noemailever = true;
$CFG->nosmsever = true;
$CFG->debug = 0;
$CFG->debugdisplay = false;
require_once($CFG->dirroot . '/lib/setup.php');
