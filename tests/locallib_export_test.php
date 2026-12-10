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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_downloadcenter;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Export filenames, offline documents and assignment feedback.
 *
 * @package    local_downloadcenter
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_downloadcenter_factory::class)]
final class locallib_export_test extends \advanced_testcase {
    /**
     * Load the factory without relying on another test class.
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        global $CFG;
        require_once($CFG->dirroot . '/local/downloadcenter/locallib.php');
    }

    /**
     * Invoke a non-public export boundary.
     *
     * @param \local_downloadcenter_factory $factory Factory.
     * @param string $method Method name.
     * @param array $arguments Arguments, including references where required.
     * @return mixed
     */
    private function invoke(\local_downloadcenter_factory $factory, string $method, array $arguments = []): mixed {
        return (new \ReflectionMethod($factory, $method))->invokeArgs($factory, $arguments);
    }

    /**
     * Create a real activity and its export descriptor.
     *
     * @param string $type Module name.
     * @param array $settings Activity settings.
     * @return array Course and descriptor.
     */
    private function activity(string $type, array $settings = []): array {
        global $PAGE;
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['shortname' => 'EXPORT']);
        $record = $generator->create_module($type, $settings + ['course' => $course->id, 'name' => 'Activity']);
        $cm = get_fast_modinfo($course)->get_cm($record->cmid);
        $context = \context_module::instance($cm->id);
        $PAGE->set_course($course);
        $PAGE->set_context($context);
        $PAGE->set_url('/local/downloadcenter/index.php', ['courseid' => $course->id]);
        return [$course, (object)[
            'name' => $record->name, 'modname' => $type, 'instanceid' => $record->id,
            'resource' => $record, 'cm' => $cm, 'context' => $context, 'issubresource' => false,
        ]];
    }

    /**
     * Store an actual file in an activity or draft area.
     *
     * @param \context $context File context.
     * @param string $component Component.
     * @param string $area File area.
     * @param int $itemid Item ID.
     * @param string $path Directory path.
     * @param string $name File name.
     * @param string $contents File contents.
     * @return \stored_file
     */
    private function store(
        \context $context,
        string $component,
        string $area,
        int $itemid,
        string $path,
        string $name,
        string $contents
    ): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => $component, 'filearea' => $area,
            'itemid' => $itemid, 'filepath' => $path, 'filename' => $name,
        ], $contents);
    }

    /**
     * Every relative document link must resolve to an exported entry.
     *
     * @param array $files Exported paths and contents.
     */
    private function assert_offline_links(array $files): void {
        $checked = 0;
        foreach ($files as $path => $contents) {
            if (!is_array($contents) || !str_ends_with($path, '.html')) {
                continue;
            }
            $document = new \DOMDocument();
            $previous = libxml_use_internal_errors(true);
            try {
                $document->loadHTML($contents[0], LIBXML_NONET);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $xpath = new \DOMXPath($document);
            foreach ($xpath->query('//@href | //@src') as $attribute) {
                $link = $attribute->value;
                if (
                    $link === '' || str_starts_with($link, '#') || str_starts_with($link, '/') ||
                        preg_match('/^[a-z][a-z0-9+.-]*:/i', $link)
                ) {
                    continue;
                }
                $relative = rawurldecode(parse_url($link, PHP_URL_PATH));
                $parts = [];
                foreach (explode('/', dirname($path) . '/' . $relative) as $part) {
                    if ($part === '..') {
                        array_pop($parts);
                    } else if ($part !== '' && $part !== '.') {
                        $parts[] = $part;
                    }
                }
                $target = implode('/', $parts);
                $this->assertArrayHasKey($target, $files, $path . ' has a broken offline link: ' . $link);
                $this->assertInstanceOf(\stored_file::class, $files[$target]);
                $checked++;
            }
        }
        $this->assertGreaterThan(0, $checked, 'The fixture must exercise at least one relative file link.');
    }

    /**
     * Dates are fixed-width, including single-digit days and timezone rollover.
     *
     * @param string $instant UTC instant.
     * @param string $timezone Downloader timezone.
     * @param string $expected Expected archive name.
     */
    #[DataProvider('zip_dates_provider')]
    public function test_zip_filename_uses_local_fixed_width_date(string $instant, string $timezone, string $expected): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->nofixday = false;
        $user = $this->getDataGenerator()->create_user(['timezone' => $timezone, 'calendartype' => 'gregorian']);
        $this->setUser($user);
        $factory = new \local_downloadcenter_factory((object)['shortname' => 'EXPORT'], $user);
        $this->assertSame($expected, $this->invoke($factory, 'get_zip_filename', [strtotime($instant . ' UTC')]));
    }

    /**
     * Calendar boundaries and local timezone controls.
     *
     * @return array
     */
    public static function zip_dates_provider(): array {
        return [
            'single digit day' => ['2026-11-04 07:05:00', 'UTC', 'EXPORT_20261104_0705.zip'],
            'last single digit day' => ['2026-11-09 00:05:00', 'UTC', 'EXPORT_20261109_0005.zip'],
            'two digit day' => ['2026-11-10 07:05:00', 'UTC', 'EXPORT_20261110_0705.zip'],
            'leap day' => ['2028-02-29 23:59:00', 'UTC', 'EXPORT_20280229_2359.zip'],
            'new year eastward' => ['2026-12-31 23:30:00', 'Europe/Stockholm', 'EXPORT_20270101_0030.zip'],
            'previous year westward' => ['2027-01-01 00:30:00', 'Pacific/Honolulu', 'EXPORT_20261231_1430.zip'],
            'daylight saving time' => ['2026-03-29 01:30:00', 'Europe/Stockholm', 'EXPORT_20260329_0330.zip'],
        ];
    }

    /**
     * Extension selection follows the source filename, including titles with dots.
     *
     * @param string $title Activity title.
     * @param string $source Source filename.
     * @param bool $original Use source names.
     * @param string $expected Export basename.
     */
    #[DataProvider('resource_extensions_provider')]
    public function test_resource_exports_preserve_source_extension(
        string $title,
        string $source,
        bool $original,
        string $expected
    ): void {
        $this->resetAfterTest();
        [$course, $resource] = $this->activity('resource', ['name' => $title]);
        get_file_storage()->delete_area_files($resource->context->id, 'mod_resource', 'content');
        $stored = $this->store($resource->context, 'mod_resource', 'content', 0, '/', $source, 'SOURCE-CONTENTS');
        $factory = new \local_downloadcenter_factory($course, null);
        (new \ReflectionProperty($factory, 'downloadoptions'))->setValue($factory, [
            'filesrealnames' => $original, 'addnumbering' => false, 'createindex' => false,
        ]);
        $files = ['Materials/' . $title => null];
        $this->invoke($factory, 'handle_resource', [$resource, 'Materials/' . $title, &$files, 'Materials']);
        $this->assertSame(['Materials/' . $expected], array_keys($files));
        $this->assertSame((int)$stored->get_id(), (int)$files['Materials/' . $expected]->get_id());
        $this->assertSame('SOURCE-CONTENTS', $files['Materials/' . $expected]->get_content());
    }

    /**
     * Extension aliases, author-supplied suffixes and source-name controls.
     *
     * @return array
     */
    public static function resource_extensions_provider(): array {
        return [
            'dot in title' => ['Lecture 1.2', 'notes.txt', false, 'Lecture 1.2.txt'],
            'matching suffix' => ['Notes.txt', 'notes.txt', false, 'Notes.txt'],
            'matching suffix case' => ['Notes.TXT', 'notes.txt', false, 'Notes.TXT'],
            'different suffix in title' => ['Lecture.pdf', 'notes.txt', false, 'Lecture.pdf.txt'],
            'JPEG' => ['Photo', 'photo.jpg', false, 'Photo.jpg'],
            'JPEG alternative' => ['Photo', 'photo.jpeg', false, 'Photo.jpeg'],
            'MP4' => ['Clip', 'clip.mp4', false, 'Clip.mp4'],
            'M4V' => ['Clip', 'clip.m4v', false, 'Clip.m4v'],
            'uppercase source extension' => ['Photo', 'photo.JPG', false, 'Photo.JPG'],
            'office document' => ['Slides', 'slides.pptx', false, 'Slides.pptx'],
            'archive' => ['Archive', 'archive.zip', false, 'Archive.zip'],
            'extensionless source' => ['Read me', 'README', false, 'Read me'],
            'original extensionless source' => ['Read me', 'README', true, 'README'],
            'original dotted name' => ['Lecture 1.2', 'original.v2.txt', true, 'original.v2.txt'],
            'original uppercase extension' => ['Photo', 'photo.JPG', true, 'photo.JPG'],
        ];
    }

    /**
     * Ownership must not depend on any of the owner's files having been approved.
     *
     * @param bool $teacherrequired Teacher approval requirement.
     * @param bool $studentrequired Student approval requirement.
     * @param bool $teacherapproved Own file teacher approval.
     * @param bool $studentapproved Own file student approval.
     * @param int $groupmode Group mode.
     */
    #[DataProvider('publication_ownership_provider')]
    public function test_publication_exports_own_files_before_approval(
        bool $teacherrequired,
        bool $studentrequired,
        bool $teacherapproved,
        bool $studentapproved,
        int $groupmode
    ): void {
        global $DB;
        $this->resetAfterTest();
        $this->require_publication();
        [$course, $resource] = $this->activity('publication', [
            'groupmode' => $groupmode, 'obtainteacherapproval' => $teacherrequired,
            'obtainstudentapproval' => $studentrequired,
        ]);
        $generator = $this->getDataGenerator();
        $owner = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        if ($groupmode === SEPARATEGROUPS) {
            foreach ([$owner, $other] as $user) {
                $group = $generator->create_group(['courseid' => $course->id]);
                $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
            }
        }
        foreach (
            [
            [$owner, 'own.txt', $teacherapproved, $studentapproved],
            [$other, 'allowed.txt', true, true],
            [$other, 'pending.txt', false, false],
            ] as [$user, $name, $teacher, $student]
        ) {
            $file = $this->store($resource->context, 'mod_publication', 'attachment', $user->id, '/', $name, $name);
            $DB->insert_record('publication_file', (object)[
                'publication' => $resource->instanceid, 'userid' => $user->id, 'fileid' => $file->get_id(),
                'filename' => $name, 'contenthash' => $file->get_contenthash(), 'timecreated' => time(), 'type' => 0,
                'teacherapproval' => (int)$teacher, 'studentapproval' => (int)$student,
            ]);
        }
        $this->setUser($owner);
        $factory = new \local_downloadcenter_factory($course, $owner);
        $files = [];
        $this->invoke($factory, 'handle_publication', [$resource, 'Materials/Publication', &$files]);
        $expected = ['own.txt'];
        if ($groupmode === NOGROUPS) {
            $expected[] = 'allowed.txt';
            if (!$teacherrequired && !$studentrequired) {
                $expected[] = 'pending.txt';
            }
        }
        $this->assertEqualsCanonicalizing($expected, array_map(fn($file) => $file->get_content(), array_values($files)));
    }

    /**
     * All requirement and own-file approval combinations, without another approved own file.
     *
     * @return array
     */
    public static function publication_ownership_provider(): array {
        $cases = [];
        foreach ([false, true] as $teacherrequired) {
            foreach ([false, true] as $studentrequired) {
                foreach ([false, true] as $teacherapproved) {
                    foreach ([false, true] as $studentapproved) {
                        $name = 'requirements ' . (int)$teacherrequired . (int)$studentrequired .
                            ', own approvals ' . (int)$teacherapproved . (int)$studentapproved;
                        $cases[$name] = [$teacherrequired, $studentrequired, $teacherapproved, $studentapproved, NOGROUPS];
                    }
                }
            }
        }
        $cases['own pending file with separate groups'] = [true, true, false, false, SEPARATEGROUPS];
        return $cases;
    }

    /**
     * Optional integration cases must be explicit when their dependency is absent.
     */
    private function require_publication(): void {
        global $CFG, $DB;
        if (!is_dir($CFG->dirroot . '/mod/publication') || !$DB->get_manager()->table_exists('publication')) {
            $this->markTestSkipped('Install mod_publication before initializing PHPUnit to run ownership integration tests.');
        }
    }

    /**
     * Page HTML points to the actual stored assets, including names that must not be shortened.
     *
     * @param string $directory Activity export directory.
     * @param string $filename Embedded asset filename.
     */
    #[DataProvider('offline_asset_paths_provider')]
    public function test_page_offline_links_resolve_to_exported_files(string $directory, string $filename): void {
        $this->resetAfterTest();
        [$course, $resource] = $this->activity('page', [
            'content' => '<p>Page marker</p><img src="@@PLUGINFILE@@/images/' . rawurlencode($filename) . '" alt="diagram">' .
                '<a href="@@PLUGINFILE@@/docs/notes.txt?download=1#details">Notes</a>',
        ]);
        $this->store($resource->context, 'mod_page', 'content', 0, '/images/', $filename, 'IMAGE-BYTES');
        $this->store($resource->context, 'mod_page', 'content', 0, '/docs/', 'notes.txt', 'PAGE-NOTES');
        $factory = new \local_downloadcenter_factory($course, null);
        $files = [];
        $this->invoke($factory, 'handle_page', [$resource, $directory, &$files]);
        $this->assertSame('PAGE-NOTES', $files[$directory . '/data/docs/notes.txt']->get_content());
        $this->assertStringContainsString('Page marker', $files[$directory . '.html'][0]);
        $this->assert_offline_links($files);
        $this->assertSame('IMAGE-BYTES', $files[$directory . '/data/images/' . $filename]->get_content());
    }

    /**
     * Nested export locations and source filenames requiring URL encoding.
     *
     * @return array
     */
    public static function offline_asset_paths_provider(): array {
        return [
            'ordinary asset' => ['Materials/Activity', 'diagram.png'],
            'spaces and Unicode' => ['Materials/Überblick & notes', 'Überblick #1.png'],
            'long asset name' => ['Materials/Activity', str_repeat('figure', 16) . '.png'],
            'subsection' => ['Materials/Reading/Activity', 'diagram.png'],
        ];
    }

    /**
     * Glossary definitions and attachments retain their nested file paths.
     *
     * @param string $filepath File directory.
     */
    #[DataProvider('glossary_asset_paths_provider')]
    public function test_glossary_offline_links_resolve_to_exported_files(string $filepath): void {
        global $CFG;
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/glossary/locallib.php');
        [$course, $resource] = $this->activity('glossary', ['allowprintview' => 1]);
        $filename = 'Überblick #1.png';
        $entry = $this->getDataGenerator()->get_plugin_generator('mod_glossary')->create_entry([
            'glossaryid' => $resource->instanceid, 'concept' => 'Exported concept',
            'definition' => '<p>Glossary marker</p><img src="@@PLUGINFILE@@' .
                $filepath . rawurlencode($filename) . '" alt="diagram">',
            'definitionformat' => FORMAT_HTML, 'approved' => 1, 'attachment' => 1,
        ]);
        $this->store($resource->context, 'mod_glossary', 'entry', $entry->id, $filepath, $filename, 'GLOSSARY-IMAGE');
        $this->store($resource->context, 'mod_glossary', 'attachment', $entry->id, '/', 'notes.txt', 'GLOSSARY-NOTES');
        $factory = new \local_downloadcenter_factory($course, null);
        $files = [];
        $this->invoke($factory, 'handle_glossary', [$resource, 'Materials/Glossary', &$files]);
        $this->assertStringContainsString('Glossary marker', $files['Materials/Glossary/Activity.html'][0]);
        $this->assert_offline_links($files);
        $this->assertSame('GLOSSARY-IMAGE', $files['Materials/Glossary/data/entry/' .
            $entry->id . $filepath . $filename]->get_content());
        $this->assertSame('GLOSSARY-NOTES', $files['Materials/Glossary/data/attachment/' .
            $entry->id . '/notes.txt']->get_content());
    }

    /**
     * Root and nested glossary file areas.
     *
     * @return array
     */
    public static function glossary_asset_paths_provider(): array {
        return ['root' => ['/'], 'nested' => ['/nested/']];
    }

    /**
     * Create an assignment and real student/teacher accounts.
     *
     * @param array $settings Assignment settings.
     * @return array Course, descriptor, assignment, student, teacher.
     */
    private function assignment(array $settings = []): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        [$course, $resource] = $this->activity('assign', $settings + [
            'alwaysshowdescription' => 1, 'assignsubmission_file_enabled' => 0,
            'assignsubmission_onlinetext_enabled' => 1, 'assignfeedback_comments_enabled' => 1,
            'assignfeedback_file_enabled' => 1, 'assignfeedback_editpdf_enabled' => 0,
        ]);
        $generator = $this->getDataGenerator();
        $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Export', 'lastname' => 'Student']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $assign = new \assign($resource->context, $resource->cm, $course);
        return [$course, $resource, $assign, $student, $teacher];
    }

    /**
     * Assignment introduction links keep nested and long embedded filenames.
     *
     * @param string $directory Activity export directory.
     * @param string $filename Embedded asset filename.
     */
    #[DataProvider('offline_asset_paths_provider')]
    public function test_assignment_intro_offline_links_resolve_to_exported_files(string $directory, string $filename): void {
        $this->resetAfterTest();
        [$course, $resource, , $student] = $this->assignment([
            'intro' => '<p>Introduction marker</p><img src="@@PLUGINFILE@@/images/' . rawurlencode($filename) . '" alt="diagram">',
        ]);
        $this->store($resource->context, 'mod_assign', 'intro', 0, '/images/', $filename, 'INTRO-IMAGE');
        $this->setUser($student);
        $factory = new \local_downloadcenter_factory($course, $student);
        $files = [];
        $this->invoke($factory, 'handle_assign', [$resource, $directory, &$files]);
        $this->assertStringContainsString('Introduction marker', $files[$directory . '/intro/intro.html'][0]);
        $this->assert_offline_links($files);
        $this->assertSame('INTRO-IMAGE', $files[$directory . '/intro/files/images/' . $filename]->get_content());
    }

    /**
     * Online text retains content and working embedded links; whitespace creates no empty document.
     *
     * @param bool $empty Empty online text.
     * @param bool $longname Use a long embedded filename.
     */
    #[DataProvider('assignment_online_text_provider')]
    public function test_assignment_online_text_exports_content_and_assets(bool $empty, bool $longname): void {
        $this->resetAfterTest();
        [$course, $resource, $assign, $student] = $this->assignment();
        $filename = ($longname ? str_repeat('diagram', 12) : 'Überblick #1') . '.png';
        $text = $empty ? '   ' : '<p>Online text marker</p><img src="@@PLUGINFILE@@/images/' .
            rawurlencode($filename) . '" alt="diagram">';
        $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_submission([
            'cmid' => $resource->cm->id, 'userid' => $student->id, 'onlinetext' => $text,
        ]);
        $submission = $assign->get_user_submission($student->id, false);
        if (!$empty) {
            $this->store(
                $resource->context,
                'assignsubmission_onlinetext',
                ASSIGNSUBMISSION_ONLINETEXT_FILEAREA,
                $submission->id,
                '/images/',
                $filename,
                'ONLINE-IMAGE'
            );
        }
        $this->setUser($student);
        $factory = new \local_downloadcenter_factory($course, $student);
        $files = [];
        $this->invoke($factory, 'handle_assign', [$resource, 'Materials/Assignment', &$files]);
        $path = 'Materials/Assignment/' . get_string('gradeitem:submissions', 'assign') . '/' .
            \local_downloadcenter_factory::shorten_filename(fullname($student)) . '/' .
            get_string('onlinetext', 'assignsubmission_onlinetext') . '.html';
        if ($empty) {
            $this->assertArrayNotHasKey($path, $files);
        } else {
            $this->assertArrayHasKey($path, $files);
            $this->assertStringContainsString('Online text marker', $files[$path][0]);
            $this->assert_offline_links($files);
            $this->assertSame('ONLINE-IMAGE', $files[dirname($path) . '/images/' . $filename]->get_content());
        }
    }

    /**
     * Nonempty and empty online text, with unshortened embedded filenames.
     *
     * @return array
     */
    public static function assignment_online_text_provider(): array {
        return ['ordinary asset' => [false, false], 'long asset' => [false, true], 'empty text' => [true, false]];
    }

    /**
     * Feedback documents and files follow native release/grade visibility.
     *
     * @param bool $workflow Enable marking workflow.
     * @param string $state Workflow state.
     * @param bool $hidden Hide grade item.
     * @param bool $teacher Export as teacher.
     * @param bool $longname Long embedded comment filename.
     * @param bool $expected Feedback is available.
     * @param bool $commentsenabled Enable feedback comments.
     * @param bool $filefeedbackenabled Enable feedback files.
     */
    #[DataProvider('assignment_feedback_provider')]
    public function test_assignment_feedback_exports_follow_native_visibility(
        bool $workflow,
        string $state,
        bool $hidden,
        bool $teacher,
        bool $longname,
        bool $expected,
        bool $commentsenabled,
        bool $filefeedbackenabled
    ): void {
        $this->resetAfterTest();
        [$course, $resource, $assign, $student, $grader] = $this->assignment(['markingworkflow' => $workflow]);
        $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_submission([
            'cmid' => $resource->cm->id, 'userid' => $student->id, 'onlinetext' => '<p>Submitted answer</p>',
        ]);
        $this->setUser($grader);
        $context = \context_user::instance($grader->id);
        $commentdraft = file_get_unused_draft_itemid();
        $filedraft = file_get_unused_draft_itemid();
        $filename = ($longname ? str_repeat('feedback', 12) : 'Feedback #1') . '.png';
        $this->store($context, 'user', 'draft', $commentdraft, '/images/', $filename, 'COMMENT-IMAGE');
        $this->store($context, 'user', 'draft', $filedraft, '/', 'review.txt', 'REVIEW-CONTENT');
        $url = \moodle_url::make_draftfile_url($commentdraft, '/images/', $filename);
        $grade = $assign->get_user_grade($student->id, true);
        $grade->grade = 75;
        $grade->grader = $grader->id;
        $flags = $assign->get_user_flags($student->id, true);
        $flags->workflowstate = $state;
        $this->assertTrue($assign->update_user_flags($flags));
        $data = (object)[
            'assignfeedbackcomments_editor' => [
                'text' => '<p>Feedback marker</p><img src="' . $url->out(false) . '" alt="diagram">',
                'format' => FORMAT_HTML, 'itemid' => $commentdraft,
            ],
            'files_filemanager' => $filedraft,
        ];
        $this->assertTrue($assign->get_feedback_plugin_by_type('comments')->save($grade, $data));
        $this->assertTrue($assign->get_feedback_plugin_by_type('file')->save($grade, $data));
        $this->assertTrue($assign->update_grade($grade));
        if (!$commentsenabled) {
            $assign->get_feedback_plugin_by_type('comments')->disable();
        }
        if (!$filefeedbackenabled) {
            $assign->get_feedback_plugin_by_type('file')->disable();
        }
        if ($hidden) {
            $item = \grade_item::fetch([
                'courseid' => $course->id, 'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $resource->instanceid,
            ]);
            $item->set_hidden(1);
        }
        $viewer = $teacher ? $grader : $student;
        $this->setUser($viewer);
        $native = new \assign($resource->context, $resource->cm, $course);
        $feedback = $native->get_assign_feedback_status_renderable($student);
        $this->assertSame($expected, $feedback !== null && $feedback->grade !== null, 'Native feedback visibility baseline.');
        $factory = new \local_downloadcenter_factory($course, $viewer);
        $files = [];
        $this->invoke($factory, 'handle_assign', [$resource, 'Materials/Assignment', &$files]);
        $feedbackfiles = array_filter(
            $files,
            fn($path) => str_contains($path, '/' . get_string('feedback', 'grades') . '/'),
            ARRAY_FILTER_USE_KEY
        );
        if ($expected) {
            $this->assertCount(($commentsenabled ? 2 : 0) + ($filefeedbackenabled ? 1 : 0), $feedbackfiles);
            $contents = implode("\n", array_map(
                fn($file) => $file instanceof \stored_file ? $file->get_content() : $file[0],
                $feedbackfiles
            ));
            if ($filefeedbackenabled) {
                $this->assertStringContainsString('REVIEW-CONTENT', $contents);
            }
            if ($commentsenabled) {
                $this->assertStringContainsString('Feedback marker', $contents);
                $this->assertStringContainsString('COMMENT-IMAGE', $contents);
                $this->assert_offline_links($files);
            }
        } else {
            $this->assertSame([], $feedbackfiles);
        }
    }

    /**
     * Released, withheld and teacher-visible feedback controls.
     *
     * @return array
     */
    public static function assignment_feedback_provider(): array {
        return [
            'ordinary feedback' => [false, '', false, false, false, true, true, true],
            'released feedback' => [true, 'released', false, false, false, true, true, true],
            'not yet released' => [true, 'readyforrelease', false, false, false, false, true, true],
            'hidden grade' => [false, '', true, false, false, false, true, true],
            'teacher sees hidden grade' => [false, '', true, true, false, true, true, true],
            'long embedded comment filename' => [false, '', false, false, true, true, true, true],
            'comments disabled' => [false, '', false, false, false, true, false, true],
            'files disabled' => [false, '', false, false, false, true, true, false],
            'all feedback plugins disabled' => [false, '', false, false, false, true, false, false],
        ];
    }
}
