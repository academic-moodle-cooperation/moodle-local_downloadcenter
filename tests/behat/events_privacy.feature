@local @local_downloadcenter
Feature: Download center logging and privacy
  In order to see how the Download center is used
  As an admin
  I need log entries for viewing and downloading, and a privacy declaration

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher1 | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name      | course | section | content          |
      | page     | Test Page | C1     | 1       | Page marker 4711 |

  Scenario: Viewing the page and downloading the ZIP are logged in the course logs
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I download the selected Downloadcenter resources
    When I am on the "C1" "Course" page logged in as "admin"
    And I navigate to "Reports > Logs" in current page administration
    And I press "Get these logs"
    Then I should see "Download center viewed"
    And I should see "ZIP was downloaded"
    And "Download center" "text" should exist in the "ZIP was downloaded" "table_row"
    And "Tina Teacher1" "text" should exist in the "ZIP was downloaded" "table_row"
    And "Course: Course 1" "link" should exist in the "ZIP was downloaded" "table_row"

  Scenario: The links in the log table open the Download center, the user profile and the course
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I download the selected Downloadcenter resources
    And I am on the "C1" "Course" page logged in as "admin"
    And I navigate to "Reports > Logs" in current page administration
    And I press "Get these logs"
    When I click on "ZIP was downloaded" "link" in the "ZIP was downloaded" "table_row"
    Then the url should match "/local/downloadcenter/index\.php\?courseid=\d+$"
    And "Download center" "heading" should exist
    And I am on the "C1" "Course" page
    And I navigate to "Reports > Logs" in current page administration
    And I press "Get these logs"
    And I click on "Tina Teacher1" "link" in the "ZIP was downloaded" "table_row"
    And the url should match "/user/view\.php\?id=\d+&course=\d+$"
    And I should see "Tina Teacher1"
    And I am on the "C1" "Course" page
    And I navigate to "Reports > Logs" in current page administration
    And I press "Get these logs"
    And I click on "Course: Course 1" "link" in the "ZIP was downloaded" "table_row"
    And the url should match "/course/view\.php\?id=\d+$"

  Scenario: The plugin declares that it stores no personal data
    Given I log in as "admin"
    When I visit "/admin/tool/dataprivacy/pluginregistry.php"
    Then I should see "Download center"
    And I should see "This plugin does not store or process any personal information."
