<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_web3talents\local;

/**
 * One date format for dates shown to people: "2 December 2026" and "2 December 2026, 18:00".
 *
 * The public site uses the same day-month-year order. Machine values such as form
 * inputs, file names and log notes keep ISO dates and do not use this class.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class display_date {
    /**
     * Date only, for example "2 December 2026".
     *
     * @param int $timestamp Unix timestamp.
     * @return string
     */
    public static function date(int $timestamp): string {
        return userdate($timestamp, get_string('strftimedate', 'langconfig'));
    }

    /**
     * Date and 24-hour time in the user's timezone, for example "2 December 2026, 18:00".
     *
     * @param int $timestamp Unix timestamp.
     * @return string
     */
    public static function datetime(int $timestamp): string {
        return userdate($timestamp, get_string('strftimedatetime_w3t', 'local_web3talents'));
    }
}
