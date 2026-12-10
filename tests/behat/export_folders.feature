# @author Clemens Marx
@local @local_downloadcenter @local_downloadcenter_exports @local_downloadcenter_export_folders
Feature: Folder exports include the selected files
  In order to archive course documents
  As a course participant
  I can download every file in a selected folder

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                    |
      | studenta | Test      | StudentA | studenta@example.invalid |
      | studentb | Test      | StudentB | studentb@example.invalid |
      | tutor    | Test      | Tutor    | tutor@example.invalid    |
    And the following "courses" exist:
      | fullname    | shortname | category | numsections |
      | Test course | EXPORTS   | 0        | 1           |
    And the following "course enrolments" exist:
      | user     | course  | role    |
      | studenta | EXPORTS | student |
      | studentb | EXPORTS | student |
      | tutor    | EXPORTS | teacher |
    And the following "groups" exist:
      | name    | course  | idnumber |
      | Group A | EXPORTS | groupa   |
      | Group B | EXPORTS | groupb   |
    And the following "group members" exist:
      | user     | group  |
      | studenta | groupa |
      | studentb | groupb |
      | tutor    | groupa |

  Scenario: A folder export includes every selected file
    Given the following "local_downloadcenter > export fixtures" exist:
      | course  | scenario       |
      | EXPORTS | small_download |
    And I log in as "studentb"
    And I am on "Test course" course homepage
    And I navigate to "Download center" in current page administration
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain "24" files named "control-*.txt"
    And the Downloadcenter ZIP should satisfy:
      | contains file | control-01.txt |
      | contains file | control-24.txt |
      | contains text | FOLDER-FILE-24 |
