@local @local_downloadcenter
Feature: Access to the Download center is controlled by a capability
  In order to control who can download course content
  As an admin
  I need the capability local/downloadcenter:view to show or hide the Download center

  Background:
    Given the following "users" exist:
      | username   | firstname | lastname   | email                  |
      | teacher1   | Tina      | Teacher1   | teacher1@example.com   |
      | noneditor1 | Nora      | Noneditor1 | noneditor1@example.com |
      | student1   | Sam1      | Student1   | student1@example.com   |
      | manager1   | Max       | Manager1   | manager1@example.com   |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user       | course | role           |
      | teacher1   | C1     | editingteacher |
      | noneditor1 | C1     | teacher        |
      | student1   | C1     | student        |
      | manager1   | C1     | manager        |

  Scenario: The capability is listed with its label on the role definition page
    Given I log in as "admin"
    When I navigate to "Users > Permissions > Define roles" in site administration
    And I follow "Student"
    Then I should see "View Download center"
    And "Allow" "text" should exist in the "local/downloadcenter:view" "table_row"

  Scenario Outline: Default roles can open the Download center
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "<user>"
    Then "Download center" "heading" should exist
    And "Create ZIP archive" "button" should exist

    Examples:
      | user       |
      | teacher1   |
      | noneditor1 |
      | student1   |
      | manager1   |

  Scenario: Prohibiting the capability hides the link and denies the page
    Given the following "permission overrides" exist:
      | capability                | permission | role    | contextlevel | reference |
      | local/downloadcenter:view | Prohibit   | student | Course       | C1        |
    When I am on the "C1" "Course" page logged in as "student1"
    Then "Download center" "link" should not exist
    And the Download center of course "C1" should be denied to the current user

  Scenario: Removing the prohibit override shows the Download center again
    Given the following "permission overrides" exist:
      | capability                | permission | role    | contextlevel | reference |
      | local/downloadcenter:view | Prohibit   | student | Course       | C1        |
    And I am on the "C1" "permissions" page logged in as "admin"
    And I override the system permissions of "Student" role with:
      | local/downloadcenter:view | Inherit |
    When I am on the "C1" "Course" page logged in as "student1"
    Then "Download center" "link" should exist
    And I navigate to "Download center" in current page administration
    And "Create ZIP archive" "button" should exist
