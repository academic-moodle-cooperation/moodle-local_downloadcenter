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

namespace local_downloadcenter;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Activity export visibility, participant identities and HTML formatting.
 *
 * @package    local_downloadcenter
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_downloadcenter_factory::class)]
final class local_downloadcenter_factory_test extends \advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /** @var array Test users, keyed by username. */
    private array $users;

    /**
     * Create the course participants and groups used by the export fixtures.
     */
    protected function setUp(): void {
        global $CFG, $PAGE;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . '/local/downloadcenter/locallib.php');
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['shortname' => 'EXPORTS', 'numsections' => 1]);
        foreach (['studenta' => 'StudentA', 'studentb' => 'StudentB', 'tutor' => 'Tutor'] as $username => $lastname) {
            $this->users[$username] = $generator->create_user([
                'username' => $username, 'firstname' => 'Test', 'lastname' => $lastname,
            ]);
            $generator->enrol_user(
                $this->users[$username]->id,
                $this->course->id,
                $username === 'tutor' ? 'teacher' : 'student'
            );
        }
        foreach (['A' => ['studenta', 'tutor'], 'B' => ['studentb']] as $letter => $members) {
            $group = $generator->create_group(['courseid' => $this->course->id, 'name' => 'Group ' . $letter]);
            foreach ($members as $username) {
                $generator->create_group_member(['groupid' => $group->id, 'userid' => $this->users[$username]->id]);
            }
        }
        $PAGE->set_course($this->course);
        $PAGE->set_url('/local/downloadcenter/index.php', ['courseid' => $this->course->id]);
    }

    /**
     * Create an activity export fixture.
     *
     * @param string $scenario Fixture name.
     */
    private function fixture(string $scenario): void {
        $this->getDataGenerator()->get_plugin_generator('local_downloadcenter')->create_export_fixture([
            'course' => $this->course->id, 'scenario' => $scenario,
        ]);
    }

    /**
     * Collect files through the same selection and collection path used by create_zip().
     *
     * @param string $username Downloader.
     * @return array Archive paths and contents or stored files.
     */
    private function export(string $username): array {
        $this->setUser($this->users[$username]);
        $factory = new \local_downloadcenter_factory($this->course, $this->users[$username]);
        $selection = ['createindex' => 1, 'filesrealnames' => 1];
        foreach ($factory->get_resources_for_user() as $sectionid => $section) {
            $selection['item_topic_' . $sectionid] = 1;
            foreach ($section->res as $resource) {
                $selection['item_' . $resource->modname . '_' . $resource->instanceid] = 1;
            }
        }
        $factory->parse_form_data((object)$selection);
        return (new \ReflectionMethod($factory, 'create_filelist'))->invoke($factory);
    }

    /**
     * Get exported filenames regardless of their containing directory.
     *
     * @param array $files Exported entries.
     * @return array
     */
    private function filenames(array $files): array {
        return array_map('basename', array_keys(array_filter($files, fn($file) => $file !== null)));
    }

    /**
     * Read generated and stored text for content assertions.
     *
     * @param array $files Exported entries.
     * @return string
     */
    private function contents(array $files): string {
        $contents = '';
        foreach ($files as $file) {
            if ($file instanceof \stored_file) {
                $contents .= $file->get_content();
            } else if (is_array($file)) {
                $contents .= reset($file);
            }
        }
        return $contents;
    }

    /**
     * Pending entry files follow approval and ownership, with approval as a control.
     */
    public function test_glossary_approval_and_ownership(): void {
        global $DB;
        $this->fixture('glossary');
        $files = $this->export('studentb');
        $this->assertContains('approved.txt', $this->filenames($files));
        $this->assertContains('own.txt', $this->filenames($files));
        $this->assertNotContains('pending.txt', $this->filenames($files));
        $this->assertNotContains('pending.svg', $this->filenames($files));
        $this->assertStringNotContainsString('PENDING-ATTACHMENT', $this->contents($files));

        $DB->set_field('glossary_entries', 'approved', 1, ['concept' => 'A pending entry']);
        $files = $this->export('studentb');
        $this->assertContains('pending.txt', $this->filenames($files));
        $this->assertContains('pending.svg', $this->filenames($files));
    }

    /**
     * No permitted entries must not mean all item IDs in a file-area lookup.
     */
    public function test_glossary_with_no_permitted_entries_exports_no_files(): void {
        global $DB;
        $this->fixture('glossary');
        $DB->set_field('glossary_entries', 'approved', 0);
        $DB->set_field('glossary_entries', 'userid', $this->users['studenta']->id);
        $files = $this->export('studentb');
        $this->assertNotContains('pending.txt', $this->filenames($files));
        $this->assertNotContains('pending.svg', $this->filenames($files));
        $this->assertNotContains('approved.txt', $this->filenames($files));
        $this->assertNotContains('own.txt', $this->filenames($files));
    }

    /**
     * A hidden file with the same basename must not overwrite a visible chapter file.
     */
    public function test_book_excludes_hidden_chapter_files_and_collisions(): void {
        global $DB;
        $this->fixture('book');
        $book = $DB->get_record('book', ['course' => $this->course->id], '*', MUST_EXIST);
        $chapter = $DB->get_record('book_chapters', ['bookid' => $book->id, 'hidden' => 1], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('book', $book->id);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($cm->id)->id, 'component' => 'mod_book',
            'filearea' => 'chapter', 'itemid' => $chapter->id, 'filepath' => '/', 'filename' => 'public.txt',
        ], 'HIDDEN-COLLISION');
        $files = $this->export('studentb');
        $this->assertContains('public.txt', $this->filenames($files));
        $this->assertNotContains('hidden.txt', $this->filenames($files));
        $this->assertStringContainsString('PUBLIC-CHAPTER-FILE', $this->contents($files));
        $this->assertStringNotContainsString('HIDDEN-COLLISION', $this->contents($files));
        $this->assertStringNotContainsString('HIDDEN-CHAPTER', $this->contents($files));
    }

    /**
     * Visible chapters retain distinct files and working links, including nested and long filenames.
     */
    public function test_book_chapter_files_preserve_contents_and_links(): void {
        global $DB;
        $this->fixture('book');
        $book = $DB->get_record('book', ['course' => $this->course->id], '*', MUST_EXIST);
        $chapters = [$DB->get_record('book_chapters', ['bookid' => $book->id, 'hidden' => 0], '*', MUST_EXIST)];
        $chapters[] = $this->getDataGenerator()->get_plugin_generator('mod_book')->create_chapter([
            'bookid' => $book->id, 'title' => 'Second visible chapter', 'pagenum' => 3,
            'contentformat' => FORMAT_HTML, 'content' => '',
        ]);
        $cm = get_coursemodule_from_instance('book', $book->id);
        $context = \context_module::instance($cm->id);
        $filenames = [
            ['/', 'shared.txt'],
            ['/nested folder/', 'shared ä&.txt'],
            ['/', str_repeat('a', 90) . 'first' . str_repeat('b', 90) . '.txt'],
            ['/', str_repeat('a', 90) . 'other' . str_repeat('b', 90) . '.txt'],
        ];
        $expected = [];
        foreach ($chapters as $chapter) {
            $content = '';
            foreach ($filenames as [$filepath, $filename]) {
                $marker = 'CHAPTER-' . $chapter->id . '-' . $filename;
                $file = get_file_storage()->create_file_from_string([
                    'contextid' => $context->id, 'component' => 'mod_book', 'filearea' => 'chapter',
                    'itemid' => $chapter->id, 'filepath' => $filepath, 'filename' => $filename,
                ], $marker);
                $relativepath = $file->get_filepath() . $file->get_filename();
                $url = implode('/', array_map('rawurlencode', explode('/', $relativepath)));
                $content .= '<a href="@@PLUGINFILE@@' . $url . '">File</a>';
                $expected['/data/' . $chapter->id . $relativepath] = $marker;
            }
            $DB->set_field('book_chapters', 'content', $content, ['id' => $chapter->id]);
        }

        $files = $this->export('studentb');
        $htmlpaths = array_keys(array_filter(
            $files,
            fn($file, $path) => is_array($file) && str_ends_with($path, '/Test book.html'),
            ARRAY_FILTER_USE_BOTH
        ));
        $this->assertCount(1, $htmlpaths);
        $htmlpath = reset($htmlpaths);
        $bookpath = substr($htmlpath, 0, -strlen('.html'));
        $html = reset($files[$htmlpath]);
        foreach ($expected as $relativepath => $marker) {
            $archivepath = $bookpath . $relativepath;
            $this->assertArrayHasKey($archivepath, $files);
            $this->assertSame($marker, $files[$archivepath]->get_content());
            $href = basename($bookpath) . $relativepath;
            $href = implode('/', array_map('rawurlencode', explode('/', $href)));
            $this->assertStringContainsString('href="' . $href . '"', $html);
            $this->assertSame($archivepath, dirname($htmlpath) . '/' . rawurldecode($href));
        }
        $this->assertNotContains('hidden.txt', $this->filenames($files));
        $this->assertStringNotContainsString('@@PLUGINFILE@@', $html);
    }

    /**
     * The chapter image URL and index must both use the directory name written by the ZIP writer.
     */
    public function test_book_image_uses_cleaned_directory(): void {
        $generator = $this->getDataGenerator();
        $book = $generator->create_module('book', [
            'course' => $this->course->id, 'section' => 1, 'name' => 'Book *a?b:c',
        ]);
        $chapter = $generator->get_plugin_generator('mod_book')->create_chapter([
            'bookid' => $book->id, 'title' => 'Diagram', 'contentformat' => FORMAT_HTML,
            'content' => '<img src="@@PLUGINFILE@@/diagram.png" alt="Diagram">',
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($book->cmid)->id, 'component' => 'mod_book',
            'filearea' => 'chapter', 'itemid' => $chapter->id, 'filepath' => '/', 'filename' => 'diagram.png',
        ], 'Diagram bytes');

        $files = $this->export('studentb');
        $htmlpaths = array_filter(array_keys($files), fn($path) => str_ends_with($path, '/Book _a_bc.html'));
        $this->assertCount(1, $htmlpaths);
        $htmlpath = reset($htmlpaths);
        $image = 'Book%20_a_bc/data/' . $chapter->id . '/diagram.png';
        $this->assertStringContainsString('src="' . $image . '"', $files[$htmlpath][0]);
        $this->assertSame('Diagram bytes', $files[dirname($htmlpath) . '/' . rawurldecode($image)]->get_content());
        $this->assertStringContainsString('/Book%20_a_bc.html"', $files['index.html'][0]);
    }

    /**
     * Book capability cases.
     *
     * @return array
     */
    public static function book_permission_provider(): array {
        return [['book_read'], ['book_print']];
    }

    /**
     * Book export is not offered without both required capabilities.
     *
     * @param string $fixture Permission fixture.
     */
    #[DataProvider('book_permission_provider')]
    public function test_book_export_requires_module_capabilities(string $fixture): void {
        $this->fixture($fixture);
        $files = $this->export('studentb');
        $this->assertSame(['index.html'], array_values($this->filenames($files)));
        $this->assertStringNotContainsString('PUBLIC-CHAPTER', $this->contents($files));
    }

    /**
     * Calling the Book handler directly must not bypass the selection-page checks.
     */
    public function test_book_handler_checks_permissions_before_collecting_files(): void {
        $this->fixture('book_read');
        $factory = new \local_downloadcenter_factory($this->course, $this->users['studentb']);
        $resources = $factory->get_resources_for_user();
        $resource = array_values(array_filter($resources, fn($section) => !empty($section->res)))[0]->res[0];
        $this->setUser($this->users['studentb']);
        $files = [];
        $this->expectException(\required_capability_exception::class);
        (new \ReflectionMethod($factory, 'handle_book'))->invokeArgs($factory, [$resource, 'book', &$files]);
    }

    /**
     * Group access cases, including the allowed all-groups control.
     *
     * @return array
     */
    public static function group_access_provider(): array {
        return [
            'one group' => ['groups', true, false],
            'no groups' => ['no_groups', false, false],
            'all groups' => ['all_groups', true, true],
        ];
    }

    /**
     * Individual submission exports are restricted to the permitted participants.
     *
     * @param string $fixture Group fixture.
     * @param bool $a Whether A's file is permitted.
     * @param bool $b Whether B's file is permitted.
     */
    #[DataProvider('group_access_provider')]
    public function test_assignment_group_access(string $fixture, bool $a, bool $b): void {
        $this->fixture($fixture);
        $names = $this->filenames($this->export('tutor'));
        $this->assertSame($a, in_array('a-submission.txt', $names));
        $this->assertSame($b, in_array('b-submission.txt', $names));
    }

    /**
     * Group submissions require at least one permitted, enrolled group member.
     */
    public function test_assignment_team_submissions_follow_groups(): void {
        global $DB;
        $this->fixture('groups');
        $assignment = $DB->get_record('assign', ['course' => $this->course->id], '*', MUST_EXIST);
        $DB->set_field('assign', 'teamsubmission', 1, ['id' => $assignment->id]);
        foreach (['studenta' => 'Group A', 'studentb' => 'Group B'] as $username => $groupname) {
            $groupid = $DB->get_field('groups', 'id', ['courseid' => $this->course->id, 'name' => $groupname], MUST_EXIST);
            $submission = $DB->get_record('assign_submission', [
                'assignment' => $assignment->id, 'userid' => $this->users[$username]->id,
            ], '*', MUST_EXIST);
            $submission->userid = 0;
            $submission->groupid = $groupid;
            $DB->update_record('assign_submission', $submission);
        }
        rebuild_course_cache($this->course->id, true);
        $files = $this->export('tutor');
        $this->assertContains('a-submission.txt', $this->filenames($files));
        $this->assertNotContains('b-submission.txt', $this->filenames($files));
        $files = $this->export('studentb');
        $this->assertContains('b-submission.txt', $this->filenames($files));
        $this->assertNotContains('a-submission.txt', $this->filenames($files));
    }

    /**
     * The ordinary student's branch still exports only their own submission.
     */
    public function test_assignment_student_exports_only_own_files(): void {
        $this->fixture('groups');
        $names = $this->filenames($this->export('studentb'));
        $this->assertContains('b-submission.txt', $names);
        $this->assertNotContains('a-submission.txt', $names);
    }

    /**
     * A grader role need not also have the separate viewgrades capability.
     */
    public function test_assignment_grade_capability_preserves_group_restrictions(): void {
        global $DB;
        $this->fixture('groups');
        $assignment = $DB->get_record('assign', ['course' => $this->course->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('assign', $assignment->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
        assign_capability('mod/assign:viewgrades', CAP_PROHIBIT, $roleid, \context_module::instance($cm->id)->id, true);
        $names = $this->filenames($this->export('tutor'));
        $this->assertContains('a-submission.txt', $names);
        $this->assertNotContains('b-submission.txt', $names);
    }

    /**
     * Old submission records do not grant access after the author is unenrolled.
     */
    public function test_assignment_excludes_unenrolled_submitters(): void {
        global $DB;
        $this->fixture('all_groups');
        $instance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($instance, $this->users['studentb']->id);
        $this->assertTrue($DB->record_exists('assign_submission', ['userid' => $this->users['studentb']->id]));
        $names = $this->filenames($this->export('tutor'));
        $this->assertContains('a-submission.txt', $names);
        $this->assertNotContains('b-submission.txt', $names);
    }

    /**
     * Anonymous identifiers remain distinct until identities are revealed.
     */
    public function test_assignment_blind_marking_and_revealed_control(): void {
        global $DB;
        $this->fixture('blind');
        $files = $this->export('tutor');
        $paths = implode("\n", array_keys($files));
        $this->assertStringNotContainsString('Test StudentA', $paths);
        $this->assertStringNotContainsString('Test StudentB', $paths);
        $this->assertCount(2, array_filter($this->filenames($files), fn($name) => $name === 'answer.txt'));
        $this->assertStringContainsString('SUBMISSION-A', $this->contents($files));
        $this->assertStringContainsString('SUBMISSION-B', $this->contents($files));
        $DB->set_field('assign', 'revealidentities', 1, ['course' => $this->course->id]);
        $paths = implode("\n", array_keys($this->export('tutor')));
        $this->assertStringContainsString('Test StudentA', $paths);
        $this->assertStringContainsString('Test StudentB', $paths);
    }

    /**
     * Opening-override cases.
     *
     * @return array
     */
    public static function override_provider(): array {
        return [['user_override'], ['group_override']];
    }

    /**
     * Introductions and all introductory files follow effective dates, with an open control.
     *
     * @param string $fixture Override fixture.
     */
    #[DataProvider('override_provider')]
    public function test_assignment_effective_opening_dates(string $fixture): void {
        global $DB;
        $this->fixture($fixture);
        $assignment = $DB->get_record('assign', ['course' => $this->course->id], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('assign', $assignment->id);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($cm->id)->id, 'component' => 'mod_assign',
            'filearea' => 'intro', 'itemid' => 0, 'filepath' => '/', 'filename' => 'embedded.txt',
        ], 'EMBEDDED-INTRO-FILE');
        $files = $this->export('studentb');
        $this->assertNotContains('assessment.txt', $this->filenames($files));
        $this->assertNotContains('embedded.txt', $this->filenames($files));
        $this->assertNotContains('intro.html', $this->filenames($files));
        $this->assertStringNotContainsString('ASSIGNMENT-DESCRIPTION', $this->contents($files));
        $DB->set_field('assign_overrides', 'allowsubmissionsfromdate', time() - DAYSECS, ['assignid' => $assignment->id]);
        $files = $this->export('studentb');
        $this->assertContains('assessment.txt', $this->filenames($files));
        $this->assertContains('embedded.txt', $this->filenames($files));
        $this->assertStringContainsString('ASSIGNMENT-DESCRIPTION', $this->contents($files));
    }

    /**
     * Submission-only attachments must not suppress an otherwise visible description.
     */
    public function test_assignment_description_is_independent_of_submission_only_attachments(): void {
        global $DB;
        $this->fixture('user_override');
        $DB->set_field('assign', 'alwaysshowdescription', 1, ['course' => $this->course->id]);
        $DB->set_field('assign', 'submissionattachments', 1, ['course' => $this->course->id]);
        $files = $this->export('studentb');
        $this->assertContains('intro.html', $this->filenames($files));
        $this->assertStringContainsString('ASSIGNMENT-DESCRIPTION', $this->contents($files));
        $this->assertNotContains('assessment.txt', $this->filenames($files));
    }

    /**
     * Active-content payloads that should not survive generated-document cleaning.
     *
     * @return array
     */
    public static function html_payload_provider(): array {
        return [
            ['<p id="kept">SAFE</p><script>window.example=1;</script>'],
            ['<p id="kept">SAFE</p><img src="marker.png" onerror="window.example=1">'],
            ['<p id="kept">SAFE</p><a href="javascript:window.example=1">Link</a>'],
        ];
    }

    /**
     * Clean generated bodies, escape document titles and retain ordinary markup.
     *
     * @param string $payload Unsafe body content.
     */
    #[DataProvider('html_payload_provider')]
    public function test_generated_html_removes_active_content_and_escapes_titles(string $payload): void {
        $title = '</title><script>window.exampleTitle=1;</script>';
        $html = \local_downloadcenter_factory::convert_content_to_html_doc($title, $payload);
        $this->assertStringContainsString('<title>' . s($title) . '</title>', $html);
        $this->assertStringContainsString('id="kept"', $html);
        $this->assertStringContainsString('SAFE', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('onerror=', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString("script-src 'none'", $html);
    }
}
