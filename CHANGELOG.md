CHANGELOG
=========

5.3.0 (2026-11-30)
------------------
* Moodle 5.3 compatible
* [FIXED] Limit glossary attachments and embedded files to entries visible to the downloader.
* [FIXED] Exclude hidden book chapter files and enforce book read and print permissions.
* [FIXED] Restrict assignment submission exports to permitted groups and enrolled participants.
* [FIXED] Preserve anonymous participant identities in assignment exports until disclosure is permitted.
* [FIXED] Respect assignment opening-date overrides and introductory attachment visibility rules.
* [FIXED] Remove active content from generated HTML exports and escape document titles.
* [FEATURE] Add administrator settings for maximum export size, file count and execution time.
* [CHANGED] Allow only one export per course at a time to limit concurrent server load.
* [FIXED] Prevent duplicate activity names from overwriting files or breaking table-of-contents links.
* [FIXED] Prevent shortened file and folder names from colliding or exceeding the length limit.
* [FIXED] Display special characters in course and site names correctly in the ZIP table of contents.
* [FIXED] Use eight-digit ZIP dates and preserve uploaded file extensions.
* [FIXED] Include students' own pending uploads and imported team files in Student folder exports.
* [FIXED] Repair offline file links in Page, Glossary and Assignment exports.
* [FIXED] Restore empty sections when clearing the search.

5.2.0 (2026-04-20)
------------------
* Moodle 5.2 compatible version
* [FIXED] #8698 - Selecting by type now selects the correct activities in the subsections
* [FEATURE] #8682 - Table of contents for the downloaded archive

5.1.0 (2025-10-06)
------------------
* Moodle 5.1 compatible version
* [FIXED] #8648 - Fix glossary download

5.0.0 (2025-05-22)
------------------
* Moodle 5.0 compatible version
* [FIXED] #8320 - File download using "Download files with original file name" setting now uses the original file extension. [github PR #33 @PatTutor]
* [UPDATE] #8294 - Removed admin setting to exclude empty topics. Empty topics are always displayed but never downloaded.
* [UPDATE] #8355 - Sections and modules with the same name are numbered continously for differentiation in the archive now.
* [FEATURE] #8329 - Multilangfilter v2 is now supported. Downloaded ZIP files have the correct title when multilang v2 filter is used.


4.5.1 (2025-03-04)
------------------
* [FEATURE] #8084 - Support Moodle subsections

4.5.0 (2024-10-10)
------------------
* Moodle 4.5 compatible version
* [FEATURE] #7583 - add label for hidden and available but not shown content on the course page
* [FEATURE] #7011 - implement simple search box
* [FEATURE] #8067 - prevent available but not shown content of being downloaded by students

4.4.2 (2024-08-02)
------------------
* [UPDATE] #8015 - adapt to new publication flow

4.4.1 (2024-05-21)
------------------
* [FIXED] #7961 - fix ignoring "Only show files during submission" assign setting [github #31]


4.4.0 (2024-04-24)
------------------
* Moodle 4.4 compatible version


4.3.0 (2023-12-18)
------------------
* Moodle 4.3 compatible version
* [FEATURE] #7773 - Improve downloadcenter design
* [FIXED] #7772 - fix reading course format options - numsections, thanks to https://github.com/marinaglancy for the fix [github #30]
* [FEATURE] #7770 - Single files are not put into subdirectories anymore. Add a setting to control whether file resources use the original filename or the course content name
* [FEATURE] #7769 - Add a setting to control whether to number the files' and folders' names 


4.2.1 (2023-06-22)
------------------
* [FIXED] #7618 - fix download of Etherpad files

4.2.0 (2023-05-05)
------------------

* Moodle 4.2 compatible version


4.1.0 (2022-12-07)
------------------

* Moodle 4.1 compatible version


4.0.0 (2022-04-12)
------------------

* Moodle 4.0 compatible version


3.11.1 (2022-02-09)
------------------

* [FEATURE] #7120 - implement download as stream zip
* [FEAUTRE] #7092 - implement mod-glossary support
* [FEATURE] #7010 - improve downloadcenter design


3.11.0 (2021-05-18)
------------------

* Moodle 3.11 compatible version


3.10.1 (2021-05-07)
-------------------

* [FIXED] prevent downloading intro files and content for assign when description not visible


3.10.0 (2020-11-11)
------------------

* Moodle 3.10 compatible version
* [FIXED] Fix github #23 - incorrectly handle & in topic name

3.9.0 (2020-06-16)
------------------

* Moodle 3.9 compatible version
* [FEATURE] implement support for assign - download introduction files, submissions, and feedback
* [FEATURE] add setting to control whether empty topics are excluded (github pull request #12)


3.8.1 (2019-12-10)
------------------

* [FIXED] fix appending file extension when there is already one


3.8.0 (2019-11-15)
------------------

* Moodle 3.8 compatible version
* [FIXED] fix missing file extension when handling files without an extension set in Moodle
* [FEATURE] #6026 - add support for mod_lightboxgallery

3.7.0 (2019-05-20)
------------------

* Moodle 3.7 compatible version
* Fix github #8 - make automatic tests pass! PULL request submitted from Matt Davidson


3.6.1 (2019-05-07)
------------------

* [FIXED] Fix github #2 - increase script time limit to allow large archives to be created


3.6.0 (2018-12-10)
------------------

* Moodle 3.6 compatible version
* [FIXED] Fix bug #3 from github. PULL request submitted from Joshua Ebarvia


3.5.1 (2018-08-02)
------------------

* Moodle 3.5.1 compatible version
* [FEATURE] switch to font-awesome icon
* [FEATURE] change position of download center in navbar


3.5.0 (2018-05-08)
------------------

* Moodle 3.5 compatible version
* [FEATURE] Implement Privacy API
* [FEATURE] remove german language strings


3.4.0 (2017-11-13)
------------------

* Moodle 3.4 compatible version
* [FEATURE] improve layout of elements in boost theme
* [FEATURE] add mod_book to list of downloadable items


3.3.1 (2017-07-10)
------------------

* Moodle 3.3.1 compatible version


3.3.0 (2017-05-14)
------------------

* Moodle 3.3 compatible version
* [CHANGED] "Untitled" course topics - string is not hardcoded any more, now part of lang_strings
* [FEATURE] Add support for boost theme


3.2.0 (2017-02-05)
------------------

* Moodle 3.2 compatible version


3.1 (2016-07-25)
----------------

* First release for Moodle 3.1
