<?php
// This file is part of Moodle - http://moodle.org/

namespace local_pdf2scorm\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * PDF to SCORM conversion form.
 */
class converter_form extends \moodleform {
    /**
     * Define the form.
     *
     * @return void
     */
    public function definition(): void {
        $mform = $this->_form;
        $maxbytes = $this->_customdata['maxbytes'] ?? 0;

        $mform->addElement('text', 'title', get_string('coursetitle', 'local_pdf2scorm'), ['size' => 60]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');

        $mform->addElement('filepicker', 'pdf', get_string('pdf', 'local_pdf2scorm'), null, [
            'maxbytes' => $maxbytes,
            'accepted_types' => ['.pdf'],
        ]);
        $mform->addRule('pdf', null, 'required', null, 'client');

        $mform->addElement('select', 'scormversion', get_string('scormversion', 'local_pdf2scorm'), [
            '1.2' => get_string('scorm12', 'local_pdf2scorm'),
            '2004' => get_string('scorm2004', 'local_pdf2scorm'),
        ]);
        $mform->setDefault('scormversion', '1.2');

        $mform->addElement('select', 'completionrule', get_string('completionrule', 'local_pdf2scorm'), [
            'lastpage' => get_string('rulelastpage', 'local_pdf2scorm'),
            'lastpage_time' => get_string('rulelastpagetime', 'local_pdf2scorm'),
        ]);
        $mform->setDefault('completionrule', 'lastpage');

        $mform->addElement('text', 'minminutes', get_string('minminutes', 'local_pdf2scorm'), ['size' => 8]);
        $mform->setType('minminutes', PARAM_INT);
        $mform->setDefault('minminutes', 0);
        $mform->hideIf('minminutes', 'completionrule', 'neq', 'lastpage_time');

        $mform->addElement('advcheckbox', 'requireall', get_string('requireall', 'local_pdf2scorm'));
        $mform->setDefault('requireall', 1);
        $mform->addHelpButton('requireall', 'requireall', 'local_pdf2scorm');

        $this->add_action_buttons(false, get_string('generate', 'local_pdf2scorm'));
    }

    /**
     * Validate submitted data.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        if (trim((string)($data['title'] ?? '')) === '') {
            $errors['title'] = get_string('invalidtitle', 'local_pdf2scorm');
        }

        if (($data['completionrule'] ?? '') === 'lastpage_time' && (int)($data['minminutes'] ?? 0) < 1) {
            $errors['minminutes'] = get_string('required');
        }

        return $errors;
    }
}
