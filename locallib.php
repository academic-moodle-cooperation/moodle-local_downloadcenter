<?php
// This file is part of local_downloadcenter for Moodle - http://moodle.org/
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

/**
 * Download center plugin
 *
 * @package       local_downloadcenter
 * @author        Simeon Naydenov (moniNaydenov@gmail.com)
 * @copyright     2020 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license       http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_downloadcenter_factory {
    /**
     * Name of the generated table of contents file in the ZIP archive.
     */
    const INDEX_FILENAME = 'index.html';

    /**
     * @var mixed|object
     */
    private $course;
    /**
     * @var mixed|object
     */
    private $user;
    /**
     * @var array
     */
    private $sortedresources;
    /**
     * @var array
     */
    private $filteredresources;
    /**
     * @var array
     */
    private $downloadoptions;
    /**
     * @var array
     */
    private $availableresources = [
        'resource',
        'folder',
        'publication',
        'page',
        'book',
        'lightboxgallery',
        'assign',
        'glossary',
        'etherpadlite',
        'subsection',
    ];
    /**
     * @var array
     */
    private $jsnames = [];

    /**
     * local_downloadcenter_factory constructor.
     * @param mixed|object $course
     * @param mixed|object $user
     */
    public function __construct($course, $user) {
        $this->course = $course;
        $this->user = $user;
        $this->downloadoptions = [
            'createindex' => true,
            'filesrealnames' => false,
            'addnumbering' => false,
        ];
    }

    /**
     * Returns an array of all the resources for the download center of the course for the user.
     *
     * @return array
     * @throws coding_exception
     * @throws dml_exception
     * @throws moodle_exception
     */
    public function get_resources_for_user() {
        global $DB, $CFG;

        // Only downloadable resources should be shown!
        if (!empty($this->sortedresources)) {
            return $this->sortedresources;
        }

        $modinfo = get_fast_modinfo($this->course);
        $usesections = course_format_uses_sections($this->course->format);
        $canviewhiddensections = has_capability(
            'moodle/course:viewhiddensections',
            context_course::instance($this->course->id)
        );
        $canviewhiddenactivities = has_capability(
            'moodle/course:viewhiddenactivities',
            context_course::instance($this->course->id)
        );
        $sorted = [];
        if ($usesections) {
            $sections = $DB->get_records('course_sections', ['course' => $this->course->id], 'section');
            // Thanks to https://github.com/marinaglancy for the fix!
            $max = course_get_format($this->course)->get_format_options()['numsections'] ?? count($sections);
            $unnamedsections = [];
            $namedsections = [];
            foreach ($sections as $section) {
                if (intval($section->section) > $max) {
                    break;
                }
                if (!isset($sorted[$section->section]) && ($section->visible || $canviewhiddensections)) {
                    $sorted[$section->section] = new stdClass();
                    $title = trim(get_section_name($this->course, $section->section));
                    $title = self::shorten_filename($title);
                    $sorted[$section->section]->title = $title;
                    $sorted[$section->section]->visible = $section->visible;
                    // Item id is needed to find the corresponding subsection.
                    $sorted[$section->section]->itemid = $section->itemid;
                    if (empty($title)) {
                        $unnamedsections[] = $section->section;
                    } else {
                        $namedsections[$title] = true;
                    }
                    $sorted[$section->section]->res = [];
                }
            }

            foreach ($unnamedsections as $sectionid) {
                $untitled = get_string('untitled', 'local_downloadcenter');
                $title = $untitled;
                $i = 1;
                while (isset($namedsections[$title])) {
                    $title = $untitled . ' ' . strval($i);
                    $i++;
                }
                $namedsections[$title] = true;
                $sorted[$sectionid]->title = $title;
            }
        } else {
            $sorted['default'] = new stdClass();
            $sorted['default']->title = '0';
            $sorted['default']->res = [];
            $sorted['default']->itemid = -1;
        }
        $cms = [];
        $resources = [];
        foreach ($modinfo->cms as $cm) {
            if (!in_array($cm->modname, $this->availableresources)) {
                continue;
            }
            if (!$cm->uservisible && $cm->modname != 'subsection') {
                continue;
            }
            if (!$cm->has_view() && $cm->modname != 'folder' && $cm->modname != 'subsection') {
                // Exclude label and similar!
                continue;
            }
            $cms[$cm->id] = $cm;
            $resources[$cm->modname][] = $cm->instance;
        }

        // Preload instances!
        foreach ($resources as $modname => $instances) {
            $resources[$modname] = $DB->get_records_list($modname, 'id', $instances, 'id');
        }
        $availablesections = array_keys($sorted);
        $currentsection = '';
        foreach ($cms as $cm) {
            if (!isset($resources[$cm->modname][$cm->instance])) {
                continue;
            }
            $resource = $resources[$cm->modname][$cm->instance];

            if ($usesections) {
                if ($cm->sectionnum !== $currentsection) {
                    $currentsection = $cm->sectionnum;
                }
                if (!in_array($currentsection, $availablesections)) {
                    continue;
                }
            } else {
                $currentsection = 'default';
            }

            if ($cm->is_stealth() &&  !$canviewhiddenactivities) {
                continue; // Don't allow stealth activities for students!
            }

            $cmcontext = context_module::instance($cm->id);
            if (
                $cm->modname == 'book' && (!has_capability('mod/book:read', $cmcontext) ||
                    !has_capability('booktool/print:print', $cmcontext))
            ) {
                continue;
            }
            if ($cm->modname == 'glossary') {
                if (!has_capability('mod/glossary:manageentries', $cmcontext) && !$resource->allowprintview) {
                    continue;
                }
            }

            if (!isset($this->jsnames[$cm->modname]) && $cm->modname != 'subsection') {
                $this->jsnames[$cm->modname] = get_string('modulenameplural', 'mod_' . $cm->modname);
            }

            $icon = '<img src="' . $cm->get_icon_url() . '" class="activityicon" alt="' . $cm->get_module_type_name() . '" /> ';
            $res = new stdClass();
            $res->icon = $icon;
            $res->cmid = $cm->id;
            $res->name = $cm->get_formatted_name();
            $res->modname = $cm->modname;
            $res->instanceid = $cm->instance;
            $res->resource = $resource;
            $res->cm = $cm;
            $res->visible = $cm->visible;
            $res->isstealth = $cm->is_stealth();
            $res->context = $cmcontext;
            $sorted[$currentsection]->res[] = $res;
        }

        $this->replace_subsection_resources($sorted);

        // Filter out subsections.
        $filtered = [];
        foreach ($sorted as $section) {
            if (empty($section->itemid)) {
                $filtered[] = $section;
            }
        }

        $this->sortedresources = $filtered;

        return $filtered;
    }

    /**
     * Replaces the subsection resource with the actual resources from the subsection.
     *
     * @param array $sections All sections with the resources.
     */
    private function replace_subsection_resources(&$sections) {
        foreach ($sections as $section) {
            $resources = $section->res;
            $newresources = [];
            foreach ($resources as $resource) {
                if ($resource->modname == 'subsection') {
                    $subsectionresources = $this->get_resources_from_subsection($sections, $resource->instanceid);
                    foreach ($subsectionresources as $subresource) {
                        $subresource->issubresource = true;
                        $subresource->subsectionname = $resource->name;
                        $subresource->subsectioncmid = $resource->cmid;
                        $newresources[] = $subresource;
                    }
                } else {
                    $newresources[] = $resource;
                }
            }
            $section->res = $newresources;
        }
    }

    /**
     * Returns all the resources from a subsection.
     *
     * @param array $allsections
     * @param int $sectionitemid
     * @return array
     */
    private function get_resources_from_subsection($allsections, $sectionitemid) {
        $subsection = $this->get_subsection_from_sections($allsections, $sectionitemid);
        return $subsection->res;
    }

    /**
     * Returns a subsection from all sections based on the section item id.
     *
     * @param array $allsections
     * @param int $sectionitemid
     * @return stdClass|null
     */
    private function get_subsection_from_sections($allsections, $sectionitemid) {
        foreach ($allsections as $section) {
            if ($section->itemid == $sectionitemid) {
                return $section;
            }
        }
        return null;
    }

    /**
     * Returns the module names for the JS.
     *
     * @return array
     */
    public function get_js_modnames() {
        return [$this->jsnames];
    }

    /**
     * Checks if the resource is in a subsection.
     *
     * @param mixed $resource
     * @return bool
     */
    public function is_subsection_resource($resource) {
        return !empty($resource->issubresource);
    }

    /**
     * Filters out empty sections from the resource list.
     *
     * @return array Containing only the sections with resources.
     */
    private function filter_empty_sections() {
        $sections = [];
        $filteredresources = $this->filteredresources;
        foreach ($filteredresources as $section) {
            if (!empty($section->res)) {
                $sections[] = $section;
            }
        }
        return $sections;
    }

    /**
     * Match ZipStream's wildcard replacement before comparing names or building links.
     *
     * @param string $path Cleaned file name or archive path.
     * @return string
     */
    private static function replace_zip_wildcards(string $path): string {
        return str_replace(['*', '?'], '_', $path);
    }

    /**
     * Reserve all requested names before assigning suffixes, including names such as Topic1.
     *
     * @param array $paths Cleaned, shortened paths keyed by section, subsection or activity.
     * @param callable|null $occupied Checks a candidate against entries written by earlier activities.
     * @return Generator Unique archive paths with their original keys.
     */
    private static function unique_paths(array $paths, ?callable $occupied = null): Generator {
        $reserved = array_count_values($paths);
        $nextsuffix = [];
        foreach ($paths as $key => $path) {
            $candidate = $path;
            if ($reserved[$path] > 1 || ($occupied && $occupied($key, $path))) {
                $number = $nextsuffix[$path] ?? 1;
                $separator = strrpos($path, '/');
                $parent = $separator === false ? '' : substr($path, 0, $separator + 1);
                $name = substr($path, strlen($parent));
                do {
                    $suffix = (string)$number++;
                    $candidate = $parent . self::shorten_filename($name, 64 - strlen($suffix)) . $suffix;
                } while (isset($reserved[$candidate]) || ($occupied && $occupied($key, $candidate)));
                $nextsuffix[$path] = $number;
                $reserved[$candidate] = 1;
            }
            yield $key => $candidate;
        }
    }

    /**
     * Return selected resources keyed by their final section directory in course order.
     *
     * @return array
     */
    private function section_pathnames() {
        $sections = $this->filter_empty_sections();
        $prefixformat = '%0' . strlen(count($sections)) . 'd';
        $paths = [];
        foreach ($sections as $key => $section) {
            $name = self::replace_zip_wildcards(clean_filename(html_entity_decode($section->title)));
            if ($this->downloadoptions['addnumbering']) {
                $name = sprintf($prefixformat, $key + 1) . '_' . $name;
            }
            $paths[$key] = self::shorten_filename($name);
        }

        $pathlist = [];
        foreach (self::unique_paths($paths) as $key => $path) {
            $pathlist[$path] = $sections[$key]->res;
        }
        return $pathlist;
    }

    /**
     * Preprocesses resource names for subsections, handling duplicate names and optional prefix numbering.
     *
     * If $addprefixnumbering is false: Finds all resources that are in a subsection and adds suffix numbering to resource
     * names that are duplicate.
     *
     * If $addprefixnumbering is true: Adds a numeric prefix to all subsection names and resource names, regardless of duplicates.
     *
     * Returns the modified $resources array, with updated name and subsectionname properties.
     *
     * @param array $resources Array of resource objects.
     * @param bool $addprefixnumbering If true, all names get a numeric prefix; if false, only duplicates get a suffix.
     * @return array The modified array of resource objects, with updated name and subsectionname properties.
     */
    private function preprocess_resource_names($resources, $addprefixnumbering) {
        if (!$addprefixnumbering) {
            $subsections = [];
            foreach ($resources as $res) {
                if ($this->is_subsection_resource($res)) {
                    $name = clean_filename(html_entity_decode($res->subsectionname));
                    $subsections[$res->subsectioncmid] = self::shorten_filename(self::replace_zip_wildcards($name));
                }
            }
            $subsections = iterator_to_array(self::unique_paths($subsections));
            foreach ($resources as $res) {
                $res->name = html_entity_decode($res->name);
                if ($this->is_subsection_resource($res)) {
                    $res->subsectionname = $subsections[$res->subsectioncmid];
                }
            }
        } else {
            $resourceindex = 0;
            $subresourceindex = 1;
            $currentsubseccmid = -1;
            $count = count($resources);
            $prefixformat = '%0' . strlen($count) . 'd';
            foreach ($resources as $res) {
                if ($this->is_subsection_resource($res)) {
                    if ($currentsubseccmid != $res->subsectioncmid) {
                        $currentsubseccmid = $res->subsectioncmid;
                        $subresourceindex = 1;
                        $resourceindex++;
                    }
                    $name = clean_filename(html_entity_decode($res->subsectionname));
                    $name = sprintf($prefixformat, $resourceindex) . '_' . self::replace_zip_wildcards($name);
                    $res->subsectionname = self::shorten_filename($name);
                    $res->name = sprintf($prefixformat, $subresourceindex) . '_' . $res->name;
                    $res->prefixindex = sprintf($prefixformat, $subresourceindex);
                    $subresourceindex++;
                } else {
                    $resourceindex++;
                    $res->name = sprintf($prefixformat, $resourceindex) . '_' . $res->name;
                    $res->prefixindex = sprintf($prefixformat, $resourceindex);
                }
            }
        }
        return $resources;
    }

    /**
     * Handles the mod type resource files.
     *
     * @param mixed $resource The resource being handled.
     * @param string $resdir The directory where the resource files are saved at the end in the ZIP.
     * @param array $filelist The array of files to be included in the ZIP with its files.
     * @param string $basedir The base directory for the resource files.
     * @return void
     */
    private function handle_resource($resource, $resdir, &$filelist, $basedir) {
        $fs = get_file_storage();
        $filesrealnames = $this->downloadoptions['filesrealnames'];
        $addnumbering = $this->downloadoptions['addnumbering'];
        $context = $resource->context;
        $files = $fs->get_area_files($context->id, 'mod_resource', 'content', 0, 'sortorder DESC, id ASC', false);
        $file = array_shift($files); // Get only the first file - such are the requirements!

        $sourcename = self::replace_zip_wildcards($file->get_filename());
        if ($filesrealnames) {
            $realfilename = $sourcename;
            if ($addnumbering) {
                $realfilename = $resource->prefixindex . '_' . $realfilename;
            }
            if ($this->is_subsection_resource($resource)) {
                $filename = $basedir . '/' . $resource->subsectionname . '/' .
                    self::shorten_filename(clean_filename($realfilename));
            } else {
                $filename = $basedir . '/' . self::shorten_filename(clean_filename($realfilename));
            }
        } else {
            $filename = $resdir;
        }
        // A file can replace its own directory placeholder when the title already includes the extension.
        unset($filelist[$resdir]);

        $extension = pathinfo($sourcename, PATHINFO_EXTENSION);
        $extension = $extension === '' ? '' : '.' . $extension;
        if ($extension !== '' && str_ends_with(core_text::strtolower($filename), core_text::strtolower($extension))) {
            // Retain a matching author-supplied suffix without adding it twice.
            $extension = mb_substr($filename, -mb_strlen($extension));
            $filename = mb_substr($filename, 0, -mb_strlen($extension));
        }
        $fullfilename = $filename . $extension;
        $filei = 1;
        while (array_key_exists($fullfilename, $filelist)) {
            $fullfilename = $filename . '_' . $filei . $extension;
            $filei++;
        }
        $filelist[$fullfilename] = $file;
    }

    /**
     * Handles the mod type publication files.
     *
     * @param mixed $resource The resource being handled.
     * @param string $resdir The directory where the resource files are saved at the end in the ZIP.
     * @param array $filelist The array of files to be included in the ZIP with its files.
     * @return void
     */
    private function handle_publication($resource, $resdir, &$filelist) {
        global $DB, $USER, $CFG;
        if ((int)$resource->resource->mode === PUBLICATION_MODE_IMPORT) {
            $publication = new publication($resource->cm, $this->course, $resource->context);
            if ($publication->get_mode() === PUBLICATION_MODE_ASSIGN_TEAMSUBMISSION) {
                $this->handle_publication_team_files($publication, $resdir, $filelist);
                return;
            }
        }

        $userfields = \core_user\fields::for_userpic();
        $context = $resource->context;
        $fs = get_file_storage();

        $cm = $resource->cm;

        $conditions = [];
        $conditions['publication'] = $resource->instanceid;

        // Find out current groups mode.
        $currentgroup = groups_get_activity_group($cm, true);

        // Get all ppl that are allowed to submit assignments.
        [$esql, $params] = get_enrolled_sql($context, 'mod/publication:view', $currentgroup);
        $showall = false;

        if (
            has_capability('mod/publication:approve', $context) ||
            has_capability('mod/publication:grantextension', $context)
        ) {
            $showall = true;
        }

        if ($showall) {
            $sql = 'SELECT u.id FROM {user} u ' .
                'LEFT JOIN (' . $esql . ') eu ON eu.id=u.id ' .
                'WHERE u.deleted = 0 AND eu.id=u.id';
        } else {
            $sql = 'SELECT u.id FROM {user} u ' .
                'LEFT JOIN (' . $esql . ') eu ON eu.id=u.id ' .
                'LEFT JOIN {publication_file} files ON (u.id = files.userid) ' .
                'WHERE u.deleted = 0 AND eu.id=u.id ' .
                'AND files.publication = ' . $resource->instanceid . ' ';

            $where = [];

            if ($resource->resource->obtainteacherapproval) {
                // Need teacher approval.
                $where[] = 'files.teacherapproval = 1';
            }
            if ($resource->resource->obtainstudentapproval) {
                $where[] = 'files.studentapproval = 1';
            }

            if (!empty($where)) {
                $sql .= ' AND (u.id = :downloadcenterownerid OR (' . implode(' AND ', $where) . ')) ';
                $params['downloadcenterownerid'] = $USER->id;
            }
            $sql .= 'GROUP BY u.id';
        }

        $users = $DB->get_records_sql($sql, $params);

        if (!empty($users)) {
            $users = array_keys($users);
        }

        // If groupmembersonly used, remove users who are not in any group.
        if ($users && !empty($CFG->enablegroupmembersonly) && $cm->groupmembersonly) {
            if ($groupingusers = groups_get_grouping_members($cm->groupingid, 'u.id', 'u.id')) {
                $users = array_intersect($users, array_keys($groupingusers));
            }
        }

        $userfields = [];
        foreach (\core_user\fields::get_name_fields() as $field) {
            $userfields[$field] = $field;
        }
        $userfields['id'] = 'id';
        $userfields['username'] = 'username';
        $userfields = implode(', ', $userfields);

        $viewfullnames = has_capability('moodle/site:viewfullnames', $context);

        // Get all files from each user.
        foreach ($users as $uploader) {
            $auserid = $uploader;

            $conditions['userid'] = $uploader;
            $records = $DB->get_records('publication_file', $conditions);

            // Get user firstname/lastname.
            $auser = $DB->get_record('user', ['id' => $auserid], $userfields);

            foreach ($records as $record) {
                $hasteacherapproval = !$resource->resource->obtainteacherapproval || $record->teacherapproval == 1;
                $hasstudentapproval = !$resource->resource->obtainstudentapproval || $record->studentapproval == 1;
                $haspermission = $auser->id == $USER->id || $hasteacherapproval && $hasstudentapproval;

                if (has_capability('mod/publication:approve', $context) || $haspermission) {
                    // Is teacher or file is public.

                    $file = $fs->get_file_by_id($record->fileid);

                    // Get files new name.
                    $fileext = strstr($file->get_filename(), '.');
                    $fileoriginal = str_replace($fileext, '', $file->get_filename());
                    $fileforzipname = clean_filename(($viewfullnames ? (fullname($auser) . '_') : '') .
                        $fileoriginal . '_' . $auserid . $fileext);
                    $fileforzipname = $resdir . '/' . self::shorten_filename($fileforzipname);
                    // Save file name to array for zipping.
                    $filelist[$fileforzipname] = $file;
                }
            }
        } // End of foreach.
    }

    /**
     * Collect imported file submissions using Publication's group ownership and approval rules.
     *
     * @param publication $publication Student folder importing a team assignment.
     * @param string $resdir Archive directory.
     * @param array $filelist Archive entries.
     */
    private function handle_publication_team_files(publication $publication, string $resdir, array &$filelist): void {
        global $DB, $USER;
        $instance = $publication->get_instance();
        $cm = $publication->get_coursemodule();
        $context = $publication->get_context();
        $groupingid = $DB->get_field('assign', 'teamsubmissiongroupingid', [
            'id' => $instance->importfrom,
            'course' => $instance->course,
        ], MUST_EXIST);
        $groupids = $publication->get_groups($groupingid);
        $currentgroup = groups_get_activity_group($cm, true);
        if ($currentgroup) {
            $groupids = array_intersect($groupids, [$currentgroup]);
        } else if (
            groups_get_activity_groupmode($cm) == SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $context)
        ) {
            $allowedgroups = groups_get_activity_allowed_groups($cm) ?: [];
            $groupids = array_intersect($groupids, array_keys($allowedgroups));
        }

        $canapprove = has_capability('mod/publication:approve', $context);
        $shownames = $canapprove || (method_exists($publication, 'get_effective_show_setting') &&
            $publication->get_effective_show_setting('showgroupnames'));
        $fs = get_file_storage();
        foreach ($groupids as $groupid) {
            $prefix = '';
            if ($shownames) {
                $groupname = $groupid ? groups_get_group_name($groupid) : get_string('defaultteam', 'assign');
                $prefix = $groupname . '_';
            }
            // Publication stores the owning group's ID in userid for these imports.
            $records = $DB->get_records('publication_file', [
                'publication' => $instance->id, 'userid' => $groupid, 'type' => PUBLICATION_MODE_IMPORT,
            ], 'id');
            foreach ($records as $record) {
                if (!$canapprove && !$publication->has_filepermission($record->fileid, $USER->id)) {
                    continue;
                }
                $file = $fs->get_file_by_id($record->fileid);
                if (!$file) {
                    continue;
                }
                $name = clean_filename($prefix . $file->get_filename());
                $path = $resdir . '/' . self::shorten_filename($name);
                $counter = 2;
                while (array_key_exists($path, $filelist)) {
                    $suffix = $counter++ . '_';
                    $path = $resdir . '/' . $suffix . self::shorten_filename($name, 64 - strlen($suffix));
                }
                $filelist[$path] = $file;
            }
        }
    }

    /**
     * Handles the mod type page files.
     *
     * @param mixed $resource The resource being handled.
     * @param string $resdir The directory where the resource files are saved at the end in the ZIP.
     * @param array $filelist Array of files to be included in the ZIP with its data.
     * @return void
     */
    private function handle_page($resource, $resdir, &$filelist) {
        $fs = get_file_storage();
        $context = $resource->context;
        $fsfiles = $fs->get_area_files($context->id, 'mod_page', 'content');
        if (count($fsfiles) > 0) {
            foreach ($fsfiles as $file) {
                if ($file->get_filesize() == 0) {
                    continue;
                }
                $filename = $resdir . '/data' . $file->get_filepath() . $file->get_filename();
                $filelist[$filename] = $file;
            }
        }
        $filename = $resdir . '.html';
        $content = str_replace('@@PLUGINFILE@@', rawurlencode(basename($resdir)) . '/data', $resource->resource->content);
        $content = self::convert_content_to_html_doc($resource->name, $content);
        $filelist[$filename] = [$content]; // Needs to be array to be saved as file.
    }

    /**
     * Handles the mod type book files.
     *
     * @param mixed $resource The resource object being handled.
     * @param string $resdir The directory where the resource files are saved at the end in the ZIP.
     * @param array $filelist Array of files to be included in the ZIP with its data.
     * @return void
     */
    private function handle_book($resource, $resdir, &$filelist) {
        global $PAGE, $OUTPUT, $DB, $CFG;
        $context = $resource->context;
        require_capability('mod/book:read', $context);
        require_capability('booktool/print:print', $context);
        $fs = get_file_storage();
        $bookrenderer = $PAGE->get_renderer('booktool_print');
        $book = $resource->resource;
        $cm = $resource->cm;
        $chapters = book_preload_chapters($book);
        // Match the print view: hidden chapters are not part of the exported book.
        $visiblechapters = array_filter($chapters, fn($chapter) => !$chapter->hidden);

        $fsfiles = $fs->get_area_files($context->id, 'mod_book', 'chapter');
        if (count($fsfiles) > 0) {
            foreach ($fsfiles as $file) {
                if ($file->get_filesize() == 0 || !isset($visiblechapters[$file->get_itemid()])) {
                    continue;
                }
                // Preserve chapter boundaries and filenames so exported links resolve without collisions.
                $filename = $resdir . '/data/' . $file->get_itemid() . $file->get_filepath() . $file->get_filename();
                $filelist[$filename] = $file;
            }
        }
        $filename = $resdir . '.html';

        // Taken from mod/book/tool/print/index.php!
        $allchapters = $DB->get_records('book_chapters', ['bookid' => $book->id], 'pagenum');

        $book->intro = str_replace('@@PLUGINFILE@@', 'data', $book->intro);
        $content = '<a name="top"></a>';
        $content .= $OUTPUT->heading(format_string($book->name, true, ['context' => $context]), 1);
        $content .= '<p class="book_summary">' .
            format_text($book->intro, $book->introformat, ['noclean' => true, 'context' => $context])  .
            '</p>';

        $toc = $bookrenderer->render_print_book_toc($chapters, $book, $cm);
        $content .= $toc;
        // Chapters!
        $link1 = $CFG->wwwroot . '/mod/book/view.php?id=' . $this->course->id . '&chapterid=';
        $link2 = $CFG->wwwroot . '/mod/book/view.php?id=' . $this->course->id;
        foreach ($chapters as $ch) {
            $chapter = $allchapters[$ch->id];
            if ($chapter->hidden) {
                continue;
            }
            $content .= '<div class="book_chapter"><a name="ch' . $ch->id . '"></a>';
            $title = book_get_chapter_title($chapter->id, $chapters, $book, $context);
            if (!$book->customtitles) {
                if (!$chapter->subchapter) {
                    $content .= $OUTPUT->heading($title);
                } else {
                    $content .= $OUTPUT->heading($title, 3);
                }
            }
            $chaptercontent = str_replace($link1, '#ch', $chapter->content);
            $chaptercontent = str_replace($link2, '#top', $chaptercontent);

            $chaptercontent = str_replace(
                '@@PLUGINFILE@@',
                rawurlencode(basename($resdir)) . '/data/' . $chapter->id,
                $chaptercontent
            );
            $content .= format_text(
                $chaptercontent,
                $chapter->contentformat,
                ['noclean' => true, 'context' => $context]
            );
            $content .= '</div>';
            $content .= '<a href="#toc">&uarr; ' . get_string('top', 'mod_book') . '</a>';
        }
        $content = self::convert_content_to_html_doc($resource->name, $content);
        $filelist[$filename] = [$content]; // Needs to be array to be saved as file.
    }

    /**
     * Handles the mod type lightboxgallery files.
     *
     * @param mixed $resource The resource object being handled.
     * @param string $resdir The directory where the resource files are saved at the end in the ZIP.
     * @param array $filelist Array of files to be included in the ZIP with its data.
     * @return void
     */
    private function handle_lightboxgallery($resource, $resdir, &$filelist) {
        $context = $resource->context;
        $fs = get_file_storage();
        $files = $fs->get_area_files($context->id, 'mod_lightboxgallery', 'gallery_images');

        foreach ($files as $storedfile) {
            if (!$storedfile->is_valid_image()) {
                continue;
            }

            $filename = $resdir . '/' . self::shorten_filename($storedfile->get_filename());
            $filelist[$filename] = $storedfile;
        }
    }

    /**
     * Handles the mod type assign files.
     *
     * @param mixed $resource The resource object being handled.
     * @param string $resdir The directory where the resource files are saved at the end in the ZIP.
     * @param array $filelist Array of files to be included in the ZIP with its data.
     * @return void
     */
    private function handle_assign($resource, $resdir, &$filelist) {
        global $CFG, $DB, $USER;
        $context = $resource->context;
        $fs = get_file_storage();
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        require_once($CFG->dirroot . '/mod/assign/externallib.php');
        require_capability('mod/assign:view', $context);
        $assign = new assign($context, $resource->cm, $this->course);
        $assign->update_effective_access($USER->id);
        $isstudent = !has_any_capability(['mod/assign:viewgrades', 'mod/assign:grade'], $context);

        if ($assign->show_intro()) {
            if ($assign->should_provide_intro_attachments($USER->id)) {
                $fsfiles = $fs->get_area_files($context->id, 'mod_assign', 'introattachment', 0, 'id', false);
                foreach ($fsfiles as $file) {
                    if ($file->get_filesize() == 0) {
                        continue;
                    }
                    $filename = $resdir . '/intro' . $file->get_filepath() .
                        self::shorten_filename($file->get_filename());
                    $filelist[$filename] = $file;
                }
            }
            $fsfiles = $fs->get_area_files($context->id, 'mod_assign', 'intro', 0, 'id', false);
            foreach ($fsfiles as $file) {
                if ($file->get_filesize() == 0) {
                    continue;
                }
                $filename = $resdir . '/intro/files' . $file->get_filepath() . $file->get_filename();
                $filelist[$filename] = $file;
            }
            $introtitle = get_string('description') . ' ' . $resource->name;
            $introcontent = str_replace('@@PLUGINFILE@@', 'files', $assign->get_instance()->intro);
            $introcontent = self::convert_content_to_html_doc($introtitle, $introcontent);
            $filelist[$resdir . '/intro/intro.html'] = [$introcontent];
        }

        $submissionsstr = get_string('gradeitem:submissions', 'assign');
        $assignplugins = $assign->get_submission_plugins();
        $feedbackplugins = $assign->get_feedback_plugins();

        $params = ['assignment' => $resource->instanceid];
        if ($isstudent) {
            // When student, fetch only own submissions!
            $submissions = $assign->get_all_submissions($USER->id);
        } else {
            $submissions = [];
            $participants = [];
            if ($assign->can_view_grades()) {
                if (
                    groups_get_activity_groupmode($resource->cm) == SEPARATEGROUPS &&
                        !has_capability('moodle/site:accessallgroups', $context)
                ) {
                    foreach (groups_get_activity_allowed_groups($resource->cm) as $group) {
                        $participants += $assign->list_participants($group->id, true);
                    }
                } else {
                    $participants = $assign->list_participants(0, true);
                }
                $submissions = $DB->get_records('assign_submission', $params, 'attemptnumber ASC, id ASC');
            }
        }
        $owners = [];
        foreach ($submissions as $submission) {
            if (!$isstudent) {
                if ($submission->userid) {
                    if (!isset($participants[$submission->userid]) || !$assign->can_view_submission($submission->userid)) {
                        continue;
                    }
                } else {
                    $members = $assign->get_submission_group_members($submission->groupid, true, true);
                    $permitted = false;
                    foreach ($members as $member) {
                        if (isset($participants[$member->id]) && $assign->can_view_submission($member->id)) {
                            $permitted = true;
                            break;
                        }
                    }
                    if (!$permitted) {
                        continue;
                    }
                }
            }
            $user = null;
            if ($submission->userid != 0) {
                $user = $DB->get_record('user', ['id' => $submission->userid]);
                $displayname = $assign->is_blind_marking() ?
                    get_string('participant', 'assign') . ' ' . $assign->get_uniqueid_for_user($user->id) : fullname($user);
                $owner = 'user_' . $submission->userid;
            } else {
                $groupname = $submission->groupid ?
                    groups_get_group_name($submission->groupid) : get_string('defaultteam', 'assign');
                $displayname = get_string('group', 'group') . ': ' . $groupname;
                $owner = 'group_' . $submission->groupid;
            }
            $fullname = $resdir . '/' . $submissionsstr . '/' . self::submission_directory($displayname, $owner, $owners);

            // Submission!
            foreach ($assignplugins as $assignplugin) {
                if (!$assignplugin->is_enabled() || !$assignplugin->is_visible()) {
                    continue;
                }

                // Subtype is 'assignsubmission', type is currently 'file' or 'onlinetext'.
                $component = $assignplugin->get_subtype() . '_' . $assignplugin->get_type();
                $fileareas = $assignplugin->get_file_areas();
                foreach ($fileareas as $filearea => $name) {
                    $areafiles = $fs->get_area_files(
                        $context->id,
                        $component,
                        $filearea,
                        $submission->id,
                        'itemid, filepath, filename',
                        false
                    );
                    if ($areafiles) {
                        foreach ($areafiles as $file) {
                            $storedname = $assignplugin->get_type() === 'onlinetext' ? $file->get_filename() :
                                self::shorten_filename($file->get_filename());
                            $filename = $fullname . $file->get_filepath() . $storedname;
                            $filelist[$filename] = $file;
                        }
                    }
                }
                if ($assignplugin->get_type() == 'onlinetext') {
                    $onlinetext = $assignplugin->get_editor_text('onlinetext', $submission->id);
                    $onlinetext = str_replace('@@PLUGINFILE@@/', '', $onlinetext);
                    if (mb_strlen(trim($onlinetext)) > 0) {
                        $onlinetext = self::convert_content_to_html_doc($assignplugin->get_name(), $onlinetext);
                        $filename = $fullname . '/' . self::shorten_filename($assignplugin->get_name() . '.html');
                        $filelist[$filename] = [$onlinetext];
                    }
                }
            }

            // Feedback!
            if (empty($user)) {
                if ($isstudent) {
                    $user = $USER; // Applicable with group submissions!
                } else {
                    continue; // There is no feedback per group AFAIK.
                }
            }
            $feedback = $assign->get_assign_feedback_status_renderable($user);
            // The feedback for our latest submission.
            if ($feedback && $feedback->grade) {
                $fullname .= '/' . get_string('feedback', 'grades');

                foreach ($feedbackplugins as $feedbackplugin) {
                    if (!$feedbackplugin->is_enabled() || !$feedbackplugin->is_visible()) {
                        continue;
                    }
                    $component = $feedbackplugin->get_subtype() . '_' . $feedbackplugin->get_type();
                    $fileareas = $feedbackplugin->get_file_areas();
                    foreach ($fileareas as $filearea => $name) {
                        $areafiles = $fs->get_area_files(
                            $context->id,
                            $component,
                            $filearea,
                            $feedback->grade->id,
                            'itemid, filepath, filename',
                            false
                        );
                        if ($areafiles) {
                            foreach ($areafiles as $file) {
                                $storedname = $feedbackplugin->get_type() === 'comments' ? $file->get_filename() :
                                    self::shorten_filename($file->get_filename());
                                $filename = $fullname . $file->get_filepath() . $storedname;
                                $filelist[$filename] = $file;
                            }
                        }
                    }

                    if ($feedbackplugin->get_type() == 'comments') {
                        $comments = $feedbackplugin->get_editor_text('comments', $feedback->grade->id);
                        $comments = str_replace('@@PLUGINFILE@@/', '', $comments);
                        if (mb_strlen(trim($comments)) > 0) {
                            $comments = self::convert_content_to_html_doc($feedbackplugin->get_name(), $comments);
                            $filename = $fullname . '/' . self::shorten_filename($feedbackplugin->get_name() . '.html');
                            $filelist[$filename] = [$comments];
                        }
                    }
                }
            }
        }
    }

    /**
     * Keep attempts and feedback together without exposing owner IDs or merging names on case-insensitive disks.
     *
     * @param string $displayname Permitted participant or team label.
     * @param string $owner Internal key for the submitting user or team.
     * @param array $owners Directory names already claimed in this assignment, keyed in lower case.
     * @return string Directory name for this participant.
     */
    private static function submission_directory(string $displayname, string $owner, array &$owners): string {
        $name = self::replace_zip_wildcards(clean_filename(self::shorten_filename($displayname)));
        if ($name === '') {
            $name = get_string('participant', 'assign');
        }
        $candidate = $name;
        $key = core_text::strtolower($candidate);
        $number = 2;
        while (isset($owners[$key]) && $owners[$key] !== $owner) {
            $suffix = ' (' . $number++ . ')';
            $candidate = self::shorten_filename($name, 64 - strlen($suffix)) . $suffix;
            $key = core_text::strtolower($candidate);
        }
        $owners[$key] = $owner;
        return $candidate;
    }

    /**
     * Handles the mod type glossary files.
     *
     * @param mixed $resource The resource object being handled.
     * @param string $resdir The directory where the resource files are saved at the end in the ZIP.
     * @param array $filelist Array of files to be included in the ZIP with its data.
     * @return void
     */
    private function handle_glossary($resource, $resdir, &$filelist) {
        global $CFG, $SITE;
        $fs = get_file_storage();
        $context = $resource->context;
        $hook = 'ALL'; // Setting up default values as taken from mod/glossary/print.php!
        $pivotkey = 'concept';
        $fullpivot = false;
        $currentpivot = '';
        $mode = '';
        $fmtoptions = ['context' => $context];
        $glossary = $resource->resource;
        $displayformat = $glossary->displayformat;
        $course = $this->course;
        $cm = $resource->cm;
        $content = '';
        $permittedentries = [];
        ob_start();
        $sitename = get_string("site") . ': <span class="strong">' . format_string($SITE->fullname) . '</span>';
        echo html_writer::tag('div', $sitename, ['class' => 'sitename']);

        $coursename = get_string("course") . ': <span class="strong">' .
            format_string($course->fullname) . ' (' . format_string($course->shortname) . ')</span>';
        echo html_writer::tag('div', $coursename, ['class' => 'coursename']);

        $modname = get_string("modulename", "glossary") . ': <span class="strong">' .
            format_string($glossary->name, true) . '</span>';
        echo html_writer::tag('div', $modname, ['class' => 'modname']);

        [$allentries, $count] = glossary_get_entries_by_letter($glossary, $context, 'ALL', 0, null);
        if ($allentries) {
            foreach ($allentries as $entry) {
                $permittedentries[] = $entry->id;
                $pivot = $entry->{$pivotkey};
                $upperpivot = core_text::strtoupper($pivot);
                $pivottoshow = core_text::strtoupper(format_string($pivot, true, $fmtoptions));

                // Reduce pivot to 1cc if necessary.
                if (!$fullpivot) {
                    $upperpivot = core_text::substr($upperpivot, 0, 1);
                    $pivottoshow = core_text::substr($pivottoshow, 0, 1);
                }

                // If there's a group break.
                if ($currentpivot != $upperpivot) {
                    $currentpivot = $upperpivot;
                    echo html_writer::tag('div', clean_text($pivottoshow), ['class' => 'mdl-align strong']);
                }
                glossary_print_entry($course, $cm, $glossary, $entry, $mode, $hook, 1, $displayformat, true);
            }
            // The all entries value may be a recordset or an array.
            if ($allentries instanceof moodle_recordset) {
                $allentries->close();
            }
        }
        $content .= ob_get_contents();
        ob_end_clean();

        $fileurl = $CFG->wwwroot . '/pluginfile.php/' . $context->id . '/mod_glossary/';
        $content = str_replace($fileurl, 'data/', $content);
        $filename = $resdir . '/' . self::shorten_filename($resource->name . '.html');
           $linkrel = '<style>' .
            '.img-fluid { max-width: 100%; height: auto; } ' .
            'table.glossarypost.dictionary, table.glossarypost.dictionary td.entry { width: 100%; } ' .
            '.attachments { display: flex; align-items: center; gap: .25rem; } ' .
            '.attachments a:first-child { flex: 0 0 auto; } ' .
            '.attachments a:first-child img.icon { width: 24px; height: 24px; flex: 0 0 24px; display: inline-block; } ' .
            '.attachments a + a { flex: 1 1 auto; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }' .
            '</style>';
        $content = '<div class="path-mod-glossary" id="page-mod-glossary-print">' . $content . '</div>';
        $content = self::convert_content_to_html_doc($resource->name, $content, $linkrel);
        $filelist[$filename] = [$content];

        // Fetch files only for the entries included by the normal visibility query.
        foreach (['attachment', 'entry'] as $filearea) {
            foreach ($permittedentries as $entryid) {
                $fsfiles = $fs->get_area_files($context->id, 'mod_glossary', $filearea, $entryid, 'id', false);
                foreach ($fsfiles as $file) {
                    if ($file->get_filesize() == 0) {
                        continue;
                    }
                    // Definition links include the file path. Attachment links use the root of the file area.
                    $filepath = $filearea === 'entry' ? $file->get_filepath() : '/';
                    $filename = $resdir . '/data/' . $filearea . '/' . $entryid . $filepath . $file->get_filename();
                    $filelist[$filename] = $file;
                }
            }
        }
    }

    /**
     * Fetch pad HTML through the optional module's client.
     *
     * This boundary keeps external API calls separate from export and group selection.
     *
     * @param string $padid Pad identifier.
     * @return mixed The client's HTML response, or a failure value.
     */
    protected function get_etherpad_html(string $padid): mixed {
        global $CFG;
        require_once($CFG->dirroot . '/mod/etherpadlite/lib.php');
        $etherpadconfig = get_config('etherpadlite');
        $client = \mod_etherpadlite\api\client::get_instance($etherpadconfig->apikey, $etherpadconfig->url);
        return $client->get_html($padid);
    }

    /**
     * Handles the mod type etherpadlite files.
     *
     * @param mixed $resource The resource being handled.
     * @param string $resdir The archive directory for the resource.
     * @param array $filelist Archive paths and file contents.
     */
    private function handle_etherpadlite($resource, $resdir, &$filelist) {
        $padid = $resource->resource->uri;
        // Handle groups here.
        $groupmode = groups_get_activity_groupmode($resource->cm);
        if ($groupmode) {
            if ($groupmode == VISIBLEGROUPS || has_capability('moodle/course:managegroups', $resource->context)) {
                $htmlcontent = $this->get_etherpad_html($padid);
                if (!empty($htmlcontent)) {
                    $htmlcontent = self::append_etherpadlite_css($htmlcontent->html);
                    $filename = $resdir . '/' . self::shorten_filename($resource->name . '_' .
                        get_string('allparticipants') . '.html');
                    $filelist[$filename] = [$htmlcontent]; // Needs to be array to be saved as file.
                }
            }
            $allgroups = groups_get_activity_allowed_groups($resource->cm);
            foreach ($allgroups as $group) {
                $htmlcontent = $this->get_etherpad_html($padid . $group->id);
                if (!empty($htmlcontent)) {
                    $htmlcontent = self::append_etherpadlite_css($htmlcontent->html);
                    $filename = $resdir . '/' . self::shorten_filename($resource->name . '_' . $group->name . '.html');
                    $filelist[$filename] = [$htmlcontent]; // Needs to be array to be saved as file.
                }
            }
        } else {
            $htmlcontent = $this->get_etherpad_html($padid);
            if (!empty($htmlcontent)) {
                $htmlcontent = self::append_etherpadlite_css($htmlcontent->html);
                $filename = $resdir . '/' . self::shorten_filename($resource->name . '.html');
                $filelist[$filename] = [$htmlcontent]; // Needs to be array to be saved as file.
            }
        }
    }

    /**
     * Creates a zip file with all the resources that the user wants to download and downloads it.
     *
     * @return string
     * @throws coding_exception
     * @throws dml_exception
     */
    public function create_zip() {
        $lock = \local_downloadcenter\local\export_limits::acquire_lock($this->course->id);
        try {
            core_php_time_limit::raise(\local_downloadcenter\local\export_limits::max_seconds());
            $filelist = $this->create_filelist();
            \core\session\manager::write_close();

            $filename = $this->get_zip_filename(time());

            $zipwriter = \core_files\archive_writer::get_stream_writer($filename, \core_files\archive_writer::ZIP_WRITER);

            // Stream the files into the zip.
            foreach ($filelist as $pathinzip => $file) {
                if ($file instanceof \stored_file) {
                    // Most of cases are \stored_file.
                    $zipwriter->add_file_from_stored_file($pathinzip, $file);
                } else if (is_array($file)) {
                    // Save $file as contents, from onlinetext subplugin.
                    $content = reset($file);
                    $zipwriter->add_file_from_string($pathinzip, $content);
                } else if (is_string($file)) {
                    $zipwriter->add_file_from_filepath($pathinzip, $file);
                }
            }

            // Finish the archive.
            $zipwriter->finish();
        } finally {
            $lock->release();
        }
        die;
    }

    /**
     * Collect permitted files, enforcing limits before starting the ZIP response.
     *
     * @return array ZIP paths mapped to files or generated content.
     */
    private function create_filelist(): array {
        global $CFG;

        if (file_exists($CFG->dirroot . '/mod/publication/locallib.php')) {
            require_once($CFG->dirroot . '/mod/publication/locallib.php');
        } else {
            if (!defined('PUBLICATION_MODE_UPLOAD')) {
                define('PUBLICATION_MODE_UPLOAD', 0);
                define('PUBLICATION_MODE_IMPORT', 1);
            }
        }

        $modbookmissing = true;
        if (file_exists($CFG->dirroot . '/mod/book/locallib.php')) {
            require_once($CFG->dirroot . '/mod/book/locallib.php');
            $modbookmissing = false;
        }

        // Zip files and sent them to a user.
        $fs = get_file_storage();

        $filelist = [];
        $indexsections = [];
        $budget = new \local_downloadcenter\local\export_limits();

        $addnumbering = $this->downloadoptions['addnumbering'];
        $pathlist = $this->section_pathnames();
        foreach ($pathlist as $basedir => $sectionresources) {
            $filelist[$basedir] = null;
            $sectionresources = $this->preprocess_resource_names($sectionresources, $addnumbering);
            $indexsection = [
                'title' => $basedir,
                'items' => [],
                'subsections' => [],
            ];

            foreach ($this->activity_paths($basedir, $sectionresources, $addnumbering, $filelist) as $resdir => $res) {
                $filepathsbefore = array_keys($filelist);
                $filelist[$resdir] = null;

                if ($res->modname == 'resource') {
                    $this->handle_resource($res, $resdir, $filelist, $basedir);
                } else if ($res->modname == 'folder') {
                    $folder = $fs->get_area_tree($res->context->id, 'mod_folder', 'content', 0);
                    $this->add_folder_contents($filelist, $folder, $resdir);
                } else if ($res->modname == 'publication') {
                    $this->handle_publication($res, $resdir, $filelist);
                } else if ($res->modname == 'page') {
                    $this->handle_page($res, $resdir, $filelist);
                } else if ($res->modname == 'book' && !$modbookmissing) {
                    $this->handle_book($res, $resdir, $filelist);
                } else if ($res->modname == 'lightboxgallery') {
                    $this->handle_lightboxgallery($res, $resdir, $filelist);
                } else if ($res->modname == 'assign') {
                    $this->handle_assign($res, $resdir, $filelist);
                } else if ($res->modname == 'glossary') {
                    $this->handle_glossary($res, $resdir, $filelist);
                } else if ($res->modname == 'etherpadlite') {
                    $this->handle_etherpadlite($res, $resdir, $filelist);
                }

                $addedpaths = $this->get_added_file_paths($filepathsbefore, $filelist);
                $addedfiles = [];
                foreach ($addedpaths as $path) {
                    $addedfiles[] = $filelist[$path];
                }
                $budget->add_files($addedfiles);
                $entry = $this->create_index_entry($res, $resdir, $addedpaths);
                if (empty($entry)) {
                    continue;
                }

                if ($this->is_subsection_resource($res)) {
                    $subsectionid = $res->subsectioncmid;
                    if (!isset($indexsection['subsections'][$subsectionid])) {
                        $indexsection['subsections'][$subsectionid] = [
                            'title' => $res->subsectionname,
                            'items' => [],
                        ];
                    }
                    $indexsection['subsections'][$subsectionid]['items'][] = $entry;
                } else {
                    $indexsection['items'][] = $entry;
                }
            }

            if (!empty($indexsection['items']) || !empty($indexsection['subsections'])) {
                $indexsections[] = $indexsection;
            }
        }

        if ($this->downloadoptions['createindex']) {
            $filelist[self::INDEX_FILENAME] = [$this->create_index_html($indexsections)];
            $budget->add_files([$filelist[self::INDEX_FILENAME]]);
        }

        \local_downloadcenter\local\export_limits::check($filelist);
        return $filelist;
    }

    /**
     * Build the archive name for an instant in the downloader's timezone.
     *
     * @param int $timestamp Unix timestamp.
     * @return string
     */
    protected function get_zip_filename(int $timestamp): string {
        return sprintf('%s_%s.zip', format_string($this->course->shortname), userdate($timestamp, '%Y%m%d_%H%M', 99, false));
    }

    /**
     * Assign archive paths before generating each activity's files and index links.
     *
     * @param string $basedir Section directory.
     * @param array $resources Selected activities in course order.
     * @param bool $addnumbering Whether names already have sequence prefixes.
     * @param array $filelist Live archive entries, including files written between iterations.
     * @return Generator Resource objects keyed by their final archive path.
     */
    private function activity_paths(string $basedir, array $resources, bool $addnumbering, array &$filelist): Generator {
        $paths = [];
        foreach ($resources as $key => $resource) {
            $resource->name = html_entity_decode($resource->name);
            $parent = $basedir;
            if ($this->is_subsection_resource($resource)) {
                $parent .= '/' . $resource->subsectionname;
                // Reserve the whole subsection before any sibling activity can claim its directory.
                $filelist[$parent] ??= null;
            }
            $name = self::replace_zip_wildcards(clean_filename($resource->name));
            $paths[$key] = $parent . '/' . self::shorten_filename($name);
        }

        // Pages and books write an HTML file alongside their asset directory. Both paths must be available.
        $occupied = static function ($key, string $path) use (&$filelist, $resources): bool {
            return array_key_exists($path, $filelist) ||
                (in_array($resources[$key]->modname ?? '', ['page', 'book']) && array_key_exists($path . '.html', $filelist));
        };
        $finalpaths = $addnumbering ? $paths : self::unique_paths($paths, $occupied);
        foreach ($finalpaths as $key => $path) {
            yield $path => $resources[$key];
        }
    }

    /**
     * Adds the contents of a folder to the filelist.
     *
     * @param array $filelist
     * @param array $folder
     * @param string $path
     */
    private function add_folder_contents(&$filelist, $folder, $path) {
        $usednames = [];
        if (!empty($folder['subdirs'])) {
            foreach ($folder['subdirs'] as $foldername => $subfolder) {
                $foldername = $this->get_unique_folder_filename($foldername, $usednames);
                $usednames[$foldername] = true;
                $this->add_folder_contents($filelist, $subfolder, $path . '/' . $foldername);
            }
        }
        foreach ($folder['files'] as $filename => $file) {
            $filename = $this->get_unique_folder_filename($filename, $usednames);
            $usednames[$filename] = true;
            $filelist[$path . '/' . $filename] = $file;
        }
    }

    /**
     * Keep shortened file and directory names distinct within one exported folder.
     *
     * @param string $filename Original file or directory name.
     * @param array $usednames Names already used in this folder.
     * @return string
     */
    private function get_unique_folder_filename(string $filename, array $usednames): string {
        $filename = self::replace_zip_wildcards($filename);
        $candidate = self::shorten_filename($filename);
        $counter = 1;
        while (isset($usednames[$candidate])) {
            $prefix = $counter++ . '_';
            $candidate = $prefix . self::shorten_filename($filename, 64 - strlen($prefix));
        }
        return $candidate;
    }

    /**
     * Parse the data from the form where the user selects the resources to download and the options.
     *
     * @param stdClass|null $data
     * @throws coding_exception
     * @throws dml_exception
     * @throws moodle_exception
     */
    public function parse_form_data($data) {
        $data = (array)$data;
        $filtered = [];

        $sortedresources = $this->get_resources_for_user();

        foreach ($sortedresources as $sectionid => $info) {
            if (!isset($data['item_topic_' . $sectionid])) {
                continue;
            }
            $filtered[$sectionid] = new stdClass();
            $filtered[$sectionid]->title = $info->title;
            $filtered[$sectionid]->res = [];
            foreach ($info->res as $res) {
                $name = 'item_' . $res->modname . '_' . $res->instanceid;
                if (!isset($data[$name])) {
                    continue;
                }
                $filtered[$sectionid]->res[] = $res;
            }
        }

        $this->filteredresources = $filtered;
        $this->downloadoptions['createindex'] = isset($data['createindex']);
        $this->downloadoptions['filesrealnames'] = isset($data['filesrealnames']);
        $this->downloadoptions['addnumbering'] = isset($data['addnumbering']);
    }

    /**
     * Creates the HTML table of contents for the ZIP archive.
     *
     * @param array $sections The structured section data for the table of contents.
     * @return string
     */
    private function create_index_html($sections) {
        global $CFG, $OUTPUT, $SITE;

        $coursecontext = context_course::instance($this->course->id);
        $coursename = format_string($this->course->fullname, true, ['context' => $coursecontext]);
        $courseshortname = format_string($this->course->shortname, true, ['context' => $coursecontext]);
        $courselink = (new moodle_url('/course/view.php', ['id' => $this->course->id]))->out(false);
        $sitecontext = context_system::instance();
        $sitename = format_string($SITE->fullname, true, ['context' => $sitecontext]);

        // Mustache escapes plain-text metadata; do not escape formatted entities a second time.
        $coursename = html_entity_decode($coursename, ENT_QUOTES, 'UTF-8');
        $courseshortname = html_entity_decode($courseshortname, ENT_QUOTES, 'UTF-8');
        $sitename = html_entity_decode($sitename, ENT_QUOTES, 'UTF-8');

        $summarydata = (object) [
            'courselink' => s($courselink),
            'coursename' => s($coursename),
        ];

        $title = get_string('index:title', 'local_downloadcenter');
        $templatedata = [
            'language' => get_html_lang_attribute_value(current_language()),
            'righttoleft' => right_to_left(),
            'pagetitle' => $title . ': ' . $coursename,
            'siteurl' => $CFG->wwwroot,
            'sitename' => $sitename,
            'title' => $title,
            'courselink' => $courselink,
            'coursename' => $coursename,
            'courseshortname' => $courseshortname,
            'summary' => get_string('index:summary', 'local_downloadcenter', $summarydata),
            'nofiles' => get_string('index:nofiles', 'local_downloadcenter'),
            'hassections' => !empty($sections),
            'sections' => $this->prepare_index_sections_for_template($sections),
        ];

        return $OUTPUT->render_from_template('local_downloadcenter/index', $templatedata);
    }

    /**
     * Gets file paths that were added to the file list after an activity was handled.
     *
     * @param array $filepathsbefore
     * @param array $filelist
     * @return array
     */
    private function get_added_file_paths($filepathsbefore, $filelist) {
        $knownpaths = array_flip($filepathsbefore);
        $paths = [];
        foreach ($filelist as $path => $file) {
            if (isset($knownpaths[$path]) || !$this->is_filelist_file($file)) {
                continue;
            }
            $paths[] = $path;
        }
        sort($paths, SORT_NATURAL | SORT_FLAG_CASE);
        return $paths;
    }

    /**
     * Creates one table of contents entry for an activity or resource.
     *
     * @param stdClass $resource
     * @param string $resdir
     * @param array $filepaths
     * @return array|null
     */
    private function create_index_entry($resource, $resdir, $filepaths) {
        $filepaths = $this->get_index_paths_for_resource($resource, $resdir, $filepaths);
        if (empty($filepaths)) {
            return null;
        }

        if (!$this->should_group_index_paths($resource, $filepaths)) {
            $path = reset($filepaths);
            return $this->create_index_link_entry(basename($path), $path);
        }

        return [
            'title' => html_entity_decode($resource->name),
            'haslink' => false,
            'haschildren' => true,
            'hasentries' => true,
            'entries' => $this->build_index_file_entries_from_paths($filepaths, $resdir),
        ];
    }

    /**
     * Filters the generated files down to the paths that should be shown in the table of contents.
     *
     * @param stdClass $resource
     * @param string $resdir
     * @param array $filepaths
     * @return array
     */
    private function get_index_paths_for_resource($resource, $resdir, $filepaths) {
        if (empty($filepaths)) {
            return [];
        }

        $htmlpaths = [];
        foreach ($filepaths as $path) {
            if (preg_match('/\.html?$/i', $path)) {
                $htmlpaths[] = $path;
            }
        }

        if ($resource->modname == 'page' || $resource->modname == 'book') {
            $mainhtml = $resdir . '.html';
            return in_array($mainhtml, $filepaths) ? [$mainhtml] : $htmlpaths;
        }

        if ($resource->modname == 'glossary') {
            $paths = [];
            foreach ($htmlpaths as $path) {
                if (strpos($path, $resdir . '/data/') !== 0) {
                    $paths[] = $path;
                }
            }
            return $paths;
        }

        if ($resource->modname == 'etherpadlite') {
            return $htmlpaths;
        }

        return $filepaths;
    }

    /**
     * Checks whether a resource should be rendered as a grouped file list.
     *
     * @param stdClass $resource
     * @param array $filepaths
     * @return bool
     */
    private function should_group_index_paths($resource, $filepaths) {
        $groupedmods = [
            'assign',
            'folder',
            'lightboxgallery',
            'publication',
        ];

        return count($filepaths) > 1 || in_array($resource->modname, $groupedmods);
    }

    /**
     * Prepares structured sections for the Mustache template.
     *
     * @param array $sections
     * @return array
     */
    private function prepare_index_sections_for_template($sections) {
        $templatecontexts = [];
        foreach ($sections as $section) {
            $subsections = [];
            foreach ($section['subsections'] as $subsection) {
                $subsections[] = [
                    'title' => $subsection['title'],
                    'hasentries' => !empty($subsection['items']),
                    'entries' => $subsection['items'],
                ];
            }

            $templatecontexts[] = [
                'title' => $section['title'],
                'hasentries' => !empty($section['items']),
                'entries' => $section['items'],
                'subsections' => $subsections,
            ];
        }

        return $templatecontexts;
    }

    /**
     * Creates a link entry for the Mustache template.
     *
     * @param string $title
     * @param string $path
     * @return array
     */
    private function create_index_link_entry($title, $path) {
        // Moodle's archive writer cleans the path before ZipStream strips leading slashes and replaces wildcards.
        $path = ltrim(clean_param($path, PARAM_PATH), '/');
        $path = self::replace_zip_wildcards($path);

        return [
            'title' => $title,
            'link' => './' . self::encode_index_href_path($path),
            'titleattribute' => $path,
            'haslink' => true,
            'haschildren' => false,
        ];
    }

    /**
     * Builds a nested directory tree from the given file paths.
     *
     * @param array $paths
     * @param string $basepath
     * @return array
     */
    private function build_index_file_tree_from_paths($paths, $basepath = '') {
        sort($paths, SORT_NATURAL | SORT_FLAG_CASE);

        $tree = [
            'dirs' => [],
            'files' => [],
        ];

        foreach ($paths as $path) {
            $displaypath = $path;
            if ($basepath !== '' && strpos($displaypath, $basepath . '/') === 0) {
                $displaypath = substr($displaypath, strlen($basepath) + 1);
            }

            $parts = array_values(array_filter(explode('/', $displaypath), 'strlen'));
            if (empty($parts)) {
                continue;
            }

            $filename = array_pop($parts);
            $node = &$tree;
            foreach ($parts as $directory) {
                if (!isset($node['dirs'][$directory])) {
                    $node['dirs'][$directory] = [
                        'dirs' => [],
                        'files' => [],
                    ];
                }
                $node = &$node['dirs'][$directory];
            }
            $node['files'][] = [
                'name' => $filename,
                'path' => $path,
            ];
            unset($node);
        }

        return $tree;
    }

    /**
     * Builds recursive Mustache entries from the given file paths.
     *
     * @param array $paths
     * @param string $basepath
     * @return array
     */
    private function build_index_file_entries_from_paths($paths, $basepath = '') {
        return $this->convert_index_file_tree_to_entries($this->build_index_file_tree_from_paths($paths, $basepath));
    }

    /**
     * Converts a file tree to recursive Mustache entries.
     *
     * @param array $tree
     * @return array
     */
    private function convert_index_file_tree_to_entries($tree) {
        $entries = [];
        foreach ($tree['files'] as $file) {
            $entries[] = $this->create_index_link_entry($file['name'], $file['path']);
        }

        foreach ($tree['dirs'] as $directory => $subtree) {
            $entries[] = [
                'title' => $directory,
                'haslink' => false,
                'haschildren' => true,
                'hasentries' => !empty($subtree['files']) || !empty($subtree['dirs']),
                'entries' => $this->convert_index_file_tree_to_entries($subtree),
            ];
        }

        return $entries;
    }

    /**
     * Checks whether a file list entry will be streamed as an actual file.
     *
     * @param mixed $file
     * @return bool
     */
    private function is_filelist_file($file) {
        return $file instanceof \stored_file || is_array($file) || is_string($file);
    }

    /**
     * Encodes a ZIP path for use as a relative URL while preserving path separators.
     *
     * @param string $path
     * @return string
     */
    private static function encode_index_href_path($path) {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     * Replace slash with underscore and shorten the filename based on the maxlength.
     *
     * @param string $filename
     * @param int $maxlength
     * @return string
     */
    public static function shorten_filename($filename, $maxlength = 64) {
        $filename = (string)$filename;
        $filename = str_replace('/', '_', $filename);
        if (mb_strlen($filename) <= $maxlength) {
            return $filename;
        }
        if ($maxlength <= 3) {
            return mb_substr($filename, 0, max(0, $maxlength));
        }
        $startlength = (int)ceil(($maxlength - 3) / 2);
        $endlength = $maxlength - 3 - $startlength;
        return mb_substr($filename, 0, $startlength) . '___' . ($endlength ? mb_substr($filename, -$endlength) : '');
    }

    /**
     * Converts content to a full HTML document.
     *
     * @param string $title
     * @param string $content
     * @param string $additionalhead
     * @return string
     */
    public static function convert_content_to_html_doc($title, $content, $additionalhead = '') {
        \local_downloadcenter\local\export_limits::check_html($content);
        $title = s($title);
        $content = clean_text($content, FORMAT_HTML, ['allowid' => true]);
        return <<<HTML
<!doctype html>
<html>
<head>
    <title>$title</title>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="script-src 'none'; object-src 'none'; base-uri 'none'">
    $additionalhead
</head>
<body>
$content
</body>
</html>
HTML;
    }

    /**
     * Appends CSS to the HTML content of an EtherpadLite document.
     *
     * @param string $htmlcontent
     * @return string
     */
    public static function append_etherpadlite_css($htmlcontent) {
        $csscontent = <<<CSS
<style>
ol {
  counter-reset: item;
}

ol > li {
  counter-increment: item;
}

ol ol > li {
  display: block;
}

ol > li {
  display: block;
}

ol > li:before {
  content: counters(item, ".") ". ";
}

ol ol > li:before {
  content: counters(item, ".") ". ";
  margin-left: -20px;
}

ul.indent {
  list-style-type: none;
}


</style>
</body>
CSS;
        return str_replace('</body>', $csscontent, $htmlcontent);
    }
}
