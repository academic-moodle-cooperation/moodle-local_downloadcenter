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
 * Unit tests for locallib.php
 *
 * @package     local_downloadcenter
 * @author      Clemens Marx
 * @copyright   2025 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_downloadcenter_factory::class)]
final class locallib_test extends \advanced_testcase {
    /**
     * Ensure the plugin class under test is available.
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        global $CFG;
        require_once($CFG->dirroot . '/local/downloadcenter/locallib.php');
    }

    /**
     * Helper to create a factory instance with dummy course/user.
     */
    private function make_factory(): \local_downloadcenter_factory {
        $course = (object)['id' => 1, 'format' => 'topics', 'shortname' => 'TST'];
        $user = (object)['id' => 2];
        return new \local_downloadcenter_factory($course, $user);
    }

    /**
     * Invoke the private preprocess_resource_names via reflection.
     *
     * @param array $resources
     * @param bool $addprefixnumbering
     * @return array
     */
    private function call_preprocess(array $resources, bool $addprefixnumbering): array {
        $factory = $this->make_factory();
        /** @var array $result */
        $result = $this->call_private($factory, 'preprocess_resource_names', [$resources, $addprefixnumbering]);
        return $result;
    }

    /**
     * Invoke a private factory method via reflection.
     *
     * @param \local_downloadcenter_factory $factory
     * @param string $method
     * @param array $args
     * @return mixed
     */
    private function call_private(\local_downloadcenter_factory $factory, string $method, array $args = []) {
        $ref = new \ReflectionMethod(\local_downloadcenter_factory::class, $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($factory, $args);
    }

    /**
     * Create a non-subsection resource object.
     *
     * @param string $name
     * @return \stdClass
     */
    private function make_non_sub(string $name): \stdClass {
        return (object) [
            'name' => $name,
            // Explicitly ensure it is treated as non-subsection.
            'issubresource' => false,
        ];
    }

    /**
     * Create a subsection resource object.
     *
     * @param string $name
     * @param string $subname
     * @param int $cmid
     * @return \stdClass
     */
    private function make_sub(string $name, string $subname, int $cmid): \stdClass {
        return (object) [
            'name' => $name,
            'issubresource' => true,
            'subsectionname' => $subname,
            'subsectioncmid' => $cmid,
        ];
    }

    /**
     * No numbering: names are HTML-decoded and non-subsection items remain otherwise untouched.
     */
    public function test_preprocess_no_numbering_decodes_and_leaves_non_subsection(): void {
        $this->resetAfterTest();

        $resources = [
            $this->make_non_sub('Intro &amp; Overview'),
        ];

        $out = $this->call_preprocess($resources, false);

        $this->assertCount(1, $out);
        $this->assertSame('Intro & Overview', $out[0]->name, 'Name should be HTML-decoded.');
        // Non-subsection item should not gain subsection fields.
        $this->assertFalse(property_exists($out[0], 'subsectioncmid'));
        $this->assertFalse(property_exists($out[0], 'subsectionname'));
    }

    /**
     * No numbering: duplicate subsection names should receive numeric suffixes, uniques stay unchanged.
     */
    public function test_preprocess_no_numbering_subsection_duplicates_get_suffix(): void {
        $this->resetAfterTest();

        $r1 = $this->make_sub('Doc &amp; 1', 'Sub', 101);
        $r2 = $this->make_sub('Doc &amp; 2', 'Sub', 102); // Same subsection name, different cmid.
        $r3 = $this->make_sub('Doc &amp; 3', 'Other', 201); // Unique subsection name.

        $out = $this->call_preprocess([$r1, $r2, $r3], false);

        // Names should be HTML-decoded for all items in no-numbering mode.
        $this->assertSame('Doc & 1', $out[0]->name);
        $this->assertSame('Doc & 2', $out[1]->name);
        $this->assertSame('Doc & 3', $out[2]->name);

        // Duplicate subsection name "Sub" becomes Sub1/Sub2 in order of appearance.
        $this->assertSame('Sub1', $out[0]->subsectionname);
        $this->assertSame('Sub2', $out[1]->subsectionname);

        // Unique subsection name remains unchanged.
        $this->assertSame('Other', $out[2]->subsectionname);
    }

    /**
     * Resources in a single subsection share its final directory, even when other names collide.
     */
    public function test_cleaned_subsection_names_reserve_existing_suffixes(): void {
        $resources = $this->call_preprocess([
            $this->make_sub('First', 'x_y', 101),
            $this->make_sub('Second', 'x_y', 101),
            $this->make_sub('Third', 'x?y', 102),
            $this->make_sub('Fourth', 'x_y1', 103),
        ], false);
        $this->assertSame(['x_y2', 'x_y2', 'x_y3', 'x_y1'], array_column($resources, 'subsectionname'));

        $numbered = $this->call_preprocess([
            $this->make_sub('First', 'x?y', 101),
            $this->make_sub('Second', 'x_y', 102),
        ], true);
        $this->assertSame(['1_x_y', '2_x_y'], array_column($numbered, 'subsectionname'));
    }

    /**
     * With numbering: non-subsection items and subsection groups get prefixes as per algorithm.
     */
    public function test_preprocess_with_numbering_prefixes_applied(): void {
        $this->resetAfterTest();

        // 5 resources total => prefix width 1 ("%01d").
        $r1 = $this->make_non_sub('A');
        $r2 = $this->make_sub('Doc1', 'Sub', 10);
        $r3 = $this->make_sub('Doc2', 'Sub', 10); // Same subsection group.
        $r4 = $this->make_sub('Doc3', 'Sub', 20); // New subsection group.
        $r5 = $this->make_non_sub('B');

        $out = $this->call_preprocess([$r1, $r2, $r3, $r4, $r5], true);

        // Expected behavior:
        // r1 (non-sub): name => 1_A, prefixindex => 1.
        $this->assertSame('1_A', $out[0]->name);
        $this->assertSame('1', $out[0]->prefixindex);
        $this->assertFalse(!empty($out[0]->issubresource));

        // First subsection group (cmid=10): group index becomes 2, item indexes 1 then 2.
        $this->assertSame('2_Sub', $out[1]->subsectionname);
        $this->assertSame('1_Doc1', $out[1]->name);
        $this->assertSame('1', $out[1]->prefixindex);

        $this->assertSame('2_Sub', $out[2]->subsectionname);
        $this->assertSame('2_Doc2', $out[2]->name);
        $this->assertSame('2', $out[2]->prefixindex);

        // Second subsection group (cmid=20): next group index 3, first item index 1.
        $this->assertSame('3_Sub', $out[3]->subsectionname);
        $this->assertSame('1_Doc3', $out[3]->name);
        $this->assertSame('1', $out[3]->prefixindex);

        // Final non-subsection: next global index 4.
        $this->assertSame('4_B', $out[4]->name);
        $this->assertSame('4', $out[4]->prefixindex);
    }

    /**
     * Grouped file entries should preserve the relative directory structure.
     */
    public function test_build_index_file_entries_from_paths_preserves_relative_structure(): void {
        $this->resetAfterTest();

        $factory = $this->make_factory();
        $paths = [
            'Topic One/Page.html',
            'Topic One/Subsection A/File A.pdf',
        ];

        $entries = $this->call_private($factory, 'build_index_file_entries_from_paths', [$paths, 'Topic One']);

        $this->assertSame('Page.html', $entries[0]['title']);
        $this->assertSame('./Topic%20One/Page.html', $entries[0]['link']);
        $this->assertTrue($entries[0]['haslink']);

        $this->assertSame('Subsection A', $entries[1]['title']);
        $this->assertFalse($entries[1]['haslink']);
        $this->assertTrue($entries[1]['haschildren']);
        $this->assertTrue($entries[1]['hasentries']);
        $this->assertSame('File A.pdf', $entries[1]['entries'][0]['title']);
        $this->assertSame('./Topic%20One/Subsection%20A/File%20A.pdf', $entries[1]['entries'][0]['link']);
    }

    /**
     * Generated support files for HTML activities should not become table of contents entries.
     */
    public function test_create_index_entry_uses_primary_glossary_html_only(): void {
        $this->resetAfterTest();

        $factory = $this->make_factory();
        $resource = (object) [
            'modname' => 'glossary',
            'name' => 'Glorssary test',
        ];
        $filepaths = [
            'General/New subsection/Glorssary test/Glorssary test.html',
            'General/New subsection/Glorssary test/data/attachment/3/Screenshot.png',
        ];

        $entry = $this->call_private($factory, 'create_index_entry', [
            $resource,
            'General/New subsection/Glorssary test',
            $filepaths,
        ]);

        $this->assertSame('Glorssary test.html', $entry['title']);
        $this->assertSame('./General/New%20subsection/Glorssary%20test/Glorssary%20test.html', $entry['link']);
        $this->assertSame('General/New subsection/Glorssary test/Glorssary test.html', $entry['titleattribute']);
        $this->assertTrue($entry['haslink']);
        $this->assertFalse($entry['haschildren']);
    }

    /**
     * The generated HTML should link to archive files and back to the source course.
     */
    public function test_create_index_html_links_files_and_source_course(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course([
            'fullname' => 'Long Course Name',
            'shortname' => 'SHORT',
        ]);
        $factory = new \local_downloadcenter_factory($course, (object)['id' => 2]);
        $sections = [
            [
                'title' => 'Section One',
                'items' => [
                    [
                        'title' => 'A1',
                        'haslink' => false,
                        'haschildren' => true,
                        'hasentries' => true,
                        'entries' => [
                            [
                                'title' => 'intro.html',
                                'link' => './Section%20One/A1/intro/intro.html',
                                'titleattribute' => 'Section One/A1/intro/intro.html',
                                'haslink' => true,
                                'haschildren' => false,
                            ],
                        ],
                    ],
                    [
                        'title' => 'Page File.html',
                        'link' => './Section%20One/Page%20File.html',
                        'titleattribute' => 'Section One/Page File.html',
                        'haslink' => true,
                        'haschildren' => false,
                    ],
                ],
                'subsections' => [
                    1 => [
                        'title' => 'Sub Section',
                        'items' => [
                            [
                                'title' => 'Doc & Notes.pdf',
                                'link' => './Section%20One/Sub%20Section/Doc%20%26%20Notes.pdf',
                                'titleattribute' => 'Section One/Sub Section/Doc & Notes.pdf',
                                'haslink' => true,
                                'haschildren' => false,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $html = $this->call_private($factory, 'create_index_html', [$sections]);

        $this->assertStringContainsString('Table of contents', $html);
        $this->assertStringContainsString('Long Course Name', $html);
        $this->assertStringContainsString('/course/view.php?id=' . $course->id, $html);
        $this->assertStringContainsString('<h2>Section One</h2>', $html);
        $this->assertStringContainsString('<h3>Sub Section</h3>', $html);
        $this->assertStringContainsString('downloadcenter-index-entry-title">A1</span>', $html);
        $this->assertStringContainsString('href="./Section%20One/A1/intro/intro.html"', $html);
        $this->assertStringContainsString('href="./Section%20One/Page%20File.html"', $html);
        $this->assertStringContainsString('href="./Section%20One/Sub%20Section/Doc%20%26%20Notes.pdf"', $html);
        $this->assertStringNotContainsString('href="./index.html"', $html);
    }

    /**
     * File names retain readable Unicode text and respect the requested character limit.
     *
     * @param string $filename Input name.
     * @param int $maxlength Maximum number of characters.
     * @param string $expected Expected archive name.
     */
    #[DataProvider('filename_provider')]
    public function test_shorten_filename(string $filename, int $maxlength, string $expected): void {
        $this->assertSame($expected, \local_downloadcenter_factory::shorten_filename($filename, $maxlength));
        $this->assertLessThanOrEqual($maxlength, mb_strlen($expected));
    }

    /**
     * File name boundaries and character sets.
     *
     * @return array
     */
    public static function filename_provider(): array {
        return [
            'empty' => ['', 64, ''],
            'short' => ['Lecture notes.pdf', 64, 'Lecture notes.pdf'],
            'slashes' => ['Week 1/Notes.pdf', 64, 'Week 1_Notes.pdf'],
            'at limit' => [str_repeat('a', 64), 64, str_repeat('a', 64)],
            'above limit' => [str_repeat('a', 65), 64, str_repeat('a', 31) . '___' . str_repeat('a', 30)],
            'unicode below limit' => ['Übung 日本語.txt', 64, 'Übung 日本語.txt'],
            'unicode above limit' => [str_repeat('ü', 65), 64, str_repeat('ü', 31) . '___' . str_repeat('ü', 30)],
            'custom limit' => ['abcdefghijklmnop.txt', 12, 'abcde___.txt'],
            'odd limit' => ['abcdefghijklmnop.txt', 13, 'abcde___p.txt'],
            'limit shorter than ellipsis' => ['abcdef', 2, 'ab'],
            'limit equals ellipsis length' => ['abcdef', 3, 'abc'],
            'limit leaves no trailing characters' => ['abcdef', 4, 'a___'],
            'zero limit' => ['abcdef', 0, ''],
        ];
    }

    /**
     * Form selections are intersected with resources in this course and their selected sections.
     *
     * @param array $sections Selected section indices.
     * @param array $activities Selected activity labels.
     * @param array $expected Expected activity labels, in course order.
     */
    #[DataProvider('selection_provider')]
    public function test_parse_form_data_selection(array $sections, array $activities, array $expected): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'topics', 'numsections' => 3]);
        $othercourse = $generator->create_course();
        $records = [];
        foreach (['a' => 1, 'b' => 1, 'c' => 2] as $label => $section) {
            $records[$label] = $generator->create_module('page', [
                'course' => $course->id, 'section' => $section, 'name' => $label,
            ]);
        }
        $records['foreign'] = $generator->create_module('page', ['course' => $othercourse->id]);
        $factory = new \local_downloadcenter_factory($course, null);
        $data = [];
        foreach ($sections as $section) {
            $data['item_topic_' . $section] = 1;
        }
        foreach ($activities as $label) {
            $data['item_page_' . ($label === 'unknown' ? -1 : $records[$label]->id)] = 1;
        }
        // Selecting an ID under an incorrect module type must not select the page.
        $data['item_resource_' . $records['b']->id] = 1;
        $factory->parse_form_data((object)$data);
        $selected = $this->read_property($factory, 'filteredresources');
        $actual = [];
        foreach ($selected as $section) {
            foreach ($section->res as $resource) {
                $actual[] = $resource->instanceid;
            }
        }
        $this->assertSame(array_map(fn($label) => $records[$label]->id, $expected), $actual);
        $nonempty = $this->call_private($factory, 'filter_empty_sections');
        foreach ($nonempty as $section) {
            $this->assertNotEmpty($section->res);
        }
        $this->assertCount(count(array_unique(array_map(
            fn($label) => $label === 'c' ? 2 : 1,
            $expected
        ))), $nonempty);
    }

    /**
     * Empty, partial, cross-course and out-of-order selections.
     *
     * @return array
     */
    public static function selection_provider(): array {
        return [
            'nothing selected' => [[], [], []],
            'activity without parent section' => [[], ['a'], []],
            'section without activities' => [[1], [], []],
            'one of two activities' => [[1], ['a'], ['a']],
            'other section not selected' => [[1], ['a', 'c'], ['a']],
            'empty section' => [[3], ['a'], []],
            'course order rather than POST order' => [[2, 1], ['c', 'b', 'a'], ['a', 'b', 'c']],
            'foreign and unknown IDs ignored' => [[1, 2, 999], ['foreign', 'unknown', 'a'], ['a']],
        ];
    }

    /**
     * All checkbox combinations are stored independently, and absent options reset previous choices.
     *
     * @param bool $createindex Include an index.
     * @param bool $filesrealnames Use source file names.
     * @param bool $addnumbering Add numeric prefixes.
     */
    #[DataProvider('download_options_provider')]
    public function test_parse_form_data_options(bool $createindex, bool $filesrealnames, bool $addnumbering): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $factory = new \local_downloadcenter_factory($course, null);
        $data = array_filter([
            'createindex' => $createindex,
            'filesrealnames' => $filesrealnames,
            'addnumbering' => $addnumbering,
        ]);
        $factory->parse_form_data((object)$data);
        $this->assertSame([
            'createindex' => $createindex,
            'filesrealnames' => $filesrealnames,
            'addnumbering' => $addnumbering,
        ], $this->read_property($factory, 'downloadoptions'));
        $factory->parse_form_data(null);
        $this->assertSame([
            'createindex' => false, 'filesrealnames' => false, 'addnumbering' => false,
        ], $this->read_property($factory, 'downloadoptions'));
        $this->assertSame([], $this->read_property($factory, 'filteredresources'));
    }

    /**
     * Every combination of the three independent checkboxes.
     *
     * @return array
     */
    public static function download_options_provider(): array {
        return [
            'none' => [false, false, false],
            'index' => [true, false, false],
            'original names' => [false, true, false],
            'numbering' => [false, false, true],
            'index and names' => [true, true, false],
            'index and numbering' => [true, false, true],
            'names and numbering' => [false, true, true],
            'all options' => [true, true, true],
        ];
    }

    /**
     * Read factory state where no public query exists, without changing the production API for tests.
     *
     * @param \local_downloadcenter_factory $factory Factory under test.
     * @param string $name Property name.
     * @return mixed
     */
    private function read_property(\local_downloadcenter_factory $factory, string $name): mixed {
        return (new \ReflectionProperty($factory, $name))->getValue($factory);
    }

    /**
     * Populate the state normally produced by the selection form for focused path tests.
     *
     * @param array $sections Selected sections.
     * @param bool $numbering Whether to prefix archive paths.
     * @return \local_downloadcenter_factory
     */
    private function make_selected_factory(array $sections, bool $numbering = false): \local_downloadcenter_factory {
        $factory = $this->make_factory();
        (new \ReflectionProperty($factory, 'filteredresources'))->setValue($factory, $sections);
        (new \ReflectionProperty($factory, 'downloadoptions'))->setValue($factory, [
            'createindex' => true, 'filesrealnames' => false, 'addnumbering' => $numbering,
        ]);
        return $factory;
    }

    /**
     * Duplicate section titles remain distinct, empty sections disappear, and activity order is preserved.
     *
     * @param bool $numbering Prefix sections with numbers.
     * @param array $expected Expected archive directories.
     */
    #[DataProvider('section_paths_provider')]
    public function test_section_paths(bool $numbering, array $expected): void {
        $first = $this->make_non_sub('First');
        $second = $this->make_non_sub('Second');
        $third = $this->make_non_sub('Third');
        $factory = $this->make_selected_factory([
            (object)['title' => 'Materials', 'res' => [$first, $second]],
            (object)['title' => 'Empty', 'res' => []],
            (object)['title' => 'Materials', 'res' => [$third]],
            (object)['title' => 'Übungen &amp; Lösungen', 'res' => [$first]],
        ], $numbering);
        $paths = $this->call_private($factory, 'section_pathnames');
        $this->assertSame($expected, array_keys($paths));
        $this->assertSame([[$first, $second], [$third], [$first]], array_values($paths));
    }

    /**
     * Distinct paths with and without numbering.
     *
     * @return array
     */
    public static function section_paths_provider(): array {
        return [
            'without numbering' => [false, ['Materials1', 'Materials2', 'Übungen  Lösungen']],
            'with numbering' => [true, ['1_Materials', '2_Materials', '3_Übungen  Lösungen']],
        ];
    }

    /**
     * Numbering remains naturally sortable beyond nine selected sections and activities.
     */
    public function test_numbering_pads_sections_and_activities(): void {
        $sections = [];
        $resources = [];
        for ($i = 1; $i <= 12; $i++) {
            $resource = $this->make_non_sub('Handout');
            $resources[] = $resource;
            $sections[] = (object)['title' => 'Materials', 'res' => [$resource]];
        }
        $factory = $this->make_selected_factory($sections, true);
        $paths = $this->call_private($factory, 'section_pathnames');
        $this->assertSame('01_Materials', array_key_first($paths));
        $this->assertSame('12_Materials', array_key_last($paths));
        $this->assertCount(12, $paths);
        $named = $this->call_private($factory, 'preprocess_resource_names', [$resources, true]);
        $this->assertSame('01_Handout', $named[0]->name);
        $this->assertSame('12_Handout', $named[11]->name);
    }

    /**
     * Subsection resources are flattened at their course position with their original parent metadata.
     */
    public function test_course_subsections_preserve_order_and_parentage(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['format' => 'topics', 'numsections' => 2]);
        $before = $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Before']);
        $expected = [$before->cmid];
        $parents = [];
        foreach (['Reading', 'Reading', 'Empty subsection'] as $name) {
            $subsection = $generator->create_module('subsection', [
                'course' => $course->id, 'section' => 1, 'name' => $name,
            ]);
            if ($name === 'Empty subsection') {
                continue;
            }
            $section = $DB->get_record('course_sections', [
                'course' => $course->id, 'component' => 'mod_subsection', 'itemid' => $subsection->id,
            ], '*', MUST_EXIST);
            foreach (['First', 'Second'] as $title) {
                $page = $generator->create_module('page', [
                    'course' => $course->id, 'section' => $section->section, 'name' => $title,
                ]);
                $expected[] = $page->cmid;
                $parents[$page->cmid] = $subsection->cmid;
            }
        }
        $after = $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'After']);
        $expected[] = $after->cmid;
        $factory = new \local_downloadcenter_factory($course, null);
        $sections = $factory->get_resources_for_user();
        $this->assertCount(3, $sections, 'Delegated sections must not appear again as top-level sections.');
        $this->assertSame($expected, array_map('intval', array_column($sections[1]->res, 'cmid')));
        $this->assertSame([], $sections[2]->res);
        foreach ($sections[1]->res as $resource) {
            if (isset($parents[$resource->cmid])) {
                $this->assertTrue($factory->is_subsection_resource($resource));
                $this->assertSame((int)$parents[$resource->cmid], (int)$resource->subsectioncmid);
                $this->assertSame('Reading', $resource->subsectionname);
            } else {
                $this->assertFalse($factory->is_subsection_resource($resource));
            }
        }
    }

    /**
     * Create a file resource with known content and a lower-priority supporting file.
     *
     * @param \stdClass $course Course record.
     * @param string $name Activity title.
     * @param string $filename Source file name.
     * @param string $content Main file content.
     * @return \stdClass Activity record.
     */
    private function create_file_resource(\stdClass $course, string $name, string $filename, string $content): \stdClass {
        $resource = $this->getDataGenerator()->create_module('resource', [
            'course' => $course->id, 'section' => 1, 'name' => $name, 'defaultfilename' => $filename,
        ]);
        $fs = get_file_storage();
        $context = \context_module::instance($resource->cmid);
        $fs->delete_area_files($context->id, 'mod_resource', 'content');
        foreach ([$filename => [$content, 1], 'support.txt' => ['Supporting file', 0]] as $file => [$text, $sortorder]) {
            $fs->create_file_from_string([
                'contextid' => $context->id, 'component' => 'mod_resource', 'filearea' => 'content',
                'itemid' => 0, 'filepath' => '/', 'filename' => $file, 'sortorder' => $sortorder,
            ], $text);
        }
        return $resource;
    }

    /**
     * File processing uses the chosen naming options and retains the main file's exact contents.
     *
     * @param bool $original Use the original source name.
     * @param bool $numbering Add prefixes.
     * @param bool $subsection Place the resource inside a subsection.
     * @param string $expected Expected file path.
     */
    #[DataProvider('resource_paths_provider')]
    public function test_resource_file_paths(bool $original, bool $numbering, bool $subsection, string $expected): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['format' => 'topics', 'numsections' => 1]);
        $record = $this->create_file_resource($course, 'Handout', 'original.pdf', 'Main PDF contents');
        $factory = new \local_downloadcenter_factory($course, null);
        $factory->parse_form_data((object)array_filter([
            'item_topic_1' => 1, 'item_resource_' . $record->id => 1,
            'filesrealnames' => $original, 'addnumbering' => $numbering,
        ]));
        $selected = $this->read_property($factory, 'filteredresources')[1]->res;
        if ($subsection) {
            $selected[0]->issubresource = true;
            $selected[0]->subsectionname = 'Reading';
            $selected[0]->subsectioncmid = 123;
        }
        $resource = $this->call_private($factory, 'preprocess_resource_names', [$selected, $numbering])[0];
        $base = $numbering ? '1_Materials' : 'Materials';
        $resdir = $base . ($subsection ? '/' . $resource->subsectionname : '') . '/' . $resource->name;
        $filelist = [$resdir => null];
        $this->call_private($factory, 'handle_resource', [$resource, $resdir, &$filelist, $base]);
        $this->assertSame([$expected], array_keys($filelist));
        $this->assertInstanceOf(\stored_file::class, $filelist[$expected]);
        $this->assertSame('Main PDF contents', $filelist[$expected]->get_content());
    }

    /**
     * Naming options for ordinary files and files in subsections.
     *
     * @return array
     */
    public static function resource_paths_provider(): array {
        return [
            'activity name' => [false, false, false, 'Materials/Handout.pdf'],
            'original name' => [true, false, false, 'Materials/original.pdf'],
            'numbered activity' => [false, true, false, '1_Materials/1_Handout.pdf'],
            'numbered original' => [true, true, false, '1_Materials/1_original.pdf'],
            'subsection activity' => [false, false, true, 'Materials/Reading/Handout.pdf'],
            'subsection original' => [true, false, true, 'Materials/Reading/original.pdf'],
            'numbered subsection activity' => [false, true, true, '1_Materials/1_Reading/1_Handout.pdf'],
            'numbered subsection original' => [true, true, true, '1_Materials/1_Reading/1_original.pdf'],
        ];
    }

    /**
     * Equal source file names from different activities do not replace one another.
     */
    public function test_resource_file_collisions_preserve_all_contents(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['format' => 'topics', 'numsections' => 1]);
        $data = ['item_topic_1' => 1, 'filesrealnames' => 1];
        foreach (['First', 'Second', 'Third'] as $name) {
            $record = $this->create_file_resource($course, $name, 'handout.pdf', $name . ' contents');
            $data['item_resource_' . $record->id] = 1;
        }
        $factory = new \local_downloadcenter_factory($course, null);
        $factory->parse_form_data((object)$data);
        $filelist = [];
        foreach ($this->read_property($factory, 'filteredresources')[1]->res as $resource) {
            $this->call_private($factory, 'handle_resource', [$resource, 'Materials/' . $resource->name, &$filelist, 'Materials']);
        }
        $this->assertSame(['Materials/handout.pdf', 'Materials/handout_1.pdf', 'Materials/handout_2.pdf'], array_keys($filelist));
        $this->assertSame(['First contents', 'Second contents', 'Third contents'], array_map(
            fn($file) => $file->get_content(),
            array_values($filelist)
        ));
    }

    /**
     * The original file names must be distinct after ZIP cleaning and each file must appear in the index.
     */
    public function test_cleaned_original_filenames_keep_contents_and_links(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['format' => 'topics', 'numsections' => 1]);
        $selection = ['item_topic_1' => 1, 'filesrealnames' => 1, 'createindex' => 1];
        foreach (['Pair_.txt' => 'First', 'Pair?.txt' => 'Second'] as $name => $contents) {
            $file = $this->create_file_resource($course, $contents, $name, $contents);
            $selection['item_resource_' . $file->id] = 1;
        }
        $file = $this->create_file_resource($course, 'Notes.txt', 'Notes.txt', 'Third');
        $selection['item_resource_' . $file->id] = 1;
        $factory = new \local_downloadcenter_factory($course, null);
        $factory->parse_form_data((object)$selection);
        $files = $this->call_private($factory, 'create_filelist');
        $stored = array_filter($files, fn($file) => $file instanceof \stored_file);
        $this->assertSame(['First', 'Second', 'Third'], array_values(array_map(fn($file) => $file->get_content(), $stored)));
        $names = array_map('basename', array_keys($stored));
        $this->assertSame(['Pair_.txt', 'Pair__1.txt', 'Notes.txt'], $names);
        foreach (array_keys($stored) as $path) {
            $href = implode('/', array_map('rawurlencode', explode('/', $path)));
            $this->assertStringContainsString('href="./' . $href . '"', $files['index.html'][0]);
        }
    }

    /**
     * Duplicate activities are numbered from one while keeping all file contents.
     */
    public function test_activity_directory_collisions_preserve_contents(): void {
        $factory = $this->make_factory();
        $filelist = ['Materials/Other/keep.txt' => ['Unrelated']];
        $resources = [];
        foreach (['First', 'Second', 'Third'] as $content) {
            $resources[] = (object)['name' => 'Folder', 'content' => $content];
        }
        foreach ($this->call_private($factory, 'activity_paths', ['Materials', $resources, false, &$filelist]) as $path => $res) {
            $filelist[$path . '/note.txt'] = [$res->content];
        }
        $this->assertSame([
            'Materials/Other/keep.txt' => ['Unrelated'],
            'Materials/Folder1/note.txt' => ['First'],
            'Materials/Folder2/note.txt' => ['Second'],
            'Materials/Folder3/note.txt' => ['Third'],
        ], $filelist);
    }

    /**
     * Folder traversal retains nested paths, repeated leaf names, Unicode and empty files.
     */
    public function test_folder_contents_preserve_paths_and_file_data(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $folder = $this->getDataGenerator()->create_module('folder', ['course' => $course->id]);
        $context = \context_module::instance($folder->cmid);
        $fs = get_file_storage();
        $expected = [
            'Materials/note.txt' => 'Root note',
            'Materials/Übungen/note.txt' => 'Nested note',
            'Materials/Übungen/Week 2/日本語.txt' => 'Unicode content',
            'Materials/empty.txt' => '',
        ];
        foreach ($expected as $path => $content) {
            $relative = substr($path, strlen('Materials'));
            $fs->create_file_from_string([
                'contextid' => $context->id, 'component' => 'mod_folder', 'filearea' => 'content', 'itemid' => 0,
                'filepath' => dirname($relative) . '/', 'filename' => basename($relative),
            ], $content);
        }
        $fs->create_directory($context->id, 'mod_folder', 'content', 0, '/Empty directory/');
        $filelist = [];
        $factory = new \local_downloadcenter_factory($course, null);
        $tree = $fs->get_area_tree($context->id, 'mod_folder', 'content', 0);
        $this->call_private($factory, 'add_folder_contents', [&$filelist, $tree, 'Materials']);
        $actual = array_map(fn($file) => $file->get_content(), $filelist);
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
        $this->assertNotContains(null, $filelist);
    }

    /**
     * A folder must not lose files when ZipStream replaces wildcard characters.
     *
     * @param array $folder Nested files and directories.
     * @param array $expected Exported paths and their original contents.
     */
    #[DataProvider('folder_collisions_provider')]
    public function test_cleaned_folder_filenames_remain_distinct(array $folder, array $expected): void {
        $files = [];
        $this->call_private($this->make_factory(), 'add_folder_contents', [&$files, $folder, 'Materials']);
        $this->assertSame($expected, $files);
    }

    /**
     * Folder name collisions are local to each directory.
     *
     * @return array
     */
    public static function folder_collisions_provider(): array {
        return [
            'wildcard and underscore' => [
                ['files' => ['Pair_.txt' => 'First', 'Pair?.txt' => 'Second']],
                ['Materials/Pair_.txt' => 'First', 'Materials/1_Pair_.txt' => 'Second'],
            ],
            'existing prefix and two wildcards' => [
                ['files' => ['1_圖_.png' => 'A', '圖?.png' => 'B', '圖*.png' => 'C', '圖_.png' => 'D']],
                ['Materials/1_圖_.png' => 'A', 'Materials/圖_.png' => 'B',
                    'Materials/2_圖_.png' => 'C', 'Materials/3_圖_.png' => 'D'],
            ],
            'directory and extensionless file' => [
                ['subdirs' => ['A?' => ['files' => ['B' => 'First']]], 'files' => ['A_' => 'Second']],
                ['Materials/A_/B' => 'First', 'Materials/1_A_' => 'Second'],
            ],
            'sibling directories with colliding children' => [
                [
                    'subdirs' => [
                        'A*' => ['files' => ['x_' => 'First', 'x?' => 'Second']],
                        'A?' => ['files' => ['x*' => 'Third', 'x_' => 'Fourth']],
                    ],
                    'files' => [],
                ],
                [
                    'Materials/A_/x_' => 'First', 'Materials/A_/1_x_' => 'Second',
                    'Materials/1_A_/x_' => 'Third', 'Materials/1_A_/1_x_' => 'Fourth',
                ],
            ],
            'literal escape and wildcard' => [
                ['files' => ['a%3F.txt' => 'First', 'a?.txt' => 'Second']],
                ['Materials/a%3F.txt' => 'First', 'Materials/a_.txt' => 'Second'],
            ],
        ];
    }

    /**
     * Index entries encode path segments without losing the original display name.
     *
     * @param string $path Archive path.
     * @param string $href Expected relative URL.
     */
    #[DataProvider('index_path_provider')]
    public function test_index_links_encode_special_characters(string $path, string $href): void {
        $factory = $this->make_factory();
        $entry = $this->call_private($factory, 'create_index_entry', [
            (object)['modname' => 'resource', 'name' => 'Handout'], 'Materials/Handout', [$path],
        ]);
        $this->assertSame($href, $entry['link']);
        $this->assertSame(basename($path), $entry['title']);
        $this->assertSame(rawurldecode(substr($href, 2)), $entry['titleattribute']);
    }

    /**
     * URL-reserved characters and non-ASCII file names.
     *
     * @return array
     */
    public static function index_path_provider(): array {
        return [
            'spaces' => ['Week 1/My notes.txt', './Week%201/My%20notes.txt'],
            'ampersand' => ['Materials/A&B.txt', './Materials/AB.txt'],
            'section with wildcards' => ['ab_cd*e?fgij/Notes.txt', './ab_cd_e_fgij/Notes.txt'],
            'team submission' => ['Submissions/Group: Team A/Work.txt', './Submissions/Group%20Team%20A/Work.txt'],
            'hash' => ['Materials/Notes#1.txt', './Materials/Notes%231.txt'],
            'percent' => ['Materials/100%.txt', './Materials/100%25.txt'],
            'plus' => ['Materials/A+B.txt', './Materials/A%2BB.txt'],
            'unicode' => ['Übungen/日本語.txt', './%C3%9Cbungen/%E6%97%A5%E6%9C%AC%E8%AA%9E.txt'],
            'already percent encoded name' => ['Materials/A%20B.txt', './Materials/A%2520B.txt'],
            'repeated separators' => ['///Week///A?/B.txt', './Week/A_/B.txt'],
            'mixed separators' => ['Week\\A*/B.txt', './Week/A_/B.txt'],
            'consecutive wildcards' => ['A*?**/B??.txt', './A____/B__.txt'],
            'literal encoded wildcards' => ['A%3F/%2A.txt', './A%253F/%252A.txt'],
            'literal encoded slash' => ['A%2FB/50%25.txt', './A%252FB/50%2525.txt'],
            'team with punctuation' => ["Group: O'Neil #2/A+B?.txt", './Group%20ONeil%20%232/A%2BB_.txt'],
            'quotes and brackets' => ['A<1>|B/"notes".txt', './A1B/notes.txt'],
            'nested Unicode' => ['Ü?/図/50% #1.txt', './%C3%9C_/%E5%9B%B3/50%25%20%231.txt'],
        ];
    }

    /**
     * Each resource type exposes useful main documents or grouped downloads in the index.
     *
     * @param string $modname Resource type.
     * @param array $paths Generated archive files.
     * @param array $expectedpaths Files that should be linked.
     * @param bool $grouped Whether an activity heading is required.
     */
    #[DataProvider('index_entries_provider')]
    public function test_index_entry_file_selection(string $modname, array $paths, array $expectedpaths, bool $grouped): void {
        $factory = $this->make_factory();
        $entry = $this->call_private($factory, 'create_index_entry', [
            (object)['modname' => $modname, 'name' => 'Activity'], 'Materials/Activity', $paths,
        ]);
        if (!$expectedpaths) {
            $this->assertNull($entry);
            return;
        }
        $this->assertSame($grouped, $entry['haschildren']);
        $this->assertSame(!$grouped, $entry['haslink']);
        $this->assertSame($expectedpaths, $this->index_link_paths([$entry]));
        if ($grouped) {
            $this->assertSame('Activity', $entry['title']);
            $this->assertTrue($entry['hasentries']);
        }
    }

    /**
     * Index cases beyond the existing glossary main-document regression.
     *
     * @return array
     */
    public static function index_entries_provider(): array {
        return [
            'empty' => ['folder', [], [], false],
            'single file' => ['resource', ['Materials/Activity.pdf'], ['Materials/Activity.pdf'], false],
            'folder with one file' => ['folder', ['Materials/Activity/a.txt'], ['Materials/Activity/a.txt'], true],
            'nested folder' => ['folder', ['Materials/Activity/nested/b.txt', 'Materials/Activity/a.txt'],
                ['Materials/Activity/a.txt', 'Materials/Activity/nested/b.txt'], true],
            'page main file' => ['page', ['Materials/Activity/image.png', 'Materials/Activity.html'],
                ['Materials/Activity.html'], false],
            'page without generated main file' => ['page', ['Materials/Activity/part.htm', 'Materials/Activity/image.png'],
                ['Materials/Activity/part.htm'], false],
            'page without HTML' => ['page', ['Materials/Activity/image.png'], [], false],
            'multiple HTML documents' => ['etherpadlite', ['Materials/Activity/b.html', 'Materials/Activity/a.html',
                'Materials/Activity/image.png'], ['Materials/Activity/a.html', 'Materials/Activity/b.html'], true],
        ];
    }

    /**
     * Collect linked archive paths from nested index entries.
     *
     * @param array $entries Renderable index entries.
     * @return array
     */
    private function index_link_paths(array $entries): array {
        $paths = [];
        foreach ($entries as $entry) {
            if (!empty($entry['haslink'])) {
                $paths[] = $entry['titleattribute'];
            }
            if (!empty($entry['entries'])) {
                $paths = array_merge($paths, $this->index_link_paths($entry['entries']));
            }
        }
        return $paths;
    }

    /**
     * Index collection ignores old files and directory placeholders and naturally sorts new files.
     */
    public function test_index_collects_only_new_files(): void {
        $this->resetAfterTest();
        $fs = get_file_storage();
        $file = $fs->create_file_from_string([
            'contextid' => \context_system::instance()->id, 'component' => 'local_downloadcenter',
            'filearea' => 'test', 'itemid' => 0, 'filepath' => '/', 'filename' => 'file.txt',
        ], 'Stored file');
        $filelist = [
            'Materials/old.txt' => ['Old'],
            'Materials/directory' => null,
            'Materials/File10.txt' => ['Generated'],
            'Materials/File2.txt' => $file,
            'Materials/File3.txt' => '/temporary/file.txt',
        ];
        $paths = $this->call_private($this->make_factory(), 'get_added_file_paths', [['Materials/old.txt'], $filelist]);
        $this->assertSame(['Materials/File2.txt', 'Materials/File3.txt', 'Materials/File10.txt'], $paths);
    }

    /**
     * Rendered index links resolve to their archive paths, including nested and Unicode names.
     */
    public function test_rendered_index_links_resolve_to_archive_paths(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Course & notes', 'shortname' => 'INDEX']);
        $factory = new \local_downloadcenter_factory($course, null);
        $paths = ['Materials/Übung A&B #1.txt', 'Materials/Week 2/A+B%.txt'];
        $entry = $this->call_private($factory, 'create_index_entry', [
            (object)['modname' => 'folder', 'name' => 'Reading & practice'], 'Materials', $paths,
        ]);
        $html = $this->call_private($factory, 'create_index_html', [[[
            'title' => 'Materials & exercises', 'items' => [$entry], 'subsections' => [],
        ]]]);
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $links = [];
        foreach ($xpath->query('//a[starts-with(@href, "./")]') as $link) {
            $links[] = rawurldecode(substr($link->getAttribute('href'), 2));
        }
        $this->assertSame(['Materials/Übung AB #1.txt', 'Materials/Week 2/A+B%.txt'], $links);
        $this->assertSame('Materials & exercises', $xpath->query('//h2')->item(0)->textContent);
        $this->assertStringContainsString('Reading &amp; practice', $html);
    }

    /**
     * An empty index provides a useful message instead of empty section headings or archive links.
     */
    public function test_empty_index_has_no_archive_links(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $factory = new \local_downloadcenter_factory($course, null);
        $html = $this->call_private($factory, 'create_index_html', [[]]);
        $this->assertStringContainsString(get_string('index:nofiles', 'local_downloadcenter'), $html);
        $this->assertStringNotContainsString('href="./', $html);
        $this->assertStringNotContainsString('<h2>', $html);
    }

    /**
     * Course metadata remains readable after the index template escapes its output.
     */
    public function test_index_course_names_are_not_double_encoded(): void {
        global $SITE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $SITE->fullname = 'Site & learning';
        $course = $this->getDataGenerator()->create_course([
            'fullname' => 'Course & notes', 'shortname' => 'A&B',
        ]);
        $factory = new \local_downloadcenter_factory($course, null);
        $html = $this->call_private($factory, 'create_index_html', [[]]);
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame('Course & notes', $xpath->query('//h1/a')->item(0)->textContent);
        $this->assertSame('A&B', $xpath->query('//p[@class="downloadcenter-index-shortname"]')->item(0)->textContent);
        $this->assertSame('Site & learning', $xpath->query('//div[@class="downloadcenter-index-site"]/a')->item(0)->textContent);
        $this->assertSame('Course & notes', $xpath->query('//p[@class="downloadcenter-index-summary"]/a')->item(0)->textContent);
        $this->assertSame('Table of contents: Course & notes', $xpath->query('//title')->item(0)->textContent);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * Different section titles which clean to the same directory must keep both sets of resources.
     */
    public function test_section_paths_disambiguate_cleaned_titles(): void {
        $first = $this->make_non_sub('First');
        $second = $this->make_non_sub('Second');
        $factory = $this->make_selected_factory([
            (object)['title' => 'A&amp;B', 'res' => [$first]],
            (object)['title' => 'AB', 'res' => [$second]],
        ]);
        $this->assertSame([
            'AB1' => [$first], 'AB2' => [$second],
        ], $this->call_private($factory, 'section_pathnames'));
    }

    /**
     * Cleaned section names and generated suffixes must preserve all selected resources in order.
     *
     * @param array $names Section and subsection titles.
     * @param array $expected Expected directory names.
     */
    #[DataProvider('numbered_activity_names_provider')]
    public function test_cleaned_section_names_reserve_existing_suffixes(array $names, array $expected): void {
        $sections = [];
        $subsections = [];
        foreach ($names as $index => $title) {
            $sections[] = (object)['title' => $title, 'res' => [$this->make_non_sub('Item ' . $index)]];
            $subsections[] = $this->make_sub('Item ' . $index, $title, 100 + $index);
        }
        $paths = $this->call_private($this->make_selected_factory($sections), 'section_pathnames');
        $this->assertSame($expected, array_keys($paths));
        $this->assertSame(array_column($sections, 'res'), array_values($paths));
        $this->assertSame($expected, array_column($this->call_preprocess($subsections, false), 'subsectionname'));
    }

    /**
     * Shortening section titles must not discard a section or its distinguishing suffix.
     *
     * @param int $count Number of titles that shorten to the same name.
     */
    #[DataProvider('suffix_width_provider')]
    public function test_cleaned_long_section_names_stay_distinct(int $count): void {
        $sections = [];
        foreach (range(1, $count) as $label) {
            $title = str_repeat('ä', 40) . $label . str_repeat('図', 40);
            $sections[] = (object)['title' => $title, 'res' => [$this->make_non_sub($label)]];
        }
        $paths = $this->call_private($this->make_selected_factory($sections), 'section_pathnames');
        $this->assertSame(array_column($sections, 'res'), array_values($paths));
        foreach (array_keys($paths) as $index => $path) {
            $this->assertSame(64, mb_strlen($path));
            $this->assertStringEndsWith((string)($index + 1), $path);
        }
    }

    /**
     * Exercise changes in the number of characters needed for the suffix.
     *
     * @return array
     */
    public static function suffix_width_provider(): array {
        return [[2], [10], [100]];
    }

    /**
     * Renaming a duplicate activity must not rename another activity with a longer matching prefix.
     */
    public function test_activity_directory_collisions_leave_similar_names_unchanged(): void {
        $factory = $this->make_factory();
        $filelist = [];
        $resources = [
            $this->make_non_sub('Folder'), $this->make_non_sub('Folder notes'),
            $this->make_sub('Folder', 'Sub', 101), $this->make_non_sub('Folder'),
        ];
        $paths = $this->call_private($factory, 'activity_paths', ['Materials', $resources, false, &$filelist]);
        $this->assertSame([
            'Materials/Folder1', 'Materials/Folder notes', 'Materials/Sub/Folder', 'Materials/Folder2',
        ], array_keys(iterator_to_array($paths)));
    }

    /**
     * Long distinct folder file names must not overwrite one another when shortened.
     *
     * @param bool $directories Whether the collision affects directory names rather than file names.
     * @param int $count Number of colliding names, including more than nine to exercise prefix length changes.
     */
    #[DataProvider('folder_name_collisions_provider')]
    public function test_folder_contents_preserve_files_after_shortening_names(bool $directories, int $count): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $folder = $this->getDataGenerator()->create_module('folder', ['course' => $course->id]);
        $context = \context_module::instance($folder->cmid);
        $fs = get_file_storage();
        $expected = [];
        for ($i = 1; $i <= $count; $i++) {
            $middle = sprintf('%02d', $i);
            $content = 'Content ' . $middle;
            $expected[] = $content;
            $longname = str_repeat('a', 35) . $middle . str_repeat('z', 35);
            $fs->create_file_from_string([
                'contextid' => $context->id, 'component' => 'mod_folder', 'filearea' => 'content', 'itemid' => 0,
                'filepath' => $directories ? '/' . $longname . '/' : '/',
                'filename' => $directories ? 'note.txt' : $longname . '.txt',
            ], $content);
        }
        $factory = new \local_downloadcenter_factory($course, null);
        $filelist = [];
        $tree = $fs->get_area_tree($context->id, 'mod_folder', 'content', 0);
        $this->call_private($factory, 'add_folder_contents', [&$filelist, $tree, 'Materials']);
        $this->assertCount($count, $filelist);
        foreach (array_keys($filelist) as $path) {
            foreach (explode('/', $path) as $name) {
                $this->assertLessThanOrEqual(64, mb_strlen($name));
            }
            $this->assertStringEndsWith('.txt', $path);
        }
        $contents = array_values(array_map(fn($file) => $file->get_content(), $filelist));
        sort($contents);
        $this->assertSame($expected, $contents);
    }

    /**
     * Both file and directory name shortening must preserve distinct source files.
     *
     * @return array
     */
    public static function folder_name_collisions_provider(): array {
        return [
            'long file names' => [false, 2],
            'long directory names' => [true, 2],
            'twelve long file names' => [false, 12],
            'twelve long directory names' => [true, 12],
        ];
    }

    /**
     * Gallery exports validate image bytes, not just the extension or declared MIME type.
     *
     * @param string $source Core image fixture, or a special non-image value.
     * @param string $mimetype Declared MIME type.
     * @param bool $expected Whether the file is exported.
     */
    #[DataProvider('gallery_image_provider')]
    public function test_lightboxgallery_validates_images(string $source, string $mimetype, bool $expected): void {
        global $CFG;
        $this->resetAfterTest();
        $content = match ($source) {
            'empty' => '',
            'text' => 'This is not an image',
            default => file_get_contents($CFG->libdir . '/filestorage/tests/fixtures/' . $source),
        };
        $context = \context_system::instance();
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_lightboxgallery', 'filearea' => 'gallery_images',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'image.png', 'mimetype' => $mimetype,
        ], $content);
        $filelist = [];
        $this->call_private($this->make_factory(), 'handle_lightboxgallery', [
            (object)['context' => $context], 'Materials/Gallery', &$filelist,
        ]);
        if ($expected) {
            $this->assertSame(['Materials/Gallery/image.png'], array_keys($filelist));
            $this->assertSame((int)$file->get_id(), (int)$filelist['Materials/Gallery/image.png']->get_id());
            $this->assertSame($content, $filelist['Materials/Gallery/image.png']->get_content());
        } else {
            $this->assertSame([], $filelist);
        }
    }

    /**
     * Valid images, corrupt content, empty files and mismatched MIME declarations.
     *
     * @return array
     */
    public static function gallery_image_provider(): array {
        return [
            'PNG' => ['testimage.png', 'image/png', true],
            'JPEG' => ['testimage.jpg', 'image/jpeg', true],
            'false image extension' => ['text', 'image/png', false],
            'empty image' => ['empty', 'image/png', false],
            'wrong image MIME type' => ['testimage.png', 'image/jpeg', false],
            'non-image MIME type' => ['testimage.png', 'text/plain', false],
        ];
    }

    /**
     * Only this gallery's file area is exported; original bytes survive naming and path handling.
     */
    public function test_lightboxgallery_file_area_and_names(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $fs = get_file_storage();
        $content = file_get_contents($CFG->libdir . '/filestorage/tests/fixtures/testimage.png');
        $names = ['Übung.png', str_repeat('a', 70) . '.png'];
        foreach ($names as $name) {
            $fs->create_file_from_string([
                'contextid' => $context->id, 'component' => 'mod_lightboxgallery', 'filearea' => 'gallery_images',
                'itemid' => 0, 'filepath' => '/nested/', 'filename' => $name, 'mimetype' => 'image/png',
            ], $content);
        }
        foreach ([[$context->id, 'intro'], [\context_system::instance()->id, 'gallery_images']] as [$contextid, $area]) {
            $fs->create_file_from_string([
                'contextid' => $contextid, 'component' => 'mod_lightboxgallery', 'filearea' => $area,
                'itemid' => 0, 'filepath' => '/', 'filename' => 'excluded.png', 'mimetype' => 'image/png',
            ], $content);
        }
        $filelist = [];
        $this->call_private($this->make_factory(), 'handle_lightboxgallery', [
            (object)['context' => $context], 'Materials/Gallery', &$filelist,
        ]);
        $this->assertCount(2, $filelist);
        $this->assertArrayHasKey('Materials/Gallery/Übung.png', $filelist);
        foreach ($filelist as $path => $file) {
            $this->assertStringStartsWith('Materials/Gallery/', $path);
            $this->assertLessThanOrEqual(64, mb_strlen(basename($path)));
            $this->assertSame($content, $file->get_content());
            $this->assertStringNotContainsString('excluded', $path);
        }
    }

    /**
     * Build generic Moodle group context without requiring an Etherpad server or optional module.
     *
     * The handler uses standard course-module group APIs; an assignment supplies that real context.
     * Only the remote HTML fetch is replaced in the tests below.
     *
     * @param int $mode Activity group mode.
     * @param array $memberships Group labels to join.
     * @param bool $managegroups Grant management of groups.
     * @param bool $allgroups Grant access to all groups.
     * @param bool $grouping Restrict the activity to Group A's grouping.
     * @param bool $forcegroups Force separate groups at course level.
     * @return array Course, resource, and pad IDs keyed by group label.
     */
    private function make_etherpad_group_context(
        int $mode,
        array $memberships,
        bool $managegroups,
        bool $allgroups,
        bool $grouping,
        bool $forcegroups
    ): array {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course([
            'groupmode' => $forcegroups ? SEPARATEGROUPS : NOGROUPS,
            'groupmodeforce' => $forcegroups,
        ]);
        $groups = [];
        foreach (['A', 'B'] as $label) {
            $groups[$label] = $generator->create_group(['courseid' => $course->id, 'name' => 'Group ' . $label]);
        }
        $groupingid = 0;
        if ($grouping) {
            $groupingrecord = $generator->create_grouping(['courseid' => $course->id]);
            $groupingid = $groupingrecord->id;
            groups_assign_grouping($groupingid, $groups['A']->id);
        }
        $activity = $generator->create_module('assign', [
            'course' => $course->id, 'name' => 'Pad context', 'groupmode' => $mode, 'groupingid' => $groupingid,
        ]);
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        foreach ($memberships as $label) {
            $generator->create_group_member(['groupid' => $groups[$label]->id, 'userid' => $user->id]);
        }
        $context = \context_module::instance($activity->cmid);
        $role = $generator->create_role();
        role_assign($role, $user->id, $context->id);
        assign_capability('moodle/course:managegroups', $managegroups ? CAP_ALLOW : CAP_PROHIBIT, $role, $context->id);
        assign_capability('moodle/site:accessallgroups', $allgroups ? CAP_ALLOW : CAP_PROHIBIT, $role, $context->id);
        $this->setUser($user);
        $resource = (object)[
            'name' => 'Pad', 'context' => $context,
            'cm' => get_fast_modinfo($course)->get_cm($activity->cmid),
            'resource' => (object)['uri' => 'course-pad-'],
        ];
        return [$course, $resource, [
            'main' => 'course-pad-', 'A' => 'course-pad-' . $groups['A']->id, 'B' => 'course-pad-' . $groups['B']->id,
        ]];
    }

    /**
     * Group mode, membership, grouping and capabilities determine exactly which pads are requested.
     *
     * @param int $mode Activity group mode.
     * @param array $memberships Group labels to join.
     * @param bool $managegroups Grant management of groups.
     * @param bool $allgroups Grant access to all groups.
     * @param bool $grouping Use a grouping containing only Group A.
     * @param bool $forcegroups Course forces separate groups.
     * @param array $expected Labels of requested/exported pads, in order.
     */
    #[DataProvider('etherpad_groups_provider')]
    public function test_etherpadlite_group_exports(
        int $mode,
        array $memberships,
        bool $managegroups,
        bool $allgroups,
        bool $grouping,
        bool $forcegroups,
        array $expected
    ): void {
        $this->resetAfterTest();
        [$course, $resource, $padids] = $this->make_etherpad_group_context(
            $mode,
            $memberships,
            $managegroups,
            $allgroups,
            $grouping,
            $forcegroups
        );
        $factory = $this->getMockBuilder(\local_downloadcenter_factory::class)
            ->setConstructorArgs([$course, null])
            ->onlyMethods(['get_etherpad_html'])
            ->getMock();
        $calls = [];
        $factory->expects($this->exactly(count($expected)))->method('get_etherpad_html')
            ->willReturnCallback(function (string $padid) use (&$calls): \stdClass {
                $calls[] = $padid;
                return (object)['html' => '<html><body><p>Contents of ' . $padid . '</p></body></html>'];
            });
        $filelist = [];
        $this->call_private($factory, 'handle_etherpadlite', [$resource, 'Materials/Pad', &$filelist]);
        $this->assertSame(array_map(fn($label) => $padids[$label], $expected), $calls);
        $paths = [];
        foreach ($expected as $label) {
            $title = $label === 'main' ? ($mode === NOGROUPS && !$forcegroups ? '' : '_' . get_string('allparticipants')) :
                '_Group ' . $label;
            $path = 'Materials/Pad/Pad' . $title . '.html';
            $paths[] = $path;
            $this->assertArrayHasKey($path, $filelist);
            $html = $filelist[$path][0];
            $this->assertStringContainsString('Contents of ' . $padids[$label], $html);
            $this->assertStringContainsString('counter-reset: item;', $html);
            $this->assertLessThan(strpos($html, '</body>'), strpos($html, '<style>'));
        }
        $this->assertSame($paths, array_keys($filelist));
    }

    /**
     * Group rules and positive controls independent of the external server.
     *
     * @return array
     */
    public static function etherpad_groups_provider(): array {
        return [
            'no groups' => [NOGROUPS, [], false, false, false, false, ['main']],
            'visible groups' => [VISIBLEGROUPS, ['A'], false, false, false, false, ['main', 'A', 'B']],
            'separate own group' => [SEPARATEGROUPS, ['A'], false, false, false, false, ['A']],
            'separate no membership' => [SEPARATEGROUPS, [], false, false, false, false, []],
            'separate multiple memberships' => [SEPARATEGROUPS, ['A', 'B'], false, false, false, false, ['A', 'B']],
            'group manager' => [SEPARATEGROUPS, ['A'], true, true, false, false, ['main', 'A', 'B']],
            'management without access all groups' => [SEPARATEGROUPS, ['A'], true, false, false, false, ['main', 'A']],
            'access all without group management' => [SEPARATEGROUPS, [], false, true, false, false, ['A', 'B']],
            'grouping limits visible groups' => [VISIBLEGROUPS, ['A'], false, false, true, false, ['main', 'A']],
            'grouping excludes own group' => [SEPARATEGROUPS, ['B'], false, false, true, false, []],
            'course forces separate groups' => [NOGROUPS, ['A'], false, false, false, true, ['A']],
        ];
    }

    /**
     * An unavailable pad adds no empty document and does not suppress another successful pad.
     */
    public function test_etherpadlite_unavailable_pad_does_not_discard_other_exports(): void {
        $this->resetAfterTest();
        [$course, $resource, $padids] = $this->make_etherpad_group_context(VISIBLEGROUPS, ['A'], false, false, false, false);
        $factory = $this->getMockBuilder(\local_downloadcenter_factory::class)
            ->setConstructorArgs([$course, null])->onlyMethods(['get_etherpad_html'])->getMock();
        $calls = [];
        $factory->expects($this->exactly(3))->method('get_etherpad_html')
            ->willReturnCallback(function (string $id) use ($padids, &$calls): mixed {
                $calls[] = $id;
                return $id === $padids['A'] ? (object)['html' => '<html><body>Group A control</body></html>'] : false;
            });
        $filelist = ['Materials/existing.txt' => ['Existing']];
        $this->call_private($factory, 'handle_etherpadlite', [$resource, 'Materials/Pad', &$filelist]);
        $this->assertSame(array_values($padids), $calls);
        $this->assertSame(['Materials/existing.txt', 'Materials/Pad/Pad_Group A.html'], array_keys($filelist));
        $this->assertSame(['Existing'], $filelist['Materials/existing.txt']);
        $this->assertStringContainsString('Group A control', $filelist['Materials/Pad/Pad_Group A.html'][0]);
    }

    /**
     * A remote API exception is propagated without adding a partial generated document.
     */
    public function test_etherpadlite_api_exception_preserves_existing_filelist(): void {
        $this->resetAfterTest();
        [$course, $resource] = $this->make_etherpad_group_context(NOGROUPS, [], false, false, false, false);
        $factory = $this->getMockBuilder(\local_downloadcenter_factory::class)
            ->setConstructorArgs([$course, null])->onlyMethods(['get_etherpad_html'])->getMock();
        $factory->expects($this->once())->method('get_etherpad_html')->willThrowException(new \RuntimeException('API unavailable'));
        $filelist = ['Materials/existing.txt' => ['Existing']];
        try {
            $this->call_private($factory, 'handle_etherpadlite', [$resource, 'Materials/Pad', &$filelist]);
            $this->fail('The API exception must not be silently swallowed.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('API unavailable', $exception->getMessage());
            $this->assertSame(['Materials/existing.txt' => ['Existing']], $filelist);
        }
    }

    /**
     * A missing pad in either the single-pad or group-pad branch adds no generated file.
     *
     * @param int $mode Activity group mode.
     */
    #[DataProvider('etherpad_unavailable_provider')]
    public function test_etherpadlite_missing_pad_preserves_existing_files(int $mode): void {
        $this->resetAfterTest();
        [$course, $resource] = $this->make_etherpad_group_context($mode, ['A'], false, false, false, false);
        $factory = $this->getMockBuilder(\local_downloadcenter_factory::class)
            ->setConstructorArgs([$course, null])->onlyMethods(['get_etherpad_html'])->getMock();
        $factory->expects($this->once())->method('get_etherpad_html')->willReturn(false);
        $filelist = ['Materials/existing.txt' => ['Existing']];
        $this->call_private($factory, 'handle_etherpadlite', [$resource, 'Materials/Pad', &$filelist]);
        $this->assertSame(['Materials/existing.txt' => ['Existing']], $filelist);
    }

    /**
     * Both branches with one unavailable API result.
     *
     * @return array
     */
    public static function etherpad_unavailable_provider(): array {
        return ['single pad' => [NOGROUPS], 'group pad' => [SEPARATEGROUPS]];
    }

    /**
     * Optional integration tests must not pass silently when their module is missing.
     *
     * @param string $module Module directory name.
     */
    private function require_optional_module(string $module): void {
        global $DB;
        if (
            !\core_component::get_plugin_directory('mod', $module) ||
                !$DB->get_manager()->table_exists(new \xmldb_table($module))
        ) {
            $this->markTestSkipped('Install mod_' . $module . ' in the test environment to run this integration test.');
        }
    }

    /**
     * With Etherpadlite installed, the actual adapter uses its built-in dummy client under PHPUnit.
     */
    public function test_etherpadlite_client_integration(): void {
        $this->resetAfterTest();
        $this->require_optional_module('etherpadlite');
        set_config('url', 'https://etherpad.example.invalid', 'etherpadlite');
        set_config('apikey', 'downloadcenter-test-key', 'etherpadlite');
        $client = \mod_etherpadlite\api\client::get_instance('downloadcenter-test-key', 'https://etherpad.example.invalid');
        $this->assertInstanceOf(\mod_etherpadlite\api\dummy_client::class, $client, 'An external server must not be contacted.');
        $response = $this->call_private($this->make_factory(), 'get_etherpad_html', ['test-pad']);
        $this->assertInstanceOf(\stdClass::class, $response);
        $this->assertIsString($response->html);
        $this->assertNotSame('', $response->html);
    }

    /**
     * Create real publication activities and participants for integration tests.
     *
     * @param bool $teacherapproval Require teacher approval.
     * @param bool $studentapproval Require student approval.
     * @param bool $approver Viewer can approve all files.
     * @param int $groupmode Activity group mode.
     * @return array Course, resource, authors keyed by label, viewer.
     */
    private function make_publication_context(bool $teacherapproval, bool $studentapproval, bool $approver, int $groupmode): array {
        $this->require_optional_module('publication');
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('publication', [
            'course' => $course->id, 'name' => 'Published files', 'groupmode' => $groupmode,
            'obtainteacherapproval' => $teacherapproval, 'obtainstudentapproval' => $studentapproval,
        ]);
        $authors = [];
        foreach (['A', 'B', 'unenrolled'] as $label) {
            $authors[$label] = $generator->create_user(['firstname' => 'Author', 'lastname' => $label]);
            if ($label !== 'unenrolled') {
                $generator->enrol_user($authors[$label]->id, $course->id, 'student');
            }
        }
        $viewer = $generator->create_user();
        $generator->enrol_user($viewer->id, $course->id, $approver ? 'editingteacher' : 'student');
        foreach (['A', 'B'] as $label) {
            $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Group ' . $label]);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $authors[$label]->id]);
            if ($label === 'A') {
                $generator->create_group_member(['groupid' => $group->id, 'userid' => $viewer->id]);
            }
        }
        $this->setUser($viewer);
        $cm = get_fast_modinfo($course)->get_cm($activity->cmid);
        $resource = (object)[
            'name' => $activity->name, 'instanceid' => $activity->id, 'resource' => $activity,
            'cm' => $cm, 'context' => \context_module::instance($cm->id),
        ];
        return [$course, $resource, $authors, $viewer];
    }

    /**
     * Store a publication file through Moodle storage and associate its actual file ID with the activity.
     *
     * @param \stdClass $resource Activity export descriptor.
     * @param \stdClass $author File owner.
     * @param string $marker File content and base name.
     * @param bool $teacher Teacher approval state.
     * @param bool $student Student approval state.
     * @return \stored_file
     */
    private function add_publication_file(
        \stdClass $resource,
        \stdClass $author,
        string $marker,
        bool $teacher = true,
        bool $student = true
    ): \stored_file {
        global $DB;
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $resource->context->id, 'component' => 'mod_publication', 'filearea' => 'attachment',
            'itemid' => $author->id, 'filepath' => '/', 'filename' => $marker . '.txt',
        ], $marker);
        $DB->insert_record('publication_file', (object)[
            'publication' => $resource->instanceid, 'userid' => $author->id, 'fileid' => $file->get_id(),
            'filename' => $file->get_filename(), 'timecreated' => time(), 'type' => 0,
            'contenthash' => $file->get_contenthash(), 'teacherapproval' => (int)$teacher, 'studentapproval' => (int)$student,
        ]);
        return $file;
    }

    /**
     * Both approval requirements are evaluated per file, with an explicit approver control.
     *
     * @param bool $teacher Require teacher approval.
     * @param bool $student Require student approval.
     * @param bool $approver Viewer can approve files.
     * @param array $expected Expected markers.
     */
    #[DataProvider('publication_approvals_provider')]
    public function test_publication_file_approvals(bool $teacher, bool $student, bool $approver, array $expected): void {
        $this->resetAfterTest();
        [$course, $resource, $authors] = $this->make_publication_context($teacher, $student, $approver, NOGROUPS);
        foreach ([[false, false], [false, true], [true, false], [true, true]] as [$t, $s]) {
            $this->add_publication_file($resource, $authors['A'], 't' . (int)$t . 's' . (int)$s, $t, $s);
        }
        $this->add_publication_file($resource, $authors['B'], 'control');
        $this->add_publication_file($resource, $authors['unenrolled'], 'not-enrolled');
        $filelist = [];
        $factory = new \local_downloadcenter_factory($course, null);
        $this->call_private($factory, 'handle_publication', [$resource, 'Materials/Publication', &$filelist]);
        $contents = array_values(array_map(fn($file) => $file->get_content(), $filelist));
        sort($contents);
        sort($expected);
        $this->assertSame($expected, $contents);
    }

    /**
     * All four combinations of requirements, plus the teacher's approval capability.
     *
     * @return array
     */
    public static function publication_approvals_provider(): array {
        return [
            'neither approval required' => [false, false, false, ['t0s0', 't0s1', 't1s0', 't1s1', 'control']],
            'teacher approval required' => [true, false, false, ['t1s0', 't1s1', 'control']],
            'student approval required' => [false, true, false, ['t0s1', 't1s1', 'control']],
            'both approvals required' => [true, true, false, ['t1s1', 'control']],
            'approver sees pending files' => [true, true, true, ['t0s0', 't0s1', 't1s0', 't1s1', 'control']],
        ];
    }

    /**
     * The selected Moodle group constrains publication authors, including a no-groups control.
     *
     * @param int $mode Group mode.
     * @param array $expected Expected exported markers.
     */
    #[DataProvider('publication_groups_provider')]
    public function test_publication_group_selection(int $mode, array $expected): void {
        $this->resetAfterTest();
        [$course, $resource, $authors] = $this->make_publication_context(false, false, false, $mode);
        foreach (['A', 'B'] as $label) {
            $this->add_publication_file($resource, $authors[$label], $label);
        }
        $filelist = [];
        $factory = new \local_downloadcenter_factory($course, null);
        $this->call_private($factory, 'handle_publication', [$resource, 'Materials/Publication', &$filelist]);
        $contents = array_values(array_map(fn($file) => $file->get_content(), $filelist));
        sort($contents);
        $this->assertSame($expected, $contents);
    }

    /**
     * Group filter and positive control.
     *
     * @return array
     */
    public static function publication_groups_provider(): array {
        return [
            'no groups' => [NOGROUPS, ['A', 'B']],
            'separate groups' => [SEPARATEGROUPS, ['A']],
        ];
    }

    /**
     * Author names in ZIP paths depend on the full-name capability; user IDs keep owners distinct.
     *
     * @param bool $fullnames Allow full names.
     */
    #[DataProvider('publication_names_provider')]
    public function test_publication_export_file_names(bool $fullnames): void {
        $this->resetAfterTest();
        [$course, $resource, $authors, $viewer] = $this->make_publication_context(false, false, false, NOGROUPS);
        $role = $this->getDataGenerator()->create_role();
        role_assign($role, $viewer->id, $resource->context->id);
        assign_capability('moodle/site:viewfullnames', $fullnames ? CAP_ALLOW : CAP_PROHIBIT, $role, $resource->context->id);
        $this->add_publication_file($resource, $authors['A'], 'notes');
        $this->add_publication_file($resource, $authors['B'], 'notes');
        $filelist = [];
        $factory = new \local_downloadcenter_factory($course, null);
        $this->call_private($factory, 'handle_publication', [$resource, 'Materials/Publication', &$filelist]);
        $expected = [];
        foreach (['A', 'B'] as $label) {
            $name = ($fullnames ? 'Author ' . $label . '_' : '') . 'notes_' . $authors[$label]->id . '.txt';
            $expected[] = 'Materials/Publication/' . $name;
        }
        $this->assertEqualsCanonicalizing($expected, array_keys($filelist));
        $this->assertSame(['notes', 'notes'], array_values(array_map(fn($file) => $file->get_content(), $filelist)));
    }

    /**
     * Full-name capability controls.
     *
     * @return array
     */
    public static function publication_names_provider(): array {
        return ['full names allowed' => [true], 'full names prohibited' => [false]];
    }

    /**
     * Empty activities and other activities' records do not produce publication exports.
     */
    public function test_publication_excludes_other_activity_files(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $resource, $authors] = $this->make_publication_context(false, false, false, NOGROUPS);
        $file = $this->add_publication_file($resource, $authors['A'], 'other-activity');
        $other = $this->getDataGenerator()->create_module('publication', ['course' => $course->id, 'groupmode' => NOGROUPS]);
        $DB->set_field('publication_file', 'publication', $other->id, ['fileid' => $file->get_id()]);
        $filelist = [];
        $factory = new \local_downloadcenter_factory($course, null);
        $this->call_private($factory, 'handle_publication', [$resource, 'Materials/Publication', &$filelist]);
        $this->assertSame([], $filelist);
    }

    /**
     * Downloading only one of two same-named resources keeps its path. Selecting both numbers their files and index links.
     */
    public function test_activity_collisions_preserve_existing_index_targets(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['format' => 'topics', 'numsections' => 1]);
        $first = $this->create_file_resource($course, 'Dup', 'first.txt', 'First');
        $second = $this->create_file_resource($course, 'Dup', 'second.txt', 'Second');
        $selection = ['item_topic_1' => 1, 'item_resource_' . $first->id => 1];
        $factory = new \local_downloadcenter_factory($course, null);
        $cases = [
            'first alone' => ['Materials/Dup.txt' => 'First'],
            'both selected' => ['Materials/Dup1.txt' => 'First', 'Materials/Dup2.txt' => 'Second'],
        ];
        foreach ($cases as $expected) {
            $factory->parse_form_data((object)$selection);
            $resources = $this->read_property($factory, 'filteredresources')[1]->res;
            $filelist = [];
            $entries = [];
            $paths = $this->call_private($factory, 'activity_paths', ['Materials', $resources, false, &$filelist]);
            foreach ($paths as $path => $res) {
                $before = array_keys($filelist);
                $this->call_private($factory, 'handle_resource', [$res, $path, &$filelist, 'Materials']);
                $added = $this->call_private($factory, 'get_added_file_paths', [$before, $filelist]);
                $entries[] = $this->call_private($factory, 'create_index_entry', [$res, $path, $added]);
            }
            $this->assertSame($expected, array_map(fn($file) => $file->get_content(), $filelist));
            $this->assertSame(array_keys($expected), $this->index_link_paths($entries));
            $selection['item_resource_' . $second->id] = 1;
        }
    }

    /**
     * Numbered names chosen by authors must not collide with suffixes generated for duplicate activities.
     *
     * @param array $names Activity names in course order.
     * @param array $expected Final names in the same order.
     */
    #[DataProvider('numbered_activity_names_provider')]
    public function test_activity_collisions_preserve_preexisting_numbered_names(array $names, array $expected): void {
        $factory = $this->make_factory();
        $filelist = [];
        $resources = array_map($this->make_non_sub(...), $names);
        $paths = $this->call_private($factory, 'activity_paths', ['Materials', $resources, false, &$filelist]);
        $this->assertSame($expected, array_map('basename', array_keys(iterator_to_array($paths))));
    }

    /**
     * Long names that shorten to the same archive path keep distinct, bounded names even when the suffix gains a digit.
     */
    public function test_duplicate_shortened_activity_names(): void {
        $factory = $this->make_factory();
        $resources = [];
        foreach (range(1, 10) as $i) {
            $resources[] = $this->make_non_sub(str_repeat('a', 40) . $i . str_repeat('b', 40));
        }
        $filelist = [];
        $paths = $this->call_private($factory, 'activity_paths', ['Materials', $resources, false, &$filelist]);
        $names = array_keys(iterator_to_array($paths));
        $this->assertCount(10, $names);
        foreach ($names as $index => $path) {
            $this->assertStringEndsWith((string)($index + 1), $path);
            $this->assertSame(64, mb_strlen(basename($path)));
        }
    }

    /**
     * User-supplied suffixes before, between and after duplicate names.
     *
     * @return array
     */
    public static function numbered_activity_names_provider(): array {
        return [
            'independent sets of collisions' => [
                ['x_y', 'x?y', 'x_y1', 'Example', 'Example', 'Example1'],
                ['x_y2', 'x_y3', 'x_y1', 'Example2', 'Example3', 'Example1'],
            ],
            'colon removal' => [['A:B', 'AB', 'A:B1'], ['AB2', 'AB3', 'AB1']],
            'encoded wildcard' => [['A&#63;', 'A_', 'A*1'], ['A_2', 'A_3', 'A_1']],
            'literal escape' => [['A%3F', 'A?', 'A*'], ['A%3F', 'A_1', 'A_2']],
            'consecutive wildcards' => [['A**', 'A??', 'A__1'], ['A__2', 'A__3', 'A__1']],
            'nonconsecutive suffixes' => [['B1', 'B', 'B3', 'B'], ['B1', 'B2', 'B3', 'B4']],
            'numbered duplicates' => [['A', 'A1', 'A', 'A1', 'A11'], ['A2', 'A12', 'A3', 'A13', 'A11']],
            'Unicode and dots' => [['Ä.図?', 'Ä.図_', 'Ä.図*2'], ['Ä.図_1', 'Ä.図_3', 'Ä.図_2']],
            'wildcards' => [['Pair_', 'Pair?', 'Pair*', 'Pair_1'], ['Pair_2', 'Pair_3', 'Pair_4', 'Pair_1']],
            'suffix before first duplicate' => [['Folder1', 'Folder', 'Folder'], ['Folder1', 'Folder2', 'Folder3']],
            'suffix between duplicates' => [['Folder', 'Folder1', 'Folder'], ['Folder2', 'Folder1', 'Folder3']],
            'second suffix already occupied' => [['Folder2', 'Folder', 'Folder'], ['Folder2', 'Folder1', 'Folder3']],
            'suffix appears after duplicates' => [['Folder', 'Folder', 'Folder2'], ['Folder1', 'Folder3', 'Folder2']],
            'multiple numbered and duplicate names' => [
                ['Folder1', 'Folder2', 'Folder', 'Folder', 'Folder'], ['Folder1', 'Folder2', 'Folder3', 'Folder4', 'Folder5'],
            ],
        ];
    }
}
