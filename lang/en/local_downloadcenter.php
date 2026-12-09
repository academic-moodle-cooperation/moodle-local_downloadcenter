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


defined('MOODLE_INTERNAL') || die;

$string['createzip'] = 'Create ZIP archive';
$string['download'] = 'Download';
$string['downloadcenter:view'] = 'View Download center';
$string['downloadoptions'] = 'Options';
$string['downloadoptions:addnumbering'] = 'Add numbering to files and folders';
$string['downloadoptions:addnumbering_help'] = 'If enabled, course sections, files, and folders will be numbered in the order they appear in the course.';
$string['downloadoptions:createindex'] = 'Create table of contents';
$string['downloadoptions:createindex_help'] = 'If enabled, the ZIP archive will contain an index.html file in the archive root. This table of contents links to the downloaded files and shows them grouped by course sections and subsections.';
$string['downloadoptions:filesrealnames'] = 'Download files with original file name';
$string['downloadoptions:filesrealnames_help'] = 'If enabled, file resources will be downloaded with their original file name instead of the visible name in the course.';
$string['eventDOWNLOADEDZIP'] = 'ZIP was downloaded';
$string['eventVIEWED'] = 'Download center viewed';
$string['exportbusy'] = 'Another download is being prepared for this course. Please try again shortly.';
$string['exportlimit'] = 'This download exceeds the export limits ({$a->files} files or {$a->size} MiB). Please select fewer activities.';
$string['infomessage_students'] = 'Here you can download single or all available contents of this course in a ZIP archive.';
$string['infomessage_teachers'] = 'Here you can download single or all available contents of this course in a ZIP archive.<br>(Students will be able to download only visible/ not hidden activities and resources.)';
$string['index:nofiles'] = 'No files were selected for download.';
$string['index:summary'] = 'This table of contents is part of the ZIP archive downloaded from <a href="{$a->courselink}">{$a->coursename}</a>.';
$string['index:title'] = 'Table of contents';
$string['maxexportfiles'] = 'Maximum files per download';
$string['maxexportfiles_desc'] = 'Maximum number of files in one ZIP, including generated HTML. A non-positive value uses the default of 10000.';
$string['maxexportseconds'] = 'Export execution time (seconds)';
$string['maxexportseconds_desc'] = 'Finite PHP execution-time allowance for a download. Moodle server limits still apply. A non-positive value uses the default of 300 seconds.';
$string['maxexportsize'] = 'Maximum download size (MiB)';
$string['maxexportsize_desc'] = 'Maximum uncompressed size of one ZIP. A non-positive value uses the default of 256 MiB. Only one download per course is prepared at a time.';
$string['navigationlink'] = 'Download center';
$string['pagetitle'] = 'Download center for ';
$string['pluginname'] = 'Download center';
$string['privacy:null_reason'] = 'This plugin does not store or process any personal information. It presents an interface to download all course files which are manipulated from within the course.';
$string['search:hint'] = 'Type to filter activities and resources...';
$string['search:results'] = 'Search results';
$string['untitled'] = 'Untitled';
$string['zipcreating'] = 'The ZIP archive is being created...';
$string['zipready'] = 'The ZIP archive has been successfully created.';
