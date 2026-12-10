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

use Behat\Gherkin\Node\TableNode;
use Behat\Mink\Exception\ExpectationException;

/**
 * HTTP download and ZIP assertions for Downloadcenter acceptance tests.
 *
 * @package    local_downloadcenter
 * @category   test
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_downloadcenter extends behat_base {
    /** @var array|null Archive paths and contents for the current scenario. */
    private ?array $zipfiles = null;

    /**
     * Submit the visible form with the browser's authenticated session.
     *
     * Downloads use HTTP so that non-JavaScript and Selenium profiles can inspect
     * binary responses alike. The real endpoint checks login, CSRF and selections;
     * no exporter method is called from the test process.
     *
     * @When I download the selected Downloadcenter resources
     */
    public function download_selected_resources(): void {
        global $CFG;
        $this->zipfiles = null;
        $button = $this->find_button(get_string('createzip', 'local_downloadcenter'));
        $form = $button->find('xpath', 'ancestor::form');
        if (!$form) {
            throw new ExpectationException('Downloadcenter submit button has no form.', $this->getSession());
        }
        $url = $form->getAttribute('action');
        $expectedpath = '/local/downloadcenter/index.php';
        if (!str_starts_with($url, $CFG->wwwroot . $expectedpath)) {
            throw new ExpectationException('Not on the Downloadcenter download form.', $this->getSession());
        }
        $params = [];
        foreach ($form->findAll('css', 'input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type') ?? 'text');
            if (!$name || $input->hasAttribute('disabled') || in_array($type, ['submit', 'button', 'reset'])) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio']) && !$input->isChecked()) {
                continue;
            }
            $params[$name] = $input->getValue();
        }
        $params[$button->getAttribute('name')] = $button->getValue();
        $cookiename = 'MoodleSession' . $CFG->sessioncookie;
        $cookie = $this->getSession()->getCookie($cookiename);
        if (!$cookie) {
            throw new ExpectationException('Browser has no authenticated Moodle session cookie.', $this->getSession());
        }
        $curl = new curl();
        $response = $curl->post($url, $params, [
            'CURLOPT_COOKIE' => $cookiename . '=' . $cookie,
            'CURLOPT_FOLLOWLOCATION' => false,
            'CURLOPT_TIMEOUT' => 30,
        ]);
        $status = (int)($curl->get_info()['http_code'] ?? 0);
        if ($status !== 200 || !str_starts_with($response, "PK\x03\x04")) {
            throw new ExpectationException('Expected a ZIP from the submitted form; HTTP status ' . $status .
                ', response starts with: ' . substr(strip_tags($response), 0, 300), $this->getSession());
        }
        $path = make_request_directory() . '/downloadcenter.zip';
        file_put_contents($path, $response);
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new ExpectationException('Downloadcenter returned an invalid ZIP.', $this->getSession());
        }
        $this->zipfiles = [];
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                $content = $zip->getFromIndex($i);
                if ($name === false || $content === false) {
                    throw new ExpectationException('Could not read an exported ZIP entry.', $this->getSession());
                }
                $this->zipfiles[$name] = $content;
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Assert permitted controls and forbidden files, paths or content in the ZIP.
     *
     * @Then the Downloadcenter ZIP should satisfy:
     * @param TableNode $table Assertion type and expected filename/marker.
     */
    public function zip_should_satisfy(TableNode $table): void {
        $files = $this->require_zip();
        foreach ($table->getRows() as [$assertion, $expected]) {
            $matches = match ($assertion) {
                'contains file', 'excludes file' => array_filter(
                    array_keys($files),
                    fn($path) => basename($path) === $expected
                ),
                'contains path text', 'excludes path text' => array_filter(
                    array_keys($files),
                    fn($path) => str_contains($path, $expected)
                ),
                'contains text', 'excludes text' => array_filter(
                    $files,
                    fn($content) => str_contains($content, $expected)
                ),
                default => throw new coding_exception('Unknown ZIP assertion: ' . $assertion),
            };
            $shouldcontain = str_starts_with($assertion, 'contains');
            if ((bool)$matches !== $shouldcontain) {
                throw new ExpectationException('ZIP assertion failed: ' . $assertion . ' "' . $expected .
                    '". Archive paths: ' . implode(', ', array_keys($files)), $this->getSession());
            }
        }
    }

    /**
     * Assert the number of exported files with a given basename.
     *
     * @Then the Downloadcenter ZIP should contain :count files named :filename
     * @param int $count Expected number of files.
     * @param string $filename Basename or shell wildcard pattern.
     */
    public function zip_file_count(int $count, string $filename): void {
        $actual = count(array_filter(array_keys($this->require_zip()), fn($path) => fnmatch($filename, basename($path))));
        if ($actual !== $count) {
            throw new ExpectationException("Expected $count files named $filename; found $actual.", $this->getSession());
        }
    }

    /**
     * Assert the normal module denies the tested user's capability.
     *
     * @Then user :username should lack capability :capability in activity :activity
     * @param string $username Test username.
     * @param string $capability Capability name.
     * @param string $activity Activity name.
     */
    public function user_should_lack_capability(string $username, string $capability, string $activity): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $cmid = $DB->get_field_sql('SELECT cm.id FROM {course_modules} cm
            JOIN {modules} m ON m.id = cm.module
            JOIN {book} b ON b.id = cm.instance AND m.name = :module
            WHERE b.name = :name', ['module' => 'book', 'name' => $activity], MUST_EXIST);
        if (has_capability($capability, context_module::instance($cmid), $userid)) {
            throw new ExpectationException("Fixture error: $username has $capability.", $this->getSession());
        }
    }

    /**
     * Return a successfully downloaded archive or report a missing download.
     *
     * @return array Archive paths and contents.
     */
    private function require_zip(): array {
        if ($this->zipfiles === null) {
            throw new ExpectationException('Download a ZIP before asserting its contents.', $this->getSession());
        }
        return $this->zipfiles;
    }
}
