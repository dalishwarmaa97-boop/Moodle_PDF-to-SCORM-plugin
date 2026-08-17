<?php
// This file is part of Moodle - http://moodle.org/

defined('MOODLE_INTERNAL') || die();

/**
 * Add PDF to SCORM to the course settings/navigation tree.
 *
 * @param navigation_node $parentnode
 * @param stdClass $course
 * @param context_course $context
 * @return void
 */
function local_pdf2scorm_extend_navigation_course(
    navigation_node $parentnode,
    stdClass $course,
    context_course $context
): void {
    if (!has_capability('local/pdf2scorm:convert', $context)) {
        return;
    }

    $url = new moodle_url('/local/pdf2scorm/index.php', ['id' => $course->id]);
    $parentnode->add(
        get_string('coursemenulink', 'local_pdf2scorm'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'local_pdf2scorm'
    );
}
