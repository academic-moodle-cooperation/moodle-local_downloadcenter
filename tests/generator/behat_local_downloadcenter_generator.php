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
 * Behat generators for Downloadcenter activity export fixtures.
 *
 * @package    local_downloadcenter
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_downloadcenter_generator extends behat_generator_base {
    /**
     * Declare the activity export fixture entity.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'export fixtures' => [
                'singular' => 'export fixture',
                'datagenerator' => 'export_fixture',
                'required' => ['course', 'scenario'],
                'switchids' => ['course' => 'course'],
            ],
        ];
    }
}
