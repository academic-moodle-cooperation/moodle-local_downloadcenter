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

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Course navigation callbacks in lib.php.
 *
 * @package    local_downloadcenter
 * @category   test
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('local_downloadcenter_extend_navigation_course')]
final class lib_test extends \advanced_testcase {
    /**
     * Load the legacy callbacks which cannot be autoloaded.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/local/downloadcenter/lib.php');
    }

    /**
     * The course link requires the capability in that particular course.
     *
     * @param string $permission Allow, prohibit, or allow only in another course.
     * @param bool $expected Whether the link should be present.
     */
    #[DataProvider('navigation_permissions_provider')]
    public function test_navigation_respects_course_capability(string $permission, bool $expected): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $user = $generator->create_user();
        $role = $generator->create_role();
        $context = \context_course::instance($course->id);
        $assignedcontext = $permission === 'other course' ? \context_course::instance($othercourse->id) : $context;
        role_assign($role, $user->id, $assignedcontext->id);
        assign_capability(
            'local/downloadcenter:view',
            $permission === 'prohibit' ? CAP_PROHIBIT : CAP_ALLOW,
            $role,
            $assignedcontext->id
        );
        $this->setUser($user);
        $root = \navigation_node::create('Course', null, \navigation_node::TYPE_COURSE);
        $root->add('Existing item', null, \navigation_node::TYPE_SETTING, null, 'existing');

        local_downloadcenter_extend_navigation_course($root, $course, $context);

        $link = $root->get('downloadcenter', \navigation_node::TYPE_SETTING);
        if (!$expected) {
            $this->assertFalse($link);
            $this->assertSame(['existing'], $root->children->get_key_list());
            return;
        }
        $this->assertInstanceOf(\navigation_node::class, $link);
        $this->assertSame(['existing', 'downloadcenter'], $root->children->get_key_list());
        $url = new \moodle_url('/local/downloadcenter/index.php', ['courseid' => $course->id]);
        $this->assertSame($url->out(false), $link->action->out(false));
        $this->assertSame(get_string('navigationlink', 'local_downloadcenter'), $link->text);
        $this->assertSame(\navigation_node::TYPE_SETTING, $link->nodetype);
        $this->assertTrue($link->collapse);
        $this->assertContains('downloadcenterlink', $link->classes);
    }

    /**
     * Course-local capability boundaries.
     *
     * @return array
     */
    public static function navigation_permissions_provider(): array {
        return [
            'allowed' => ['allow', true],
            'explicitly prohibited' => ['prohibit', false],
            'allowed only in a different course' => ['other course', false],
        ];
    }

    /**
     * The link uses the first available anchor in callback priority order, or appends as a fallback.
     *
     * @param array $existing Existing navigation keys in their display order.
     * @param array $expected Expected final display order.
     */
    #[DataProvider('navigation_order_provider')]
    public function test_navigation_link_position(array $existing, array $expected): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $root = \navigation_node::create('Course', null, \navigation_node::TYPE_COURSE);
        foreach ($existing as $key) {
            $type = $key === 'questionbank' ? \navigation_node::TYPE_CONTAINER : \navigation_node::TYPE_SETTING;
            $root->add($key, null, $type, null, $key);
        }

        local_downloadcenter_extend_navigation_course($root, $course, $context);

        $this->assertSame($expected, $root->children->get_key_list());
        $this->assertCount(count($existing) + 1, $root->children);
    }

    /**
     * Anchor combinations include reversed display order to verify explicit callback priority.
     *
     * @return array
     */
    public static function navigation_order_provider(): array {
        return [
            'empty navigation' => [[], ['downloadcenter']],
            'no known anchor' => [['other'], ['other', 'downloadcenter']],
            'question bank' => [['before', 'questionbank', 'after'], ['before', 'downloadcenter', 'questionbank', 'after']],
            'unenrolment' => [['before', 'unenrolself', 'after'], ['before', 'downloadcenter', 'unenrolself', 'after']],
            'filter management' => [['before', 'fitlermanagement', 'after'],
                ['before', 'downloadcenter', 'fitlermanagement', 'after']],
            'question bank takes precedence' => [['unenrolself', 'questionbank'],
                ['unenrolself', 'downloadcenter', 'questionbank']],
            'unenrolment takes precedence' => [['fitlermanagement', 'unenrolself'],
                ['fitlermanagement', 'downloadcenter', 'unenrolself']],
            'all anchors' => [['fitlermanagement', 'unenrolself', 'questionbank'],
                ['fitlermanagement', 'unenrolself', 'downloadcenter', 'questionbank']],
        ];
    }
}
