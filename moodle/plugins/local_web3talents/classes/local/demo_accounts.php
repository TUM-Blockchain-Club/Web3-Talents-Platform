<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace local_web3talents\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Shared demo student accounts, listed by email in the "Demo accounts" setting.
 *
 * They keep their student access, so the team can look at the platform as a participant,
 * but they are not part of the cohort: attendance, grades, ratings and counts leave them out.
 *
 * @package    local_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class demo_accounts {
    /** Setting with the demo account emails; empty by default. */
    public const SETTING = 'demo_accounts';

    /**
     * Split the setting into lowercase emails. New lines, spaces, commas and semicolons all separate.
     *
     * @param string $value Setting value.
     * @return string[]
     */
    public static function parse(string $value): array {
        return array_values(array_unique(preg_split('/[\s,;]+/', strtolower($value), -1, PREG_SPLIT_NO_EMPTY)));
    }

    /**
     * Remove demo accounts from a list of users, keeping its keys and order.
     *
     * @param array $users Users with an email field.
     * @param string[] $emails Lowercase demo emails.
     * @return array
     */
    public static function without(array $users, array $emails): array {
        if (!$emails) {
            return $users;
        }
        return array_filter($users, static fn($user): bool => !in_array(strtolower(trim($user->email)), $emails, true));
    }

    /**
     * Configured demo account emails.
     *
     * @return string[]
     */
    public static function emails(): array {
        return self::parse((string)get_config('local_web3talents', self::SETTING));
    }

    /**
     * User ids of the configured demo accounts.
     *
     * @return int[]
     */
    public static function user_ids(): array {
        global $DB;

        $emails = self::emails();
        if (!$emails) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($emails, SQL_PARAMS_NAMED, 'demoemail');
        return array_map('intval', $DB->get_fieldset_select('user', 'id', "deleted = 0 AND LOWER(email) $insql", $params));
    }
}
