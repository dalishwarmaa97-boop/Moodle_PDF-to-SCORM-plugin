<?php
// This file is part of Moodle - http://moodle.org/

require_once(__DIR__ . '/../../config.php');

use local_pdf2scorm\form\converter_form;
use local_pdf2scorm\local\scorm_builder;

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_login($course);

$context = context_course::instance($courseid);
require_capability('local/pdf2scorm:convert', $context);

$url = new moodle_url('/local/pdf2scorm/index.php', ['id' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_course($course);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('pagetitle', 'local_pdf2scorm'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(get_string('pagetitle', 'local_pdf2scorm'), $url);

$maxbytes = get_max_upload_file_size($CFG->maxbytes, $course->maxbytes ?? 0);
$form = new converter_form($url, ['maxbytes' => $maxbytes]);

if ($data = $form->get_data()) {
    require_sesskey();

    $workdir = $CFG->tempdir . '/local_pdf2scorm/' . bin2hex(random_bytes(8));
    if (!make_writable_directory($workdir, true)) {
        throw new moodle_exception('generationfailed', 'local_pdf2scorm', '', 'Could not create temporary directory.');
    }

    $pdfpath = $workdir . '/course.pdf';
    $zippath = $workdir . '/package.zip';

    try {
        if (!$form->save_file('pdf', $pdfpath, true)) {
            throw new moodle_exception('invalidpdf', 'local_pdf2scorm');
        }

        $fh = fopen($pdfpath, 'rb');
        $magic = $fh ? fread($fh, 5) : '';
        if ($fh) {
            fclose($fh);
        }
        if ($magic !== '%PDF-') {
            throw new moodle_exception('invalidpdf', 'local_pdf2scorm');
        }

        $config = [
            'title' => trim((string)$data->title),
            'version' => $data->scormversion === '2004' ? '2004' : '1.2',
            'minminutes' => max(0, (int)$data->minminutes),
            'rule' => $data->completionrule === 'lastpage_time' ? 'lastpage_time' : 'lastpage',
            'requireall' => !empty($data->requireall),
        ];

        scorm_builder::build($pdfpath, $config, $zippath);

        $filenamebase = clean_filename($config['title']);
        if ($filenamebase === '') {
            $filenamebase = 'PDF_Course';
        }
        $versionlabel = $config['version'] === '2004' ? 'SCORM2004' : 'SCORM12';
        $downloadname = $filenamebase . '_' . $versionlabel . '.zip';

        register_shutdown_function(static function() use ($workdir): void {
            if (is_dir($workdir)) {
                remove_dir($workdir);
            }
        });
        send_temp_file($zippath, $downloadname);
    } catch (Throwable $e) {
        remove_dir($workdir);
        throw $e;
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pagetitle', 'local_pdf2scorm'));

echo html_writer::div(get_string('intro', 'local_pdf2scorm'), 'alert alert-info');

$form->display();

echo $OUTPUT->footer();
