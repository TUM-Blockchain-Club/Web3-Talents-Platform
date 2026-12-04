<?php
namespace local_web3talents\form;
defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/formslib.php');

class direct_participant_form extends \moodleform {
    public function definition() {
        $mform = $this->_form;
        $courses = \local_web3talents\local\direct_participant_service::available_courses();
        $mform->addElement('select', 'courseid', get_string('course'), [0 => get_string('direct_select_course', 'local_web3talents')] + $courses);
        $mform->setType('courseid', PARAM_INT);
        $mform->addRule('courseid', null, 'required');
        $mform->addHelpButton('courseid', 'direct_course', 'local_web3talents');
        $default = \local_web3talents\local\participation_service::get_configured_course();
        if (isset($courses[$default->id])) { $mform->setDefault('courseid', $default->id); }
        foreach (['firstname', 'lastname', 'email'] as $field) {
            $mform->addElement('text', $field, get_string($field), ['maxlength' => 100]);
            $mform->setType($field, $field === 'email' ? PARAM_RAW_TRIMMED : PARAM_NOTAGS);
            $mform->addRule($field, null, 'required');
        }
        $mform->addRule('email', get_string('invalidemail'), 'email');
        $this->add_action_buttons(true, get_string('direct_preview', 'local_web3talents'));
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data['courseid']) || !isset(\local_web3talents\local\direct_participant_service::available_courses()[$data['courseid']])) {
            $errors['courseid'] = get_string('direct_select_course', 'local_web3talents');
        }
        return $errors;
    }
}
