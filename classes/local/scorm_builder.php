<?php
// This file is part of Moodle - http://moodle.org/

namespace local_pdf2scorm\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Build a PDF-based SCORM package.
 */
class scorm_builder {
    /** @var string */
    private const BUILDER_VERSION = '1.0.0';

    /**
     * Build a SCORM ZIP file.
     *
     * @param string $pdfpath Source PDF path.
     * @param array $config Configuration.
     * @param string $outputpath Destination ZIP path.
     * @return int Detected page count.
     */
    public static function build(string $pdfpath, array $config, string $outputpath): int {
        global $CFG;

        $pages = self::detect_page_count($pdfpath);
        $config['pages'] = $pages;

        $manifest = self::manifest($config);
        $viewer = self::viewer_html($config);
        $readme = self::package_readme($config);

        $files = [
            'imsmanifest.xml' => [$manifest],
            'index.html' => [$viewer],
            'style.css' => $CFG->dirroot . '/local/pdf2scorm/scorm/style.css',
            'script.js' => $CFG->dirroot . '/local/pdf2scorm/scorm/script.js',
            'course.pdf' => $pdfpath,
            'README.txt' => [$readme],
        ];

        $packer = get_file_packer('application/zip');
        $result = $packer->archive_to_pathname($files, $outputpath, false);
        if (!$result || !is_readable($outputpath)) {
            throw new \moodle_exception('generationfailed', 'local_pdf2scorm', '', 'Could not create ZIP archive.');
        }

        return $pages;
    }

    /**
     * Detect PDF page count without requiring external binaries.
     *
     * Uses the PDF page-tree /Count value when available, with /Type /Page
     * objects as a fallback. This works for most conventional PDFs.
     *
     * @param string $path
     * @return int
     */
    private static function detect_page_count(string $path): int {
        $handle = @fopen($path, 'rb');
        if (!$handle) {
            return 1;
        }

        $chunksize = 1024 * 1024;
        $carry = '';
        $processed = 0;
        $maxcount = 0;
        $pageoffsets = [];

        while (!feof($handle)) {
            $data = fread($handle, $chunksize);
            if ($data === false || $data === '') {
                break;
            }

            $carrylen = strlen($carry);
            $chunk = $carry . $data;
            $baseoffset = max(0, $processed - $carrylen);

            if (preg_match_all('/\/Count\s+([0-9]{1,6})/', $chunk, $matches)) {
                foreach ($matches[1] as $value) {
                    $count = (int)$value;
                    if ($count > $maxcount && $count < 100000) {
                        $maxcount = $count;
                    }
                }
            }

            if (preg_match_all('/\/Type\s*\/Page\b/', $chunk, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as $match) {
                    $absolute = $baseoffset + (int)$match[1];
                    $pageoffsets[$absolute] = true;
                }
            }

            $processed += strlen($data);
            $carry = substr($chunk, -256);
        }

        fclose($handle);

        if ($maxcount > 0) {
            return $maxcount;
        }

        $fallback = count($pageoffsets);
        return $fallback > 0 ? $fallback : 1;
    }

    /**
     * Generate the SCORM manifest.
     *
     * @param array $config
     * @return string
     */
    private static function manifest(array $config): string {
        $title = htmlspecialchars((string)$config['title'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $id = 'MLMS-' . bin2hex(random_bytes(8));
        $files = '<file href="index.html"/><file href="style.css"/><file href="script.js"/><file href="course.pdf"/>';

        if (($config['version'] ?? '1.2') === '2004') {
            return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<manifest identifier="{$id}" version="1.0"
 xmlns="http://www.imsglobal.org/xsd/imscp_v1p1"
 xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_v1p3"
 xmlns:adlseq="http://www.adlnet.org/xsd/adlseq_v1p3"
 xmlns:adlnav="http://www.adlnet.org/xsd/adlnav_v1p3"
 xmlns:imsss="http://www.imsglobal.org/xsd/imsss"
 xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
 <metadata><schema>ADL SCORM</schema><schemaversion>2004 4th Edition</schemaversion></metadata>
 <organizations default="ORG-1"><organization identifier="ORG-1"><title>{$title}</title><item identifier="ITEM-1" identifierref="RES-1"><title>{$title}</title></item></organization></organizations>
 <resources><resource identifier="RES-1" type="webcontent" adlcp:scormType="sco" href="index.html">{$files}</resource></resources>
</manifest>
XML;
        }

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<manifest identifier="{$id}" version="1"
 xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2"
 xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2"
 xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
 <metadata><schema>ADL SCORM</schema><schemaversion>1.2</schemaversion></metadata>
 <organizations default="ORG-1"><organization identifier="ORG-1"><title>{$title}</title><item identifier="ITEM-1" identifierref="RES-1"><title>{$title}</title></item></organization></organizations>
 <resources><resource identifier="RES-1" type="webcontent" adlcp:scormtype="sco" href="index.html">{$files}</resource></resources>
</manifest>
XML;
    }

    /**
     * Render viewer.html with embedded configuration.
     *
     * @param array $config
     * @return string
     */
    private static function viewer_html(array $config): string {
        global $CFG;

        $templatepath = $CFG->dirroot . '/local/pdf2scorm/scorm/viewer.html';
        $template = file_get_contents($templatepath);
        if ($template === false) {
            throw new \moodle_exception('generationfailed', 'local_pdf2scorm', '', 'Missing viewer.html.');
        }

        $viewerconfig = [
            'title' => (string)$config['title'],
            'version' => (($config['version'] ?? '1.2') === '2004') ? '2004' : '1.2',
            'pages' => max(1, (int)$config['pages']),
            'minSeconds' => max(0, (int)$config['minminutes']) * 60,
            'rule' => (($config['rule'] ?? 'lastpage') === 'lastpage_time') ? 'lastpage_time' : 'lastpage',
            'requireAll' => !empty($config['requireall']),
        ];

        $json = json_encode($viewerconfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if ($json === false) {
            throw new \moodle_exception('generationfailed', 'local_pdf2scorm', '', 'Could not encode viewer configuration.');
        }

        $template = str_replace('{{TITLE_HTML}}', s((string)$config['title']), $template);
        return str_replace('{{CONFIG_JSON}}', $json, $template);
    }

    /**
     * Build a small package metadata file.
     *
     * @param array $config
     * @return string
     */
    private static function package_readme(array $config): string {
        return "ModernLMS PDF to SCORM package\r\n"
            . 'Title: ' . (string)$config['title'] . "\r\n"
            . 'SCORM: ' . (string)$config['version'] . "\r\n"
            . 'Detected pages: ' . (int)$config['pages'] . "\r\n"
            . 'Completion: ' . (string)$config['rule'] . "\r\n"
            . 'Require all pages: ' . (!empty($config['requireall']) ? 'Yes' : 'No') . "\r\n"
            . 'Minimum reading time: ' . (int)$config['minminutes'] . " minutes\r\n"
            . 'Moodle plugin builder version: ' . self::BUILDER_VERSION . "\r\n";
    }
}
