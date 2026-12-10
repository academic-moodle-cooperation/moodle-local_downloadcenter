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
 * Activity data for Downloadcenter export acceptance tests.
 *
 * @package    local_downloadcenter
 * @category   test
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_downloadcenter_generator extends component_generator_base {
    /**
     * Create an activity export fixture in an existing test course.
     *
     * @param array $record Course ID and scenario name.
     */
    public function create_export_fixture(array $record): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');
        $courseid = (int)$record['course'];
        $users = [];
        foreach (['studenta', 'studentb', 'tutor'] as $username) {
            $users[$username] = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        }
        $common = ['course' => $courseid, 'section' => 1, 'introformat' => FORMAT_HTML];
        switch ($record['scenario']) {
            case 'glossary':
                $glossary = $this->datagenerator->create_module('glossary', $common + [
                    'name' => 'Test glossary', 'defaultapproval' => 0, 'allowprintview' => 1,
                    'maxattachments' => 2, 'maxbytes' => 1048576,
                ]);
                $generator = $this->datagenerator->get_plugin_generator('mod_glossary');
                $context = context_module::instance($glossary->cmid);
                foreach (
                    [
                    ['studenta', 0, 'A pending entry', 'pending.txt', 'PENDING-ATTACHMENT'],
                    ['studenta', 1, 'Approved control', 'approved.txt', 'APPROVED-CONTROL'],
                    ['studentb', 0, 'B own pending entry', 'own.txt', 'OWN-PENDING-CONTROL'],
                    ] as [$username, $approved, $concept, $filename, $marker]
                ) {
                    $entry = $generator->create_entry([
                        'glossaryid' => $glossary->id, 'userid' => $users[$username]->id,
                        'approved' => $approved, 'teacherentry' => 0, 'concept' => $concept,
                        'definition' => '<p>' . $marker . '-DEFINITION</p>',
                        'definitionformat' => FORMAT_HTML, 'attachment' => 1,
                    ]);
                    $this->create_file($context, 'mod_glossary', 'attachment', $entry->id, $filename, $marker);
                    if (!$approved && $username === 'studenta') {
                        $this->create_file(
                            $context,
                            'mod_glossary',
                            'entry',
                            $entry->id,
                            'pending.svg',
                            '<svg xmlns="http://www.w3.org/2000/svg"><text>PENDING-IMAGE</text></svg>'
                        );
                        $DB->set_field(
                            'glossary_entries',
                            'definition',
                            $entry->definition . '<img src="@@PLUGINFILE@@/pending.svg" alt="Pending image">',
                            ['id' => $entry->id]
                        );
                    }
                }
                break;
            case 'book':
            case 'book_read':
            case 'book_print':
                $book = $this->datagenerator->create_module('book', $common + ['name' => 'Test book']);
                $context = context_module::instance($book->cmid);
                $generator = $this->datagenerator->get_plugin_generator('mod_book');
                foreach (
                    [0 => ['Visible chapter', 'public.txt', 'PUBLIC-CHAPTER'],
                    1 => ['Hidden chapter', 'hidden.txt', 'HIDDEN-CHAPTER']] as $hidden => [$title, $filename, $marker]
                ) {
                    $chapter = $generator->create_chapter([
                        'bookid' => $book->id, 'title' => $title, 'hidden' => $hidden,
                        'pagenum' => $hidden + 1, 'contentformat' => FORMAT_HTML,
                        'content' => '<p>' . $marker . '-TEXT</p><a href="@@PLUGINFILE@@/' . $filename . '">File</a>',
                    ]);
                    $this->create_file($context, 'mod_book', 'chapter', $chapter->id, $filename, $marker . '-FILE');
                }
                if ($record['scenario'] !== 'book') {
                    $capability = $record['scenario'] === 'book_read' ? 'mod/book:read' : 'booktool/print:print';
                    $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
                    assign_capability($capability, CAP_PROHIBIT, $roleid, $context->id, true);
                }
                break;
            case 'groups':
            case 'no_groups':
            case 'all_groups':
            case 'blind':
            case 'user_override':
            case 'group_override':
                require_once($CFG->dirroot . '/mod/assign/locallib.php');
                $scenario = $record['scenario'];
                $isgroup = in_array($scenario, ['groups', 'no_groups', 'all_groups']);
                $isoverride = in_array($scenario, ['user_override', 'group_override']);
                $assignment = $this->datagenerator->create_module('assign', $common + [
                    'name' => 'Test assignment', 'intro' => '<p>ASSIGNMENT-DESCRIPTION</p>',
                    'groupmode' => $isgroup ? SEPARATEGROUPS : NOGROUPS,
                    'blindmarking' => (int)($scenario === 'blind'), 'revealidentities' => 0,
                    'alwaysshowdescription' => (int)!$isoverride,
                    'allowsubmissionsfromdate' => $isoverride ? time() - DAYSECS : 0,
                    'submissionattachments' => 0, 'submissiondrafts' => 0,
                    'assignsubmission_file_enabled' => 1, 'assignsubmission_file_maxfiles' => 1,
                    'assignsubmission_file_maxsizebytes' => 1048576,
                    'assignsubmission_onlinetext_enabled' => 0,
                    'sendnotifications' => 0, 'sendstudentnotifications' => 0, 'sendlatenotifications' => 0,
                ]);
                $context = context_module::instance($assignment->cmid);
                $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher'], MUST_EXIST);
                foreach (['moodle/site:accessallgroups', 'mod/assign:revealidentities', 'mod/assign:viewblinddetails'] as $cap) {
                    assign_capability($cap, CAP_PROHIBIT, $roleid, $context->id, true);
                }
                if ($scenario === 'all_groups') {
                    assign_capability('moodle/site:accessallgroups', CAP_ALLOW, $roleid, $context->id, true);
                }
                if ($scenario === 'no_groups') {
                    $groupid = $DB->get_field('groups', 'id', ['courseid' => $courseid, 'name' => 'Group A'], MUST_EXIST);
                    groups_remove_member($groupid, $users['tutor']->id);
                }
                if ($isoverride) {
                    $override = ['assignid' => $assignment->id, 'allowsubmissionsfromdate' => time() + 30 * DAYSECS];
                    if ($scenario === 'user_override') {
                        $override['userid'] = $users['studentb']->id;
                    } else {
                        $override['groupid'] = $DB->get_field(
                            'groups',
                            'id',
                            ['courseid' => $courseid, 'name' => 'Group B'],
                            MUST_EXIST
                        );
                    }
                    $this->datagenerator->get_plugin_generator('mod_assign')->create_override($override);
                    $this->create_file($context, 'mod_assign', 'introattachment', 0, 'assessment.txt', 'ASSIGNMENT-ATTACHMENT');
                } else {
                    $assign = new assign($context, get_coursemodule_from_id('assign', $assignment->cmid), get_course($courseid));
                    foreach (['studenta' => 'A', 'studentb' => 'B'] as $username => $marker) {
                        $submission = $assign->get_user_submission($users[$username]->id, true);
                        $submission->status = ASSIGN_SUBMISSION_STATUS_SUBMITTED;
                        $DB->update_record('assign_submission', $submission);
                        $filename = $scenario === 'blind' ? 'answer.txt' : strtolower($marker) . '-submission.txt';
                        $this->create_file(
                            $context,
                            'assignsubmission_file',
                            'submission_files',
                            $submission->id,
                            $filename,
                            'SUBMISSION-' . $marker
                        );
                        $DB->insert_record('assignsubmission_file', [
                            'assignment' => $assignment->id, 'submission' => $submission->id, 'numfiles' => 1,
                        ]);
                        $assign->get_uniqueid_for_user($users[$username]->id);
                    }
                }
                break;
            case 'active_html':
                $this->datagenerator->create_module('page', $common + [
                    'name' => 'Test page', 'contentformat' => FORMAT_HTML,
                    'content' => '<p id="page-marker">PAGE-CONTENT</p>' .
                        '<script>document.getElementById("page-marker").textContent="PAGE-SCRIPT-MARKER";</script>',
                ]);
                break;
            case 'small_download':
                $folder = $this->datagenerator->create_module('folder', $common + ['name' => 'Small control folder']);
                $context = context_module::instance($folder->cmid);
                for ($i = 1; $i <= 24; $i++) {
                    $this->create_file(
                        $context,
                        'mod_folder',
                        'content',
                        0,
                        sprintf('control-%02d.txt', $i),
                        str_pad('FOLDER-FILE-' . $i, 8192, '.')
                    );
                }
                break;
            default:
                throw new coding_exception('Unknown Downloadcenter export fixture: ' . $record['scenario']);
        }
        rebuild_course_cache($courseid, true);
    }

    /**
     * Create a harmless marker file in an activity's real file area.
     *
     * @param context_module $context Activity context.
     * @param string $component Component name.
     * @param string $filearea File area.
     * @param int $itemid Entry, chapter or submission ID.
     * @param string $filename File name.
     * @param string $content Synthetic content.
     */
    private function create_file(
        context_module $context,
        string $component,
        string $filearea,
        int $itemid,
        string $filename,
        string $content
    ): void {
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => $component, 'filearea' => $filearea,
            'itemid' => $itemid, 'filepath' => '/', 'filename' => $filename,
        ], $content);
    }
}
