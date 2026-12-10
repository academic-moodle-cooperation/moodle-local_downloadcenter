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
 * Publication files imported from assignments can be archived by their teacher.
 *
 * @package local_downloadcenter
 * @category test
 * @author Clemens Marx
 * @copyright 2026 Academic Moodle Cooperation
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_downloadcenter_factory::class)]
final class locallib_publication_test extends \advanced_testcase {
    /**
     * Exercise the real assignment submission and Publication import before collecting ZIP entries.
     *
     * @param bool $team Use team submissions.
     * @param bool $groupfilter Select Group A in the activity.
     */
    #[DataProvider('import_modes_provider')]
    public function test_teacher_exports_imported_assignment_files(bool $team, bool $groupfilter): void {
        global $CFG, $DB, $SESSION;
        $this->resetAfterTest();
        if (!is_readable($CFG->dirroot . '/mod/publication/locallib.php') || !$DB->get_manager()->table_exists('publication')) {
            $this->markTestSkipped('Install mod_publication before initializing PHPUnit.');
        }
        require_once($CFG->dirroot . '/local/downloadcenter/locallib.php');
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        require_once($CFG->dirroot . '/mod/publication/locallib.php');

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 1]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $assignment = $generator->create_module('assign', [
            'course' => $course->id, 'teamsubmission' => (int)$team, 'submissiondrafts' => 0,
            'assignsubmission_file_enabled' => 1, 'assignsubmission_onlinetext_enabled' => 0,
            'assignsubmission_file_maxfiles' => 1, 'assignsubmission_file_maxsizebytes' => 0,
        ]);
        $assigngenerator = $generator->get_plugin_generator('mod_assign');
        $students = [];
        $groups = [];
        $fixture = 'lib/tests/fixtures/gd-logo.png';
        foreach (['A', 'B'] as $letter) {
            $student = $generator->create_and_enrol($course, 'student', ['firstname' => 'Student', 'lastname' => $letter]);
            $students[$letter] = $student;
            $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Group ' . $letter]);
            $groups[$letter] = $group;
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            $assigngenerator->create_submission([
                'cmid' => $assignment->cmid, 'userid' => $student->id, 'file' => $fixture,
            ]);
        }

        $this->setUser($teacher);
        $folder = $generator->create_module('publication', [
            'course' => $course->id, 'section' => 1, 'name' => 'Student folder',
            'mode' => PUBLICATION_MODE_IMPORT, 'importfrom' => $assignment->id,
            'groupmode' => $groupfilter ? SEPARATEGROUPS : NOGROUPS,
            'obtainteacherapproval' => 1, 'obtainstudentapproval' => 0,
            'notifyfilechange' => 0, 'notifystatuschange' => 0,
        ]);
        $cm = get_fast_modinfo($course)->get_cm($folder->cmid);
        $context = \context_module::instance($cm->id);
        $publication = new \publication($cm, $course, $context);
        $this->assertTrue($publication->importfiles());
        $owners = $team ? $groups : $students;
        $imports = $DB->get_records('publication_file', ['publication' => $folder->id]);
        $this->assertEqualsCanonicalizing(array_column($owners, 'id'), array_column($imports, 'userid'));
        foreach ($imports as $import) {
            $this->assertNotEquals(1, $import->teacherapproval, 'The import must still be pending approval.');
        }
        if ($groupfilter) {
            $SESSION->activegroup[$course->id]['aag'][$cm->groupingid] = $groups['A']->id;
        }

        $factory = new \local_downloadcenter_factory($course, $teacher);
        $resource = (object)['resource' => $folder, 'instanceid' => $folder->id, 'cm' => $cm, 'context' => $context];
        $files = [];
        $collector = new \ReflectionMethod($factory, 'handle_publication');
        $collector->invokeArgs($factory, [$resource, 'Materials/Student folder', &$files]);
        $expected = [];
        foreach ($groupfilter ? ['A'] : ['A', 'B'] as $letter) {
            $name = $team ? "Group {$letter}_gd-logo.png" : "Student {$letter}_gd-logo_{$students[$letter]->id}.png";
            $expected[] = 'Materials/Student folder/' . $name;
        }
        $this->assertEqualsCanonicalizing($expected, array_keys($files));
        foreach ($files as $file) {
            $this->assertSame(sha1_file($CFG->dirroot . '/' . $fixture), $file->get_contenthash());
        }
    }

    /**
     * Team imports, a selected group, and the pre-existing individual import path.
     *
     * @return array
     */
    public static function import_modes_provider(): array {
        return [
            'both teams' => [true, false],
            'selected team' => [true, true],
            'individual submissions' => [false, false],
        ];
    }
}
