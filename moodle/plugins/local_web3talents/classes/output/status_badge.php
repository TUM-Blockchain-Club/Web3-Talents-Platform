<?php
namespace local_web3talents\output;

defined('MOODLE_INTERNAL') || die();

/**
 * One look for every workflow status on the platform: a coloured badge that always carries a word.
 *
 * Tones match the admin checklist statuses, so the same state reads the same everywhere. The
 * colours come from the theme's status tokens through Bootstrap's text-bg-* classes.
 */
final class status_badge {
    /** Finished. */
    public const TONE_DONE = 'done';
    /** Running now, nothing to do yet. */
    public const TONE_ACTIVE = 'active';
    /** Waiting for someone to act. */
    public const TONE_TODO = 'todo';
    /** Not reached yet, or no longer relevant. */
    public const TONE_IDLE = 'idle';
    /** Something went wrong or was refused. */
    public const TONE_PROBLEM = 'problem';

    /** Bootstrap classes per tone. */
    private const CLASSES = [
        self::TONE_DONE => 'text-bg-success',
        self::TONE_ACTIVE => 'text-bg-primary',
        self::TONE_TODO => 'text-bg-warning',
        self::TONE_IDLE => 'text-bg-light border',
        self::TONE_PROBLEM => 'text-bg-danger',
    ];

    /** Applicant workflow statuses. */
    private const APPLICANT_TONES = [
        'pending' => self::TONE_TODO,
        'discussion' => self::TONE_TODO,
        'rejected' => self::TONE_PROBLEM,
        'accepted' => self::TONE_ACTIVE,
        'accountcreated' => self::TONE_ACTIVE,
        'accountactivated' => self::TONE_DONE,
        'deferred' => self::TONE_IDLE,
        'removed' => self::TONE_IDLE,
    ];

    /** Topic poll round statuses. */
    private const ROUND_TONES = [
        'draft' => self::TONE_IDLE,
        'open' => self::TONE_ACTIVE,
        'finalized' => self::TONE_DONE,
        'cancelled' => self::TONE_IDLE,
    ];

    /** Participant account setup statuses. */
    private const SETUP_TONES = [
        'activated' => self::TONE_DONE,
        'pending' => self::TONE_TODO,
        'removed' => self::TONE_IDLE,
    ];

    /**
     * Render a badge. The label is escaped here, so pass plain text.
     *
     * @param string $label The word shown in the badge.
     * @param string $tone One of the TONE_* constants; unknown tones fall back to idle.
     * @return string HTML.
     */
    public static function render(string $label, string $tone): string {
        $classes = self::CLASSES[$tone] ?? self::CLASSES[self::TONE_IDLE];
        return '<span class="badge w3t-status ' . $classes . '" data-tone="' . s($tone) . '">' . s($label) . '</span>';
    }

    /** Tone for an applicant status. */
    public static function applicant_tone(string $status): string {
        return self::APPLICANT_TONES[$status] ?? self::TONE_IDLE;
    }

    /** Tone for a topic round status. */
    public static function round_tone(string $status): string {
        return self::ROUND_TONES[$status] ?? self::TONE_IDLE;
    }

    /** Tone for a participant setup status. */
    public static function setup_tone(string $status): string {
        return self::SETUP_TONES[$status] ?? self::TONE_IDLE;
    }
}
