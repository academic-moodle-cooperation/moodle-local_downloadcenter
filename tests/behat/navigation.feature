@local @local_downloadcenter
Feature: Download center link in the course navigation
  In order to download course content
  As a teacher or student
  I need to find the Download center in the course navigation

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher1 | teacher1@example.com |
      | student1 | Sam1      | Student1 | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario Outline: Teachers and students open the Download center from the course More menu
    Given I am on the "C1" "Course" page logged in as "<user>"
    When I navigate to "Download center" in current page administration
    Then the url should match "/local/downloadcenter/index\.php\?courseid=\d+$"
    And "Download center" "heading" should exist

    Examples:
      | user     |
      | teacher1 |
      | student1 |

  Scenario: The Download center is listed as a local plugin and can be uninstalled
    Given I log in as "admin"
    When I visit "/admin/localplugins.php"
    Then I should see "Download center" in the "localplugins" "table"
    And "Uninstall" "link" should exist in the "Download center" "table_row"
