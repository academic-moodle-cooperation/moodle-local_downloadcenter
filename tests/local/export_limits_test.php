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

namespace local_downloadcenter\local;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Bounded, deterministic checks for export resource guards; no stress test.
 *
 * @package    local_downloadcenter
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(export_limits::class)]
#[CoversClass(\local_downloadcenter_factory::class)]
final class export_limits_test extends \advanced_testcase {
    /**
     * Reset settings and files after every test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * A directory placeholder does not consume the file allowance.
     */
    public function test_file_count_limit_and_directory_control(): void {
        set_config('maxexportfiles', 1, 'local_downloadcenter');
        export_limits::check(['folder' => null, 'folder/a.txt' => ['allowed']]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('exportlimit', 'local_downloadcenter', (object)[
            'files' => 1, 'size' => 256,
        ]));
        export_limits::check(['a.txt' => ['allowed'], 'b.txt' => ['too many']]);
    }

    /**
     * Limits apply across activity batches, not independently to each activity.
     */
    public function test_incremental_file_budget(): void {
        set_config('maxexportfiles', 1, 'local_downloadcenter');
        $budget = new export_limits();
        $budget->add_files([['first activity']]);
        $this->expectException(\moodle_exception::class);
        $budget->add_files([['second activity']]);
    }

    /**
     * Aggregate uncompressed size includes both generated and stored files.
     */
    public function test_combined_stored_and_generated_size_limit(): void {
        set_config('maxexportsize', 1, 'local_downloadcenter');
        $context = \context_system::instance();
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'local_downloadcenter', 'filearea' => 'test',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'stored.txt',
        ], str_repeat('a', 1024 * 1024));
        export_limits::check(['stored.txt' => $file]);
        $this->expectException(\moodle_exception::class);
        export_limits::check(['stored.txt' => $file, 'generated.html' => ['x']]);
    }

    /**
     * HTML is rejected before running an expensive purification of oversized input.
     */
    public function test_html_input_size_limit(): void {
        set_config('maxexportsize', 1, 'local_downloadcenter');
        export_limits::check_html(str_repeat('a', 1024 * 1024));
        $this->expectException(\moodle_exception::class);
        export_limits::check_html(str_repeat('a', 1024 * 1024 + 1));
    }

    /**
     * Zero cannot disable the default size cap; no large file needs to be allocated.
     */
    public function test_nonpositive_size_setting_keeps_default_limit(): void {
        set_config('maxexportsize', 0, 'local_downloadcenter');
        $file = $this->getMockBuilder(\stored_file::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_filesize'])
            ->getMock();
        $file->method('get_filesize')->willReturn(256 * 1024 * 1024 + 1);
        $this->expectException(\moodle_exception::class);
        export_limits::check(['oversized.txt' => $file]);
    }

    /**
     * Zero cannot disable the default file-count cap.
     */
    public function test_nonpositive_file_setting_keeps_default_limit(): void {
        set_config('maxexportfiles', 0, 'local_downloadcenter');
        $this->expectException(\moodle_exception::class);
        export_limits::check(array_fill(0, 10001, ['']));
    }

    /**
     * Temporary disk files also consume the byte allowance.
     */
    public function test_temporary_file_size_limit(): void {
        set_config('maxexportsize', 1, 'local_downloadcenter');
        $path = make_request_directory() . '/export.txt';
        file_put_contents($path, str_repeat('a', 1024 * 1024 + 1));
        $this->expectException(\moodle_exception::class);
        export_limits::check(['disk.txt' => $path]);
    }

    /**
     * A non-positive execution-time setting cannot request an unlimited export.
     */
    public function test_execution_time_defaults_and_configuration(): void {
        $this->assertSame(300, export_limits::max_seconds());
        set_config('maxexportseconds', 0, 'local_downloadcenter');
        $this->assertSame(300, export_limits::max_seconds());
        set_config('maxexportseconds', -1, 'local_downloadcenter');
        $this->assertSame(300, export_limits::max_seconds());
        set_config('maxexportseconds', 45, 'local_downloadcenter');
        $this->assertSame(45, export_limits::max_seconds());
    }

    /**
     * Only one exporter per course can hold a lock; another course is independent.
     */
    public function test_course_lock_exclusion_and_release(): void {
        global $CFG;
        $CFG->lock_factory = '\core\lock\file_lock_factory';
        $first = export_limits::acquire_lock(1);
        $othercourse = export_limits::acquire_lock(2);
        try {
            try {
                $unexpected = export_limits::acquire_lock(1);
                $unexpected->release();
                $this->fail('Concurrent export of the same course acquired a lock.');
            } catch (\moodle_exception $exception) {
                $this->assertSame('exportbusy', $exception->errorcode);
            }
        } finally {
            $first->release();
            $othercourse->release();
        }
        $next = export_limits::acquire_lock(1);
        $next->release();
        $this->assertTrue(true);
    }

    /**
     * Validation failures release the real create_zip lock before returning an error.
     */
    public function test_rejected_export_releases_course_lock(): void {
        global $CFG, $PAGE, $USER;
        require_once($CFG->dirroot . '/local/downloadcenter/locallib.php');
        $this->setAdminUser();
        $CFG->lock_factory = '\core\lock\file_lock_factory';
        set_config('maxexportfiles', 1, 'local_downloadcenter');
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $PAGE->set_course($course);
        $PAGE->set_url('/local/downloadcenter/index.php', ['courseid' => $course->id]);
        $factory = new \local_downloadcenter_factory($course, $USER);
        $selection = [];
        $found = false;
        foreach ($factory->get_resources_for_user() as $sectionid => $section) {
            foreach ($section->res as $resource) {
                if ($resource->modname === 'page') {
                    $selection['item_topic_' . $sectionid] = 1;
                    $selection['item_page_' . $resource->instanceid] = 1;
                    $found = true;
                }
            }
        }
        $this->assertTrue($found);
        $factory->parse_form_data((object)$selection);
        try {
            $factory->create_zip();
            $this->fail('An oversized export was allowed to stream.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('exportlimit', $exception->errorcode);
        }
        $lock = export_limits::acquire_lock($course->id);
        $lock->release();
        $this->assertTrue(true);
    }
}
