<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_web3talents\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\provider as metadata_provider;

/**
 * Privacy metadata provider for local_web3talents.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements metadata_provider {
    /**
     * Describes metadata stored by the plugin scaffold.
     *
     * @param collection $collection Metadata collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_w3t_zatt', array_fill_keys([
            'displayname', 'email', 'intervals', 'userid', 'decision', 'reviewedby', 'timemodified', 'identityhash',
        ], 'privacy:metadata:zoomfield'), 'privacy:metadata:zoomattendance');
        $collection->add_external_location_link('zoom', [], 'privacy:metadata:zoomattendance');
        $collection->add_user_preference('local_web3talents_zoom_lastlaunch', 'privacy:metadata:zoom_lastlaunch');
        $collection->add_database_table('local_web3talents_log', [
            'userid' => 'privacy:metadata:local_web3talents_log:userid',
            'courseid' => 'privacy:metadata:local_web3talents_log:courseid',
            'eventtype' => 'privacy:metadata:local_web3talents_log:eventtype',
            'metadata' => 'privacy:metadata:local_web3talents_log:metadata',
            'timecreated' => 'privacy:metadata:local_web3talents_log:timecreated',
        ], 'privacy:metadata:local_web3talents_log');

        $collection->add_database_table('local_web3talents_app', [
            'firstname' => 'privacy:metadata:local_web3talents_app:firstname',
            'lastname' => 'privacy:metadata:local_web3talents_app:lastname',
            'email' => 'privacy:metadata:local_web3talents_app:email',
            'cohortid' => 'privacy:metadata:local_web3talents_app:cohortid',
            'status' => 'privacy:metadata:local_web3talents_app:status',
            'notes' => 'privacy:metadata:local_web3talents_app:notes',
            'responses' => 'privacy:metadata:applicationresponses',
            'submissionid' => 'privacy:metadata:submissionid',
            'userid' => 'privacy:metadata:local_web3talents_app:userid',
        ], 'privacy:metadata:local_web3talents_app');

        $collection->add_database_table('local_w3t_app_review', [
            'applicantid' => 'privacy:metadata:reviewapplicant',
            'reviewerid' => 'privacy:metadata:reviewer',
            'decision' => 'privacy:metadata:reviewdecision',
            'timemodified' => 'privacy:metadata:reviewtime',
        ], 'privacy:metadata:applicationreviews');
        $collection->add_database_table('local_w3t_app_comment', [
            'applicantid' => 'privacy:metadata:reviewapplicant',
            'reviewerid' => 'privacy:metadata:reviewer',
            'action' => 'privacy:metadata:reviewdecision',
            'body' => 'privacy:metadata:reviewcomment',
            'timecreated' => 'privacy:metadata:reviewtime',
        ], 'privacy:metadata:applicationreviews');

        $collection->add_database_table('local_web3talents_agree', [
            'userid' => 'privacy:metadata:local_web3talents_agree:userid',
            'policyversion' => 'privacy:metadata:local_web3talents_agree:policyversion',
            'agreedtime' => 'privacy:metadata:local_web3talents_agree:agreedtime',
            'ipaddress' => 'privacy:metadata:local_web3talents_agree:ipaddress',
            'useragent' => 'privacy:metadata:local_web3talents_agree:useragent',
        ], 'privacy:metadata:local_web3talents_agree');

        $collection->add_database_table('local_w3t_pmember', [
            'userid' => 'privacy:metadata:local_w3t_pmember:userid',
            'pgroupid' => 'privacy:metadata:local_w3t_pmember:pgroupid',
        ], 'privacy:metadata:local_w3t_pmember');

        $collection->add_database_table('local_w3t_choice', [
            'selectedby' => 'privacy:metadata:local_w3t_choice:selectedby',
            'pgroupid' => 'privacy:metadata:local_w3t_choice:pgroupid',
            'topicid' => 'privacy:metadata:local_w3t_choice:topicid',
        ], 'privacy:metadata:local_w3t_choice');

        $collection->add_database_table('local_w3t_room_result', [
            'generatedby' => 'privacy:metadata:local_w3t_room_result:generatedby',
            'roundid' => 'privacy:metadata:local_w3t_room_result:roundid',
        ], 'privacy:metadata:local_w3t_room_result');

        $collection->add_database_table('local_w3t_session', [
            'courseid' => 'privacy:metadata:local_w3t_session:courseid',
            'name' => 'privacy:metadata:local_w3t_session:name',
            'sessiondate' => 'privacy:metadata:local_w3t_session:sessiondate',
        ], 'privacy:metadata:local_w3t_session');

        $collection->add_database_table('local_w3t_attendance', [
            'userid' => 'privacy:metadata:local_w3t_attendance:userid',
            'status' => 'privacy:metadata:local_w3t_attendance:status',
            'participation' => 'privacy:metadata:local_w3t_attendance:participation',
            'notes' => 'privacy:metadata:local_w3t_attendance:notes',
            'markedby' => 'privacy:metadata:local_w3t_attendance:markedby',
        ], 'privacy:metadata:local_w3t_attendance');

        $collection->add_database_table('local_w3t_mavail', [
            'userid' => 'privacy:metadata:local_w3t_mavail:userid',
            'availability' => 'privacy:metadata:local_w3t_mavail:availability',
            'notes' => 'privacy:metadata:local_w3t_mavail:notes',
        ], 'privacy:metadata:local_w3t_mavail');

        $collection->add_database_table('local_w3t_room_mentor', [
            'mentorid' => 'privacy:metadata:local_w3t_room_mentor:mentorid',
            'assignedby' => 'privacy:metadata:local_w3t_room_mentor:assignedby',
        ], 'privacy:metadata:local_w3t_room_mentor');

        $collection->add_database_table('local_w3t_room_grade', [
            'userid' => 'privacy:metadata:local_w3t_room_grade:userid',
            'grade' => 'privacy:metadata:local_w3t_room_grade:grade',
            'notes' => 'privacy:metadata:local_w3t_room_grade:notes',
            'gradedby' => 'privacy:metadata:local_w3t_room_grade:gradedby',
        ], 'privacy:metadata:local_w3t_room_grade');

        $collection->add_database_table('local_w3t_speaker_rating', [
            'userid' => 'privacy:metadata:local_w3t_speaker_rating:userid',
            'rating' => 'privacy:metadata:local_w3t_speaker_rating:rating',
            'comment' => 'privacy:metadata:local_w3t_speaker_rating:comment',
            'timemodified' => 'privacy:metadata:local_w3t_speaker_rating:timemodified',
        ], 'privacy:metadata:local_w3t_speaker_rating');

        return $collection;
    }
}
