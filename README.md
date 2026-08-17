# ModernLMS PDF to SCORM for Moodle

Moodle local plugin which converts a PDF into a downloadable SCORM package from inside a course.

## Compatibility

- Minimum Moodle: **4.5** (`2024100700`)
- Designed with Moodle core APIs available in Moodle 4.5 and later.
- PHP requirement follows the Moodle version being used.
- No external service, Python, Node.js, or command-line PDF utility is required.

The plugin intentionally sets only `$plugin->requires` and does not impose a maximum Moodle branch. This means newer Moodle versions are not artificially blocked, although each future major Moodle release should still be regression-tested before production deployment.

## Features

- Course-level **PDF to SCORM** tool
- Moodle standard file picker and permissions
- SCORM 1.2
- SCORM 2004 4th Edition output
- PDF page-count detection
- Previous / Next navigation
- Page buttons and controlled page scrolling
- Visited-page tracking
- Progress percentage
- Resume/bookmark using SCORM location and suspend data
- Active reading-time tracking
- Pauses active-time counting when the browser tab is hidden/unfocused
- Optional minimum reading time
- Optional requirement to visit every page
- Completion reporting and score 100
- Separate editable learner UI files

## Installation

1. Upload the plugin ZIP through:
   **Site administration → Plugins → Install plugins**
2. Complete the Moodle upgrade process.
3. Open a course as a Manager or Editing teacher.
4. Open the course settings/more navigation and select **PDF to SCORM**.
5. Upload a PDF and configure the package.
6. Click **Generate SCORM ZIP**.
7. Add a normal Moodle **SCORM package** activity and upload the generated ZIP.

Manual installation path:

```text
local/pdf2scorm
```

Then visit:

```text
Site administration → Notifications
```

## UI customisation

The generated SCORM UI is deliberately separated from the PHP code:

```text
local/pdf2scorm/scorm/viewer.html
local/pdf2scorm/scorm/style.css
local/pdf2scorm/scorm/script.js
```

- `viewer.html`: learner-facing layout
- `style.css`: colours, sizing, navigation panel, buttons, branding
- `script.js`: SCORM API, progress, page navigation, completion and timing

After editing these files, newly generated SCORM ZIPs will automatically use the updated UI.

## Permissions

Capability:

```text
local/pdf2scorm:convert
```

Allowed by default for:

- Manager
- Editing teacher

## Important notes

### SCORM version

SCORM 1.2 is the recommended default for Moodle deployments. SCORM 2004 output is available for LMS interoperability/testing requirements.

### PDF page count

The plugin does not require a server-side PDF library. It detects the PDF page-tree `/Count` value and falls back to counting `/Type /Page` objects. This works for normal PDFs, but highly unusual/encrypted PDFs may report an inaccurate page count.

### PDF protection

The source PDF is packaged inside the SCORM ZIP. The learner UI hides direct PDF controls, but a technically capable administrator/user with access to the package may still extract the original PDF from the ZIP.

## Upgrade ideas

Potential next features:

- One-click **Create SCORM activity** directly in the selected Moodle course
- PDF.js bundled viewer for identical rendering across browsers
- Per-page minimum reading time
- Disable forward navigation until a page has been viewed for N seconds
- Course-specific branding presets
- SCORM package history
- Admin settings for default completion rules


## 1.0.1

- Fixed Moodle 4.5+ form error caused by referencing `FILE_INTERNAL` before the repository library defines it.
- The PDF filepicker now uses Moodle's native default internal-file return type.
