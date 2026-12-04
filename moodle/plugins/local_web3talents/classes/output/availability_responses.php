<?php
namespace local_web3talents\output;

defined('MOODLE_INTERNAL') || die();

use local_web3talents\local\participation_service as participation;

/** Group recorded responses in the requested order; never invent answers for silent mentors. */
final class availability_responses {
    public static function render(array $mentors, array $availability): string {
        $groups = [participation::AVAILABILITY_AVAILABLE => [], participation::AVAILABILITY_UNAVAILABLE => [],
            participation::AVAILABILITY_TENTATIVE => []];
        foreach ($mentors as $mentor) {
            $record = $availability[(int)$mentor->id] ?? null;
            if ($record && array_key_exists($record->availability, $groups)) {
                $groups[$record->availability][] = fullname($mentor);
            }
        }
        $labels = participation::availability_statuses();
        $html = '';
        foreach ($groups as $status => $names) {
            if (!$names) { continue; }
            natcasesort($names);
            $html .= \html_writer::div(\html_writer::tag('strong', s($labels[$status]) . ' (' . count($names) . '): ')
                . s(implode(', ', $names)), 'mb-2');
        }
        return $html ?: get_string('none');
    }
}
