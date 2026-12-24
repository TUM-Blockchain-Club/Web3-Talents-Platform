<?php
// This file is part of Moodle - http://moodle.org/

namespace theme_web3talents;

defined('MOODLE_INTERNAL') || die();

/**
 * New Year decorations: falling snow, a garland under the top bar and a hat on the logo.
 *
 * They switch themselves on and off by date, so nothing has to be deployed after the holidays.
 * To end them early, remove the callback from db/hooks.php.
 *
 * @package    theme_web3talents
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class festive {
    /** First day with decorations, as month and day. */
    private const FIRST_DAY = '1201';

    /** Last day with decorations, as month and day. */
    private const LAST_DAY = '0114';

    /** Layouts that have to stay plain. */
    private const PLAIN_LAYOUTS = ['embedded', 'maintenance', 'popup', 'print', 'redirect', 'secure'];

    /**
     * Whether a moment falls into the season, which runs across the turn of the year.
     *
     * @param int $time Unix timestamp.
     * @return bool
     */
    public static function in_season(int $time): bool {
        $day = date('md', $time);
        return $day >= self::FIRST_DAY || $day <= self::LAST_DAY;
    }

    /**
     * Decorates the current page. The styles hang off the body class set here.
     *
     * @param \core\hook\output\before_http_headers $hook
     */
    public static function decorate(\core\hook\output\before_http_headers $hook): void {
        global $PAGE;

        if (!self::in_season(time()) || $PAGE->theme->name !== 'web3talents') {
            return;
        }
        // Nothing should move next to a running quiz attempt.
        if (in_array($PAGE->pagelayout, self::PLAIN_LAYOUTS, true) || $PAGE->pagetype === 'mod-quiz-attempt') {
            return;
        }
        $PAGE->add_body_class('w3t-festive');
        $PAGE->requires->js(new \moodle_url('/theme/web3talents/javascript/festive.js'));
    }
}
