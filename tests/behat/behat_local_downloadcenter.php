<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Behat steps for local_downloadcenter.
 *
 * @package    local_downloadcenter
 * @category   test
 * @copyright  2026 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode;
use Behat\Mink\Exception\ExpectationException;

/**
 * Download and ZIP assertions for Download center acceptance tests.
 *
 * @package    local_downloadcenter
 * @category   test
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_downloadcenter extends behat_base {
    /** @var array|null Archive paths and contents of the last download. */
    private ?array $zipfiles = null;

    /** @var string|null Filename of the last download from its Content-Disposition header. */
    private ?string $zipfilename = null;

    /**
     * Resolve a page instance URL for the Download center.
     *
     * Recognised page names: "Download center" with the course shortname as identifier.
     *
     * @param string $type Page type.
     * @param string $identifier Course shortname.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        switch (strtolower($type)) {
            case 'download center':
                $courseid = $this->require_course_id($identifier);
                return new moodle_url('/local/downloadcenter/index.php', ['courseid' => $courseid]);
            default:
                throw new Exception('Unrecognised local_downloadcenter page type "' . $type . '."');
        }
    }

    /**
     * Skip the scenario when a language pack is not installed on the test site.
     *
     * The pack has to be in $CFG->langotherroot of the Behat site, a pack in the normal data root is not seen.
     *
     * @Given the :lang language pack is installed
     * @param string $lang Language code, e.g. de.
     * @throws \Moodle\BehatExtension\Exception\SkippedException
     */
    public function the_language_pack_is_installed(string $lang): void {
        if (!get_string_manager()->translation_exists($lang)) {
            throw new \Moodle\BehatExtension\Exception\SkippedException(
                'Skipping this scenario because the "' . $lang . '" language pack is not installed.'
            );
        }
    }

    /**
     * Rename or hide existing course sections.
     *
     * Optional columns: name (empty keeps the current name), visible (0 or 1).
     *
     * @Given the following Downloadcenter sections exist:
     * @param TableNode $table Columns course (shortname), section (number), name, visible.
     */
    public function the_following_sections_exist(TableNode $table): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        foreach ($table->getHash() as $row) {
            $courseid = $this->require_course_id($row['course']);
            $section = $DB->get_record('course_sections', ['course' => $courseid, 'section' => $row['section']], '*', MUST_EXIST);
            if (($row['name'] ?? '') !== '') {
                course_update_section($courseid, $section, ['name' => $row['name']]);
            }
            if (($row['visible'] ?? '') !== '') {
                $sectioninfo = get_fast_modinfo($courseid)->get_section_info((int)$row['section']);
                \core_courseformat\formatactions::section($courseid)->set_visibility($sectioninfo, (bool)$row['visible']);
            }
        }
    }

    /**
     * Add files to an activity file area.
     *
     * Columns: activity (module name), name (activity name), filearea, source (fixture path relative
     * to the Moodle public directory).
     * Optional: filepath (default /), filename (default source basename),
     * itemid (default 0), main (1 marks the file as the main file of the area, like "Set main file").
     *
     * @Given the following Downloadcenter activity files exist:
     * @param TableNode $table File definitions.
     */
    public function the_following_activity_files_exist(TableNode $table): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/filelib.php');
        $fs = get_file_storage();
        foreach ($table->getHash() as $row) {
            $instanceid = $DB->get_field($row['activity'], 'id', ['name' => $row['name']], MUST_EXIST);
            $cm = get_coursemodule_from_instance($row['activity'], $instanceid, 0, false, MUST_EXIST);
            $context = context_module::instance($cm->id);
            $source = $CFG->dirroot . '/' . $row['source'];
            $record = [
                'contextid' => $context->id,
                'component' => 'mod_' . $row['activity'],
                'filearea' => $row['filearea'],
                'itemid' => (int)($row['itemid'] ?? 0),
                'filepath' => ($row['filepath'] ?? '') ?: '/',
                'filename' => ($row['filename'] ?? '') ?: basename($source),
            ];
            if (!empty($row['main'])) {
                file_reset_sortorder($record['contextid'], $record['component'], $record['filearea'], $record['itemid']);
                $record['sortorder'] = 1;
            }
            $fs->create_file_from_pathname($record, $source);
        }
    }

    /**
     * Add files uploaded by users to a Student folder (mod_publication), like mod/publication/upload.php does.
     *
     * Columns: activity (Student folder name), user (username), source (fixture path relative to the Moodle
     * public directory). Optional: filename (default source basename), teacherapproval and studentapproval
     * (default 0; mod_publication uses 1 for approved, 2 for rejected).
     *
     * @Given the following Downloadcenter student folder files exist:
     * @param TableNode $table File definitions.
     */
    public function the_following_student_folder_files_exist(TableNode $table): void {
        global $CFG, $DB;
        $fs = get_file_storage();
        foreach ($table->getHash() as $row) {
            $publicationid = $DB->get_field('publication', 'id', ['name' => $row['activity']], MUST_EXIST);
            $cm = get_coursemodule_from_instance('publication', $publicationid, 0, false, MUST_EXIST);
            $userid = $DB->get_field('user', 'id', ['username' => $row['user']], MUST_EXIST);
            $source = $CFG->dirroot . '/' . $row['source'];
            $file = $fs->create_file_from_pathname([
                'contextid' => context_module::instance($cm->id)->id,
                'component' => 'mod_publication',
                'filearea' => 'attachment',
                'itemid' => $userid,
                'filepath' => '/',
                'filename' => ($row['filename'] ?? '') ?: basename($source),
            ], $source);
            $DB->insert_record('publication_file', [
                'publication' => $publicationid,
                'userid' => $userid,
                'timecreated' => $file->get_timecreated(),
                'fileid' => $file->get_id(),
                'filename' => $file->get_filename(),
                'type' => 0, // PUBLICATION_MODE_UPLOAD.
                'teacherapproval' => (int)($row['teacherapproval'] ?? 0),
                'studentapproval' => (int)($row['studentapproval'] ?? 0),
            ]);
        }
    }

    /**
     * Make File resources aliases to files in the Private files of a user, like the file picker option
     * "Create an alias/shortcut to the file" does.
     *
     * @Given the following Downloadcenter alias files exist:
     * @param TableNode $table Alias definitions.
     */
    public function the_following_alias_files_exist(TableNode $table): void {
        global $CFG, $DB;
        $fs = get_file_storage();
        $repositoryid = $DB->get_field_sql(
            "SELECT ri.id
               FROM {repository_instances} ri
               JOIN {repository} r ON r.id = ri.typeid
              WHERE r.type = 'user' AND r.visible = 1",
            [],
            IGNORE_MULTIPLE
        );
        if (!$repositoryid) {
            throw new ExpectationException('The "Private files" repository is not enabled.', $this->getSession());
        }
        foreach ($table->getHash() as $row) {
            $userid = $DB->get_field('user', 'id', ['username' => $row['user']], MUST_EXIST);
            $source = $CFG->dirroot . '/' . $row['source'];
            $private = [
                'contextid' => context_user::instance($userid)->id,
                'component' => 'user',
                'filearea' => 'private',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => ($row['filename'] ?? '') ?: basename($source),
            ];
            if (!$fs->file_exists(...array_values($private))) {
                $fs->create_file_from_pathname($private + ['userid' => $userid], $source);
            }

            $instanceid = $DB->get_field('resource', 'id', ['name' => $row['name']], MUST_EXIST);
            $cm = get_coursemodule_from_instance('resource', $instanceid, 0, false, MUST_EXIST);
            $contextid = context_module::instance($cm->id)->id;
            $fs->delete_area_files($contextid, 'mod_resource', 'content', 0);
            $fs->create_file_from_reference([
                'contextid' => $contextid,
                'component' => 'mod_resource',
                'filearea' => 'content',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $private['filename'],
                'sortorder' => 1,
                'userid' => $userid,
            ], $repositoryid, file_storage::pack_reference($private));
        }
    }

    /**
     * Replace the content of a file in the Private files of a user, keeping the file itself.
     * Aliases to the file are updated, like after editing the file in Private files.
     *
     * @Given the Downloadcenter private file :filename of :username is replaced with fixture :fixture
     * @param string $filename Name of the private file.
     * @param string $username Owner of the Private files.
     * @param string $fixture Fixture path relative to the Moodle public directory.
     */
    public function the_private_file_is_replaced_with_fixture(string $filename, string $username, string $fixture): void {
        global $CFG, $DB;
        $fs = get_file_storage();
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $contextid = context_user::instance($userid)->id;
        $file = $fs->get_file($contextid, 'user', 'private', 0, '/', $filename);
        if (!$file) {
            throw new ExpectationException("User \"$username\" has no private file \"$filename\".", $this->getSession());
        }
        $newfile = $fs->create_file_from_pathname([
            'contextid' => $contextid,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => $filename,
        ], $CFG->dirroot . '/' . $fixture);
        $file->replace_file_with($newfile);
        $newfile->delete();
    }

    /**
     * Switch a Student folder (mod_publication) to "Import from assignment" and import the submitted files,
     * like mod_publication does when an assignment submission is submitted.
     *
     * @Given the Downloadcenter student folder :folder imports from the assignment :assignment
     * @param string $folder Student folder name.
     * @param string $assignment Assignment name.
     */
    public function the_student_folder_imports_from_the_assignment(string $folder, string $assignment): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/publication/locallib.php');
        $publicationid = $DB->get_field('publication', 'id', ['name' => $folder], MUST_EXIST);
        $assignid = $DB->get_field('assign', 'id', ['name' => $assignment], MUST_EXIST);
        $DB->update_record('publication', [
            'id' => $publicationid,
            'mode' => PUBLICATION_MODE_IMPORT,
            'importfrom' => $assignid,
        ]);
        $cm = get_coursemodule_from_instance('publication', $publicationid, 0, false, MUST_EXIST);
        (new publication($cm))->importfiles();
    }

    /**
     * Approve a file in a Student folder (mod_publication) as a teacher.
     *
     * @Given the Downloadcenter student folder file :filename in :folder is approved by the teacher
     * @param string $filename File name as stored in the Student folder.
     * @param string $folder Student folder name.
     */
    public function the_student_folder_file_is_approved_by_the_teacher(string $filename, string $folder): void {
        global $DB;
        $publicationid = $DB->get_field('publication', 'id', ['name' => $folder], MUST_EXIST);
        $fileid = $DB->get_field('publication_file', 'id', ['publication' => $publicationid, 'filename' => $filename], MUST_EXIST);
        $DB->set_field('publication_file', 'teacherapproval', 1, ['id' => $fileid]);
    }

    /**
     * Assert the number of top-level section cards on the Download center page.
     *
     * @Then the Downloadcenter page should show :count section cards
     * @param int $count Expected number of cards, subsection cards not counted.
     */
    public function the_page_should_show_section_cards(int $count): void {
        // The select all / none row injected by amd/src/modfilter.js is also a card, hence the grouped_settings exclusion.
        $cards = $this->getSession()->getPage()->findAll('css', 'form div.card.block:not(.subsection):not(.grouped_settings)');
        $actual = count($cards);
        if ($actual !== $count) {
            throw new ExpectationException("Expected $count section cards; found $actual.", $this->getSession());
        }
    }

    /**
     * Assert an item is listed inside a section or subsection card.
     *
     * A section card includes the items of its subsections, like the section folder in the ZIP.
     *
     * @Then :item should be listed in the Downloadcenter section :section
     * @param string $item Activity name.
     * @param string $section Section or subsection title.
     */
    public function item_should_be_listed_in_section(string $item, string $section): void {
        $this->ensure_element_exists($this->item_in_section_xpath($item, $section), 'xpath_element');
    }

    /**
     * Assert an item is not listed inside a section or subsection card.
     *
     * A section card includes the items of its subsections, so an item of a subsection counts as listed in its section.
     *
     * @Then :item should not be listed in the Downloadcenter section :section
     * @param string $item Activity name.
     * @param string $section Section or subsection title.
     */
    public function item_should_not_be_listed_in_section(string $item, string $section): void {
        $this->ensure_element_does_not_exist($this->item_in_section_xpath($item, $section), 'xpath_element');
    }

    /**
     * Submit the visible Download center form over HTTP and keep the returned ZIP.
     *
     * @When I download the selected Downloadcenter resources
     */
    public function i_download_the_selected_resources(): void {
        $this->download_zip([]);
    }

    /**
     * Submit the form, adding a field the page does not offer.
     * Used to check that the server ignores items the user is not allowed to see.
     *
     * @When I download the selected Downloadcenter resources with the extra field :name
     * @param string $name Form field name, e.g. item_resource_12 or a placeholder resolved by activity name.
     */
    public function i_download_with_extra_field(string $name): void {
        $this->download_zip([$this->resolve_item_field_name($name) => '1']);
    }

    /**
     * Assert files, paths or contents in the ZIP.
     *
     * Each row: assertion type and expected value.
     * Types: contains file, excludes file (basename),
     * contains path, excludes path (full path in the ZIP), contains path text, excludes path text,
     * contains text, excludes text (any entry content).
     *
     * @Then the Downloadcenter ZIP should satisfy:
     * @param TableNode $table Assertion type and expected value.
     */
    public function the_zip_should_satisfy(TableNode $table): void {
        $files = $this->require_zip();
        foreach ($table->getRows() as [$assertion, $expected]) {
            $matches = match ($assertion) {
                'contains file', 'excludes file' => array_filter(
                    array_keys($files),
                    fn($path) => basename($path) === $expected
                ),
                'contains path', 'excludes path' => array_key_exists($expected, $files) ? [$expected] : [],
                'contains path text', 'excludes path text' => array_filter(
                    array_keys($files),
                    fn($path) => str_contains($path, $expected)
                ),
                'contains text', 'excludes text' => array_filter(
                    $files,
                    fn($content) => str_contains($content, $expected)
                ),
                default => throw new coding_exception('Unknown ZIP assertion: ' . $assertion),
            };
            $shouldcontain = str_starts_with($assertion, 'contains');
            if ((bool)$matches !== $shouldcontain) {
                throw new ExpectationException('ZIP assertion failed: ' . $assertion . ' "' . $expected .
                    '". Archive paths: ' . $this->list_paths(), $this->getSession());
            }
        }
    }

    /**
     * Assert the ZIP holds exactly the given file paths, nothing more and nothing less.
     *
     * @Then the Downloadcenter ZIP should contain exactly:
     * @param TableNode $table One full path per row.
     */
    public function the_zip_should_contain_exactly(TableNode $table): void {
        $expected = array_map(fn($row) => $row[0], $table->getRows());
        $actual = array_keys($this->require_zip());
        sort($expected);
        sort($actual);
        if ($expected !== $actual) {
            throw new ExpectationException('ZIP content differs. Missing: ' .
                implode(', ', array_diff($expected, $actual)) . '. Unexpected: ' .
                implode(', ', array_diff($actual, $expected)) . '.', $this->getSession());
        }
    }

    /**
     * Assert one ZIP entry contains a text.
     *
     * @Then the Downloadcenter ZIP entry :path should contain :text
     * @param string $path Full path in the ZIP.
     * @param string $text Expected text.
     */
    public function the_zip_entry_should_contain(string $path, string $text): void {
        if (!str_contains($this->require_entry($path), $text)) {
            throw new ExpectationException("ZIP entry \"$path\" does not contain \"$text\".", $this->getSession());
        }
    }

    /**
     * Assert one ZIP entry does not contain a text.
     *
     * @Then the Downloadcenter ZIP entry :path should not contain :text
     * @param string $path Full path in the ZIP.
     * @param string $text Text that must be absent.
     */
    public function the_zip_entry_should_not_contain(string $path, string $text): void {
        if (str_contains($this->require_entry($path), $text)) {
            throw new ExpectationException("ZIP entry \"$path\" contains \"$text\".", $this->getSession());
        }
    }

    /**
     * Assert one ZIP entry is byte-identical to a fixture file.
     *
     * @Then the Downloadcenter ZIP entry :path should match fixture :fixture
     * @param string $path Full path in the ZIP.
     * @param string $fixture Fixture path relative to the Moodle public directory.
     */
    public function the_zip_entry_should_match_fixture(string $path, string $fixture): void {
        global $CFG;
        $fixturepath = $CFG->dirroot . '/' . $fixture;
        if (!is_readable($fixturepath)) {
            throw new coding_exception('Fixture not readable: ' . $fixture);
        }
        if (sha1($this->require_entry($path)) !== sha1_file($fixturepath)) {
            throw new ExpectationException("ZIP entry \"$path\" differs from fixture \"$fixture\".", $this->getSession());
        }
    }

    /**
     * Assert every relative href and src in an HTML entry points to a file in the ZIP.
     * Absolute URLs and in-page anchors are ignored. Fails when the entry has no relative links.
     *
     * @Then every relative link in the Downloadcenter ZIP entry :path should point to a ZIP entry
     * @param string $path Full path of the HTML entry in the ZIP.
     */
    public function every_relative_link_should_point_to_an_entry(string $path): void {
        $files = $this->require_zip();
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML($this->require_entry($path));
        libxml_clear_errors();
        $xpath = new DOMXPath($doc);
        $links = [];
        foreach ($xpath->query('//@href | //@src') as $attribute) {
            $link = $attribute->value;
            if ($link === '' || str_starts_with($link, '#') || preg_match('~^[a-z][a-z0-9+.-]*:~i', $link)) {
                continue;
            }
            $links[] = $link;
        }
        if (!$links) {
            throw new ExpectationException("ZIP entry \"$path\" has no relative links.", $this->getSession());
        }
        $broken = [];
        $basedir = dirname($path) === '.' ? '' : dirname($path) . '/';
        foreach ($links as $link) {
            $target = $this->normalise_zip_path($basedir . rawurldecode(strtok($link, '?#')));
            if (!array_key_exists($target, $files)) {
                $broken[] = $link . ' -> ' . $target;
            }
        }
        if ($broken) {
            throw new ExpectationException("Broken links in \"$path\": " . implode(', ', $broken) .
                '. Archive paths: ' . $this->list_paths(), $this->getSession());
        }
    }

    /**
     * Assert the number of ZIP files whose basename matches a pattern.
     *
     * @Then the Downloadcenter ZIP should contain :count files named :filename
     * @param int $count Expected number of files.
     * @param string $filename Basename or shell wildcard pattern.
     */
    public function the_zip_should_contain_files_named(int $count, string $filename): void {
        $actual = count(array_filter(array_keys($this->require_zip()), fn($path) => fnmatch($filename, basename($path))));
        if ($actual !== $count) {
            throw new ExpectationException("Expected $count files named $filename; found $actual. Archive paths: " .
                $this->list_paths(), $this->getSession());
        }
    }

    /**
     * Assert the normal module denies the tested user's capability.
     *
     * @Then user :username should lack capability :capability in activity :activity
     * @param string $username Test username.
     * @param string $capability Capability name.
     * @param string $activity Activity name.
     */
    public function user_should_lack_capability(string $username, string $capability, string $activity): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $cmid = $DB->get_field_sql('SELECT cm.id FROM {course_modules} cm
            JOIN {modules} m ON m.id = cm.module
            JOIN {book} b ON b.id = cm.instance AND m.name = :module
            WHERE b.name = :name', ['module' => 'book', 'name' => $activity], MUST_EXIST);
        if (has_capability($capability, context_module::instance($cmid), $userid)) {
            throw new ExpectationException("Fixture error: $username has $capability.", $this->getSession());
        }
    }

    /**
     * Assert the downloaded filename matches a regular expression.
     *
     * @Then the Downloadcenter ZIP filename should match :regex
     * @param string $regex PCRE pattern including delimiters.
     */
    public function the_zip_filename_should_match(string $regex): void {
        $this->require_zip();
        if ($this->zipfilename === null || !preg_match($regex, $this->zipfilename)) {
            throw new ExpectationException(
                'ZIP filename "' . $this->zipfilename . '" does not match ' . $regex,
                $this->getSession()
            );
        }
    }

    /**
     * Assert the current user is denied when opening the Download center URL directly.
     * Moodle error pages fail any Behat navigation step, so the page is requested over HTTP
     * with the browser's session instead.
     * Detects a missing capability only, not a missing enrolment: require_course_login() redirects
     * users who are not enrolled instead of showing the permission error.
     *
     * @Then the Download center of course :shortname should be denied to the current user
     * @param string $shortname Course shortname.
     */
    public function the_download_center_should_be_denied(string $shortname): void {
        $url = new moodle_url('/local/downloadcenter/index.php', ['courseid' => $this->require_course_id($shortname)]);
        $curl = $this->get_session_curl();
        $response = html_entity_decode(strip_tags($curl->get($url->out(false), [], $this->get_session_curl_options())));
        $expected = get_string('nopermissions', 'error', get_string('downloadcenter:view', 'local_downloadcenter'));
        if (!str_contains($response, $expected) || str_contains($response, get_string('createzip', 'local_downloadcenter'))) {
            throw new ExpectationException('Download center was not denied. Response starts with: ' .
                substr(trim($response), 0, 300), $this->getSession());
        }
    }

    /**
     * Create a curl client for requests to the Behat site.
     * The Behat site usually runs on 127.0.0.1, which curlsecurityblockedhosts blocks by default.
     *
     * @return curl
     */
    private function get_session_curl(): curl {
        return new curl(['ignoresecurity' => true]);
    }

    /**
     * Curl options that send the browser's Moodle session cookie.
     *
     * @return array
     */
    private function get_session_curl_options(): array {
        global $CFG;
        $cookiename = 'MoodleSession' . $CFG->sessioncookie;
        $cookie = $this->getSession()->getCookie($cookiename);
        if (!$cookie) {
            throw new ExpectationException('Browser has no Moodle session cookie.', $this->getSession());
        }
        return [
            'CURLOPT_COOKIE' => $cookiename . '=' . $cookie,
            'CURLOPT_FOLLOWLOCATION' => false,
            'CURLOPT_TIMEOUT' => 60,
        ];
    }

    /**
     * Post the current Download center form and parse the returned ZIP.
     *
     * @param array $extraparams Additional POST fields.
     */
    private function download_zip(array $extraparams): void {
        global $CFG;
        $this->zipfiles = null;
        $this->zipfilename = null;

        $button = $this->find(
            'xpath',
            "//form[contains(@action, '/local/downloadcenter/index.php')]//*[@type='submit'][@name='submitbutton']",
            new ExpectationException('Download center submit button not found.', $this->getSession())
        );
        $form = $button->find('xpath', 'ancestor::form');
        if (!$form) {
            throw new ExpectationException('Download center submit button has no form.', $this->getSession());
        }
        $url = $form->getAttribute('action');
        if (!str_starts_with($url, $CFG->wwwroot . '/local/downloadcenter/index.php')) {
            throw new ExpectationException('Not on the Download center form.', $this->getSession());
        }

        // Run the form's own submit handlers (amd/src/search.js submitForm() unticks items hidden by the search).
        // A dispatched submit event does not send the form, so the page stays and the ticks can be read below.
        if ($this->running_javascript()) {
            $buttonname = json_encode($button->getAttribute('name'));
            $this->getSession()->executeScript(
                "document.getElementsByName($buttonname)[0].form" .
                ".dispatchEvent(new Event('submit', {cancelable: true}));"
            );
        }

        $params = [];
        foreach ($form->findAll('css', 'input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type') ?? 'text');
            if (!$name || $input->hasAttribute('disabled') || in_array($type, ['submit', 'button', 'reset'])) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio']) && !$input->isChecked()) {
                continue;
            }
            $params[$name] = $input->getValue();
        }
        $params[$button->getAttribute('name')] = $button->getValue();
        $params = array_merge($params, $extraparams);

        $curl = $this->get_session_curl();
        $response = $curl->post($url, $params, $this->get_session_curl_options());
        $status = (int)($curl->get_info()['http_code'] ?? 0);
        if ($status !== 200 || !str_starts_with($response, "PK\x03\x04")) {
            throw new ExpectationException('Expected a ZIP; HTTP status ' . $status . ', curl error "' .
                $curl->error . '", response starts with: ' . substr(strip_tags($response), 0, 300), $this->getSession());
        }

        foreach ($curl->get_raw_response() as $header) {
            if (preg_match("/^Content-Disposition:.*filename\\*=UTF-8''([^;\\s]+)/i", $header, $matches)) {
                $this->zipfilename = rawurldecode($matches[1]);
            } else if (preg_match('/^Content-Disposition:.*filename="([^"]+)"/i', $header, $matches)) {
                $this->zipfilename = $matches[1];
            }
        }

        $path = make_request_directory() . '/downloadcenter.zip';
        file_put_contents($path, $response);
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new ExpectationException('Download center returned an invalid ZIP.', $this->getSession());
        }
        $files = [];
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name !== false && str_ends_with($name, '/')) {
                    continue;
                }
                $content = $zip->getFromIndex($i);
                if ($name === false || $content === false) {
                    throw new ExpectationException('Could not read a ZIP entry.', $this->getSession());
                }
                if (array_key_exists($name, $files)) {
                    throw new ExpectationException('Duplicate ZIP entry: ' . $name, $this->getSession());
                }
                $files[$name] = $content;
            }
        } finally {
            $zip->close();
        }
        $this->zipfiles = $files;
    }

    /**
     * XPath of an item title inside the card of a section or subsection.
     *
     * @param string $item Activity name.
     * @param string $section Section or subsection title.
     * @return string
     */
    private function item_in_section_xpath(string $item, string $section): string {
        $item = behat_context_helper::escape($item);
        $section = behat_context_helper::escape($section);
        return "//form//div[contains(concat(' ', normalize-space(@class), ' '), ' card ')]" .
            "[normalize-space((.//span[contains(concat(' ', normalize-space(@class), ' '), ' sectiontitle ')])[1]) = $section]" .
            "//span[contains(concat(' ', normalize-space(@class), ' '), ' itemtitle ')]/span[1][normalize-space() = $item]";
    }

    /**
     * Return the id of a course or fail when it does not exist.
     *
     * @param string $identifier Course shortname, idnumber or fullname.
     * @return int
     */
    private function require_course_id(string $identifier): int {
        return $this->get_course_id($identifier) ?? throw new ExpectationException(
            "The specified course with shortname, fullname, or idnumber \"$identifier\" does not exist.",
            $this->getSession()
        );
    }

    /**
     * Resolve "item_<modname>:<activity name>" to the real form field name, or return the name unchanged.
     *
     * @param string $name Field name or placeholder.
     * @return string
     */
    private function resolve_item_field_name(string $name): string {
        global $DB;
        if (!preg_match('/^item_([a-z0-9]+):(.+)$/', $name, $matches)) {
            return $name;
        }
        $instanceid = $DB->get_field($matches[1], 'id', ['name' => $matches[2]], MUST_EXIST);
        return 'item_' . $matches[1] . '_' . $instanceid;
    }

    /**
     * Resolve "." and ".." segments of a path inside the ZIP.
     *
     * @param string $path Path with possible relative segments.
     * @return string
     */
    private function normalise_zip_path(string $path): string {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
            } else {
                $parts[] = $part;
            }
        }
        return implode('/', $parts);
    }

    /**
     * Return the last downloaded archive or fail when nothing was downloaded.
     *
     * @return array Archive paths and contents.
     */
    private function require_zip(): array {
        if ($this->zipfiles === null) {
            throw new ExpectationException('Download a ZIP before asserting its contents.', $this->getSession());
        }
        return $this->zipfiles;
    }

    /**
     * Return the content of one ZIP entry or fail when it is missing.
     *
     * @param string $path Full path in the ZIP.
     * @return string
     */
    private function require_entry(string $path): string {
        $files = $this->require_zip();
        if (!array_key_exists($path, $files)) {
            throw new ExpectationException(
                "ZIP has no entry \"$path\". Archive paths: " . $this->list_paths(),
                $this->getSession()
            );
        }
        return $files[$path];
    }

    /**
     * List the paths of the last archive for failure messages.
     *
     * @return string
     */
    private function list_paths(): string {
        return implode(', ', array_keys($this->require_zip()));
    }
}
