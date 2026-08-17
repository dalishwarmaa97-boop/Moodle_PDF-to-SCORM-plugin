<?php
// This file is part of Moodle - http://moodle.org/

namespace local_pdf2scorm\privacy;

defined('MOODLE_INTERNAL') || die();

/**
 * Privacy provider for local_pdf2scorm.
 */
class provider implements \core_privacy\local\metadata\null_provider {
    /**
     * Return the language string explaining why no personal data is stored.
     *
     * @return string
     */
    public static function get_reason(): string {
        return 'privacy:metadata';
    }
}
