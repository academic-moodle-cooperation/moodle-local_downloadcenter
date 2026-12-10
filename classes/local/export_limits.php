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

/**
 * Bounded export sizes and course-level concurrency control.
 *
 * @package    local_downloadcenter
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export_limits {
    /** @var int Cumulative uncompressed bytes added to this export. */
    private int $bytes = 0;

    /** @var int Cumulative file count, excluding directory placeholders. */
    private int $count = 0;

    /**
     * Read a positive limit, retaining a finite default for invalid values.
     *
     * @param string $name Setting name.
     * @param int $default Default limit.
     * @return int
     */
    private static function limit(string $name, int $default): int {
        $value = (int)get_config('local_downloadcenter', $name);
        return $value > 0 ? $value : $default;
    }

    /**
     * Return the requested execution-time allowance in seconds.
     *
     * @return int
     */
    public static function max_seconds(): int {
        return self::limit('maxexportseconds', 300);
    }

    /**
     * Prevent concurrent exports of the same course, without waiting for a worker.
     *
     * @param int $courseid Course ID.
     * @return \core\lock\lock
     */
    public static function acquire_lock(int $courseid): \core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('local_downloadcenter');
        $lock = $factory->get_lock('course_' . $courseid, 0, self::max_seconds() + 60);
        if (!$lock) {
            throw new \moodle_exception('exportbusy', 'local_downloadcenter');
        }
        return $lock;
    }

    /**
     * Check file counts and uncompressed sizes before sending ZIP headers.
     *
     * @param array $files ZIP paths mapped to stored files, strings, content arrays or null directories.
     */
    public static function check(array $files): void {
        (new self())->add_files($files);
    }

    /**
     * Account for newly added files without repeatedly scanning earlier activities.
     *
     * @param array $files Newly added stored files, content arrays, disk paths or null directories.
     */
    public function add_files(array $files): void {
        foreach ($files as $file) {
            if ($file === null) {
                continue;
            }
            $this->count++;
            if ($file instanceof \stored_file) {
                $this->bytes += $file->get_filesize();
            } else if (is_array($file)) {
                $this->bytes += strlen((string)reset($file));
            } else {
                $this->bytes += filesize($file);
            }
            self::check_totals($this->bytes, $this->count);
        }
    }

    /**
     * Reject oversized HTML before running the HTML purifier.
     *
     * @param string $content HTML source.
     */
    public static function check_html(string $content): void {
        self::check_totals(strlen($content), 1);
    }

    /**
     * Enforce finite export limits shared by generated and stored files.
     *
     * @param int $bytes Total uncompressed size.
     * @param int $count Number of files, excluding directory placeholders.
     */
    private static function check_totals(int $bytes, int $count): void {
        $size = self::limit('maxexportsize', 256);
        $files = self::limit('maxexportfiles', 10000);
        if ($bytes > $size * 1024 * 1024 || $count > $files) {
            throw new \moodle_exception('exportlimit', 'local_downloadcenter', '', (object)[
                'size' => $size, 'files' => $files,
            ]);
        }
    }
}
