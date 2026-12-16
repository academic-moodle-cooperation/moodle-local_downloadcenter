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

use core_files\archive_writer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Check links and contents against the final ZIP entries after Moodle and ZipStream clean their names.
 *
 * @package    local_downloadcenter
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_downloadcenter_factory::class)]
final class zip_paths_test extends \advanced_testcase {
    /** @var \stdClass Course containing the selected activities. */
    private \stdClass $course;

    /**
     * Create a course for a single export.
     */
    protected function setUp(): void {
        global $CFG, $PAGE;
        parent::setUp();
        require_once($CFG->dirroot . '/local/downloadcenter/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['format' => 'topics', 'numsections' => 1]);
        $PAGE->set_course($this->course);
        $PAGE->set_url('/local/downloadcenter/index.php', ['courseid' => $this->course->id]);
    }

    /**
     * Use the file-backed Moodle ZIP writer so the test can inspect every entry including duplicate names.
     *
     * @param array $options Selected download options.
     * @return array Archive paths mapped to file contents.
     */
    private function export(array $options): array {
        $factory = new \local_downloadcenter_factory($this->course, null);
        $selection = array_fill_keys($options, 1);
        foreach ($factory->get_resources_for_user() as $id => $section) {
            $selection['item_topic_' . $id] = 1;
            foreach ($section->res as $resource) {
                $selection['item_' . $resource->modname . '_' . $resource->instanceid] = 1;
            }
        }
        $factory->parse_form_data((object)$selection);
        $files = (new \ReflectionMethod($factory, 'create_filelist'))->invoke($factory);
        $writer = archive_writer::get_file_writer('export.zip', archive_writer::ZIP_WRITER);
        foreach ($files as $path => $file) {
            if ($file instanceof \stored_file) {
                $writer->add_file_from_stored_file($path, $file);
            } else if (is_array($file)) {
                $writer->add_file_from_string($path, reset($file));
            }
        }
        $writer->finish();

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($writer->get_path_to_zip()));
        $entries = [];
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                $this->assertArrayNotHasKey($name, $entries, 'Duplicate ZIP entry: ' . $name);
                $entries[$name] = $zip->getFromIndex($i);
            }
        } finally {
            $zip->close();
        }
        return $entries;
    }

    /**
     * Read relative links from the HTML, decoding the URL path exactly once.
     *
     * @param string $html Exported document.
     * @param string $query XPath selecting links or image sources.
     * @return string[] Relative file paths.
     */
    private function targets(string $html, string $query): array {
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $paths = [];
        foreach ((new \DOMXPath($document))->query($query) as $attribute) {
            $path = parse_url($attribute->value, PHP_URL_PATH);
            $this->assertIsString($path);
            $paths[] = rawurldecode(str_starts_with($path, './') ? substr($path, 2) : $path);
        }
        return $paths;
    }

    /**
     * Follow each index link and then its embedded image to verify that both belong to the right activity.
     *
     * @param string $first Page title.
     * @param string $second Book title.
     * @param string $filename Shared image name.
     * @param bool $numbered Whether to add sequence prefixes.
     */
    #[DataProvider('document_names_provider')]
    public function test_document_image_targets(string $first, string $second, string $filename, bool $numbered): void {
        $generator = $this->getDataGenerator();
        $base = ['course' => $this->course->id, 'section' => 1];
        $image = '<img src="@@PLUGINFILE@@/nested%20folder/' . rawurlencode($filename) . '" alt="Diagram">';
        $page = $generator->create_module('page', $base + ['name' => $first, 'content' => 'Page marker' . $image]);
        $book = $generator->create_module('book', $base + ['name' => $second]);
        $chapter = $generator->get_plugin_generator('mod_book')->create_chapter([
            'bookid' => $book->id, 'title' => 'Diagram', 'contentformat' => FORMAT_HTML, 'content' => 'Book marker' . $image,
        ]);
        foreach (['page' => $page, 'book' => $book] as $type => $module) {
            get_file_storage()->create_file_from_string([
                'contextid' => \context_module::instance($module->cmid)->id, 'component' => 'mod_' . $type,
                'filearea' => $type === 'page' ? 'content' : 'chapter', 'itemid' => $type === 'page' ? 0 : $chapter->id,
                'filepath' => '/nested folder/', 'filename' => $filename,
            ], $type . ' image');
        }

        $entries = $this->export($numbered ? ['createindex', 'addnumbering'] : ['createindex']);
        $this->assertCount(5, $entries);
        $documents = $this->targets($entries['index.html'], '//a[starts-with(@href, "./")]/@href');
        $this->assertCount(2, $documents);
        foreach (['page', 'book'] as $index => $type) {
            $path = $documents[$index];
            $this->assertArrayHasKey($path, $entries);
            $this->assertStringContainsString(ucfirst($type) . ' marker', $entries[$path]);
            $images = $this->targets($entries[$path], '//img[@alt="Diagram"]/@src');
            $this->assertCount(1, $images);
            $target = dirname($path) . '/' . $images[0];
            $this->assertArrayHasKey($target, $entries);
            $this->assertSame($type . ' image', $entries[$target]);
        }
    }

    /**
     * Activity names and nested image names with different ZIP and URL encoding rules.
     *
     * @return array
     */
    public static function document_names_provider(): array {
        $long = str_repeat('Ä', 35);
        return [
            'question mark and underscore' => ['Topic?', 'Topic_', 'image.png', false],
            'asterisk and question mark' => ['Topic*', 'Topic?', 'map #1.png', false],
            'colon removal' => ['A:B', 'AB', 'map+key.png', false],
            'consecutive wildcards' => ['A**??', 'A____', '圖.png', false],
            'anchor and percent signs' => ['100% #1?', '100% #1_', '100%.png', false],
            'literal escape sequences' => ['A%20B*', 'A B?', 'map%20key.png', false],
            'different middle shortened away' => [$long . 'A' . $long, $long . 'B' . $long, 'image.png', false],
            'identical Unicode titles' => ['日本語', '日本語', 'Überblick #2.png', false],
            'numbered collisions' => ['A?', 'A*', 'figure 1.png', true],
            'numbered reserved characters' => ['#1 + 20%', '#1 + 20%', 'a+b%.png', true],
        ];
    }

    /**
     * Collisions must preserve all three original payloads, with or without the index.
     *
     * @param array $options Enabled download options.
     */
    #[DataProvider('download_options_provider')]
    public function test_resource_options(array $options): void {
        $expected = [];
        foreach (['A?' => 'Notes_.txt', 'A_' => 'Notes?.txt', 'A_1' => 'Notes*.txt'] as $title => $name) {
            $resource = $this->getDataGenerator()->create_module('resource', [
                'course' => $this->course->id, 'section' => 1, 'name' => $title, 'defaultfilename' => $name,
            ]);
            $context = \context_module::instance($resource->cmid);
            $files = get_file_storage()->get_area_files($context->id, 'mod_resource', 'content', 0, 'id', false);
            $expected[] = reset($files)->get_content();
        }
        $entries = $this->export($options);
        if (in_array('createindex', $options)) {
            $paths = $this->targets($entries['index.html'], '//a[starts-with(@href, "./")]/@href');
            unset($entries['index.html']);
            $this->assertSame(array_keys($entries), $paths);
        }
        $this->assertSame($expected, array_values($entries));
        $this->assertCount(3, array_unique($expected));
    }

    /**
     * All combinations of the three download checkboxes.
     *
     * @return array
     */
    public static function download_options_provider(): array {
        return [
            'no options' => [[]],
            'index' => [['createindex']],
            'numbering' => [['addnumbering']],
            'original names' => [['filesrealnames']],
            'numbered index' => [['addnumbering', 'createindex']],
            'indexed original names' => [['filesrealnames', 'createindex']],
            'numbered originals' => [['filesrealnames', 'addnumbering']],
            'all options' => [['filesrealnames', 'addnumbering', 'createindex']],
        ];
    }

    /**
     * An uploaded HTML file and a generated document can have the same final filename.
     *
     * @param string $type Activity generating HTML.
     * @param bool $filefirst Whether the uploaded file precedes the document in the section.
     */
    #[DataProvider('html_order_provider')]
    public function test_uploaded_and_generated_html(string $type, bool $filefirst): void {
        $generator = $this->getDataGenerator();
        $base = ['course' => $this->course->id, 'section' => 1];
        $upload = $base + ['name' => 'Original', 'defaultfilename' => 'Guide_.html'];
        if ($filefirst) {
            $file = $generator->create_module('resource', $upload);
        }
        $document = $generator->create_module($type, $base + ['name' => 'Guide?', 'content' => 'Document marker']);
        if ($type === 'book') {
            $generator->get_plugin_generator('mod_book')->create_chapter([
                'bookid' => $document->id, 'title' => 'Chapter', 'content' => 'Document marker',
            ]);
        }
        if (!$filefirst) {
            $file = $generator->create_module('resource', $upload);
        }
        $context = \context_module::instance($file->cmid);
        $files = get_file_storage()->get_area_files($context->id, 'mod_resource', 'content', 0, 'id', false);
        $entries = $this->export(['filesrealnames', 'createindex']);
        $paths = $this->targets($entries['index.html'], '//a[starts-with(@href, "./")]/@href');
        $this->assertCount(2, array_unique($paths));
        $this->assertSame(reset($files)->get_content(), $entries[$paths[$filefirst ? 0 : 1]]);
        $this->assertStringContainsString('Document marker', $entries[$paths[$filefirst ? 1 : 0]]);
    }

    /**
     * Both course orders must preserve the upload and the generated document.
     *
     * @return array
     */
    public static function html_order_provider(): array {
        return [
            'file before page' => ['page', true],
            'page before file' => ['page', false],
            'file before book' => ['book', true],
            'book before file' => ['book', false],
        ];
    }

    /**
     * A sibling Folder must not replace subsection files, even when both directories have the same cleaned name.
     *
     * @param string $subname Subsection name.
     * @param string $foldername Folder name.
     * @param bool $folderfirst Whether the Folder precedes the subsection.
     * @param array $options Enabled download options.
     */
    #[DataProvider('sibling_names_provider')]
    public function test_subsection_and_folder(string $subname, string $foldername, bool $folderfirst, array $options): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $base = ['course' => $this->course->id, 'section' => 1];
        $createfolder = function () use ($generator, $base, $foldername): void {
            $folder = $generator->create_module('folder', $base + ['name' => $foldername]);
            foreach (['Notes.txt', 'Instructions.html'] as $name) {
                get_file_storage()->create_file_from_string([
                    'contextid' => \context_module::instance($folder->cmid)->id, 'component' => 'mod_folder',
                    'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => $name,
                ], 'Folder ' . $name);
            }
        };
        if ($folderfirst) {
            $createfolder();
        }
        $sub = $generator->create_module('subsection', $base + ['name' => $subname]);
        $section = $DB->get_field('course_sections', 'section', [
            'course' => $this->course->id, 'component' => 'mod_subsection', 'itemid' => $sub->id,
        ], MUST_EXIST);
        $child = ['course' => $this->course->id, 'section' => $section];
        $generator->create_module('page', $child + ['name' => 'Instructions', 'content' => 'Subsection page']);
        $resource = $generator->create_module('resource', $child + ['name' => 'Notes', 'defaultfilename' => 'Notes.txt']);
        $context = \context_module::instance($resource->cmid);
        $files = get_file_storage()->get_area_files($context->id, 'mod_resource', 'content', 0, 'id', false);
        if (!$folderfirst) {
            $createfolder();
        }

        $entries = $this->export($options);
        $index = $entries['index.html'] ?? null;
        unset($entries['index.html']);
        $this->assertCount(4, $entries);
        $this->assertCount(2, array_unique(array_map('dirname', array_keys($entries))));
        $this->assertContains(reset($files)->get_content(), $entries);
        $this->assertContains('Folder Notes.txt', $entries);
        $this->assertContains('Folder Instructions.html', $entries);
        $this->assertStringContainsString('Subsection page', implode('', $entries));
        if (in_array('createindex', $options)) {
            $links = $this->targets($index, '//a[starts-with(@href, "./")]/@href');
            $this->assertEqualsCanonicalizing(array_keys($entries), $links);
            $children = $this->targets($index, '//section[h3]//a/@href');
            $this->assertCount(2, $children);
            $this->assertStringContainsString('Subsection page', $entries[$children[0]]);
            $this->assertSame(reset($files)->get_content(), $entries[$children[1]]);
        }
    }

    /**
     * Cover both activity orders, identical titles, sanitised names and all download options.
     *
     * @return array
     */
    public static function sibling_names_provider(): array {
        $cases = [];
        foreach (self::download_options_provider() as $label => [$options]) {
            $cases[$label] = ['Lab/1', 'Lab1', false, $options];
        }
        $cases['folder first'] = ['Lab/1', 'Lab1', true, ['createindex']];
        $cases['identical'] = ['Lab', 'Lab', false, ['createindex']];
        $cases['wildcards'] = ['Lab_', 'Lab?', false, ['createindex']];
        return $cases;
    }

    /**
     * Identically named participants keep their own uploaded file and online text in the same directory.
     *
     * @param string $first First surname.
     * @param string $second Second surname.
     * @param array $options Enabled download options.
     * @param bool $blind Whether anonymous marking is enabled.
     */
    #[DataProvider('participant_names_provider')]
    public function test_assignment_directories(string $first, string $second, array $options, bool $blind): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $assignment = $generator->create_module('assign', [
            'course' => $this->course->id, 'section' => 1, 'name' => 'Homework', 'blindmarking' => $blind,
            'assignsubmission_onlinetext_enabled' => 1, 'assignsubmission_file_enabled' => 1, 'submissiondrafts' => 0,
            'assignsubmission_file_maxfiles' => 1, 'assignsubmission_file_maxsizebytes' => 1048576,
        ]);
        $context = \context_module::instance($assignment->cmid);
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $this->course->id, 'editingteacher');
        foreach (['A' => $first, 'B' => $second] as $marker => $lastname) {
            $student = $generator->create_user(['firstname' => 'Alex', 'lastname' => $lastname]);
            $generator->enrol_user($student->id, $this->course->id, 'student');
            $generator->get_plugin_generator('mod_assign')->create_submission([
                'cmid' => $assignment->cmid, 'userid' => $student->id, 'onlinetext' => 'Answer ' . $marker,
            ]);
            $submissionid = $DB->get_field('assign_submission', 'id', [
                'assignment' => $assignment->id, 'userid' => $student->id,
            ], MUST_EXIST);
            get_file_storage()->create_file_from_string([
                'contextid' => $context->id, 'component' => 'assignsubmission_file', 'filearea' => 'submission_files',
                'itemid' => $submissionid, 'filepath' => '/', 'filename' => 'report.txt',
            ], $marker);
        }
        $this->setUser($teacher);
        $entries = $this->export($options);
        $reports = array_filter($entries, fn($path) => basename($path) === 'report.txt', ARRAY_FILTER_USE_KEY);
        $this->assertEqualsCanonicalizing(['A', 'B'], array_values($reports));
        $directories = array_map('dirname', array_keys($reports));
        $this->assertCount(2, array_unique(array_map('core_text::strtolower', $directories)));
        foreach ($reports as $path => $marker) {
            $this->assertLessThanOrEqual(64, mb_strlen(basename(dirname($path))));
            $text = dirname($path) . '/' . get_string('onlinetext', 'assignsubmission_onlinetext') . '.html';
            $this->assertStringContainsString('Answer ' . $marker, $entries[$text]);
        }
        if ($blind) {
            $this->assertStringNotContainsString('Alex', implode('', array_keys($entries)) . $entries['index.html']);
        }
        if (in_array('createindex', $options)) {
            $paths = $this->targets($entries['index.html'], '//a[starts-with(@href, "./")]/@href');
            unset($entries['index.html']);
            $this->assertEqualsCanonicalizing(array_keys($entries), $paths);
        }
        $this->setUser($student);
        $own = $this->export($options);
        $this->assertContains('B', $own);
        $this->assertNotContains('A', $own);
        $this->assertStringNotContainsString('Answer A', implode('', $own));
    }

    /**
     * Participant names may collide directly, after shortening or on case-insensitive filesystems.
     *
     * @return array
     */
    public static function participant_names_provider(): array {
        $long = str_repeat('ä', 35);
        return [
            'same name' => ['Smith', 'Smith', ['createindex'], false],
            'numbered' => ['Smith', 'Smith', ['createindex', 'addnumbering', 'filesrealnames'], false],
            'without index' => ['Smith', 'Smith', [], false],
            'wildcards' => ['Smith_', 'Smith?', ['createindex'], false],
            'case' => ['Smith', 'SMITH', ['createindex'], false],
            'shortened' => [$long . 'A' . $long, $long . 'B' . $long, ['createindex'], false],
            'blind' => ['Smith', 'Smith', ['createindex'], true],
        ];
    }
}
