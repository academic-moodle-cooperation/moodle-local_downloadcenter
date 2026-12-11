@local @local_downloadcenter
Feature: Download center page shows the course content
  In order to choose what to download
  As a teacher or student
  I need to see the supported course content grouped by section

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher1 | teacher1@example.com |
      | student1 | Sam1      | Student1 | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | numsections | initsections |
      | Course 1 | C1        | 0        | 3           | 0            |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following Downloadcenter sections exist:
      | course | section | name        |
      | C1     | 1       | Materials   |
      | C1     | 2       | Subsections |
    And the following "activities" exist:
      | activity   | name            | course | section | defaultfilename                                          | uploaded |
      | resource   | Test File       | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |
      | folder     | Test Folder     | C1     | 1       |                                                          |          |
      | page       | Test Page       | C1     | 1       |                                                          |          |
      | book       | Test Book       | C1     | 1       |                                                          |          |
      | assign     | Test Assignment | C1     | 1       |                                                          |          |
      | glossary   | Test Glossary   | C1     | 1       |                                                          |          |
      | forum      | Test Forum      | C1     | 1       |                                                          |          |
      | subsection | Subsection 1    | C1     | 2       |                                                          |          |
      | page       | Subsection page | C1     | 4       |                                                          |          |

  Scenario Outline: Supported activities are listed under their section, unsupported ones are not
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "<user>"
    Then "Test File" should be listed in the Downloadcenter section "Materials"
    And "Test Folder" should be listed in the Downloadcenter section "Materials"
    And "Test Page" should be listed in the Downloadcenter section "Materials"
    And "Test Book" should be listed in the Downloadcenter section "Materials"
    And "Test Assignment" should be listed in the Downloadcenter section "Materials"
    And "Test Glossary" should be listed in the Downloadcenter section "Materials"
    And "Subsection page" should be listed in the Downloadcenter section "Subsection 1"
    And "Subsection page" should be listed in the Downloadcenter section "Subsections"
    And I should not see "Test Forum"

    Examples:
      | user     |
      | teacher1 |
      | student1 |

  Scenario: Teachers see the info message with the note about students
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    Then I should see "Here you can download single or all available contents of this course in a ZIP archive."
    And I should see "(Students will be able to download only visible/ not hidden activities and resources.)"

  Scenario: Students see the info message without the note
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    Then I should see "Here you can download single or all available contents of this course in a ZIP archive."
    And I should not see "Students will be able to download only visible"

  Scenario: Every section has its own card titled like the course section, empty sections included
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    Then the Downloadcenter page should show 4 section cards
    And I should see "General" in the "//form//span[contains(@class, 'sectiontitle')][normalize-space() = 'General']" "xpath_element"
    And I should see "Materials" in the "//form//span[contains(@class, 'sectiontitle')][normalize-space() = 'Materials']" "xpath_element"
    And I should see "Subsections" in the "//form//span[contains(@class, 'sectiontitle')][normalize-space() = 'Subsections']" "xpath_element"
    And I should see "New section" in the "//form//span[contains(@class, 'sectiontitle')][normalize-space() = 'New section']" "xpath_element"

  Scenario: A subsection is shown as a nested card inside its parent section
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    Then "//form//div[contains(@class, 'card')][normalize-space((.//span[contains(@class, 'sectiontitle')])[1]) = 'Subsections']//div[contains(@class, 'subsection')]//span[contains(@class, 'sectiontitle')][normalize-space() = 'Subsection 1']" "xpath_element" should exist

  Scenario: Cancel returns to the course page and comes after the download button
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And "Cancel" "button" should appear after "Create ZIP archive" "button"
    When I press "Cancel"
    Then the url should match "/course/view\.php\?id=\d+"

  Scenario: Teachers see hidden and stealth activities with a badge, students do not see them
    Given the following config values are set as admin:
      | allowstealth | 1 |
    And the following "activities" exist:
      | activity | name         | course | section | visible | visibleoncoursepage |
      | page     | Hidden page  | C1     | 1       | 0       | 1                   |
      | page     | Stealth page | C1     | 1       | 1       | 0                   |
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    Then "Hidden page" should be listed in the Downloadcenter section "Materials"
    And I should see "Hidden from students" in the "//span[contains(@class, 'itemtitle')][span[normalize-space() = 'Hidden page']]" "xpath_element"
    And "Stealth page" should be listed in the Downloadcenter section "Materials"
    And I should see "Available but not shown on course page" in the "//span[contains(@class, 'itemtitle')][span[normalize-space() = 'Stealth page']]" "xpath_element"
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    And I should not see "Hidden page"
    And I should not see "Stealth page"

  Scenario: A folder displayed on the course page is listed
    Given the following "activities" exist:
      | activity | name          | course | section | display |
      | folder   | Inline folder | C1     | 1       | 1       |
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    Then "Inline folder" should be listed in the Downloadcenter section "Materials"

  @javascript
  Scenario: The options section is expanded and offers the download options with their defaults
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    Then I should see "Options" in the "region-main" "region"
    And "Create table of contents" "field" should be visible
    And the field "Create table of contents" matches value "1"
    And the field "Download files with original file name" matches value ""
    And the field "Add numbering to files and folders" matches value ""

  @javascript
  Scenario: The options section can be collapsed and expanded again
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And "Create table of contents" "field" should be visible
    When I click on "Options" "link" in the "region-main" "region"
    Then "Create table of contents" "field" should not be visible
    And "Download files with original file name" "field" should not be visible
    And "Add numbering to files and folders" "field" should not be visible
    And I click on "Options" "link" in the "region-main" "region"
    And "Create table of contents" "field" should be visible
    And "Download files with original file name" "field" should be visible
    And "Add numbering to files and folders" "field" should be visible

  @javascript
  Scenario: The select all/none row and the type options link are shown above the sections
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    Then "#downloadcenter-all-included" "css_element" should exist
    And "#downloadcenter-none-included" "css_element" should exist
    And I should see "Show type options"
    And "#downloadcenter-all-included" "css_element" should appear before "//form//span[contains(@class, 'sectiontitle')][normalize-space() = 'General']" "xpath_element"
