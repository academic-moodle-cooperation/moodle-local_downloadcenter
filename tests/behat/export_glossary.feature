# @author Clemens Marx
@local @local_downloadcenter @local_downloadcenter_exports @local_downloadcenter_export_glossary
Feature: Glossary exports follow entry approval and ownership
  In order to archive the glossary entries available to me
  As a course participant
  I can download files belonging to visible entries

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

  Scenario Outline: A glossary export includes files from entries available to the student
    Given the following "local_downloadcenter > export fixtures" exist:
      | course  | scenario |
      | EXPORTS | glossary |
    And I am on the "Test glossary" "glossary activity" page logged in as "studentb"
    And I should see "Approved control"
    And I should see "B own pending entry"
    And I should not see "A pending entry"
    And I am on "Test course" course homepage
    And I navigate to "Download center" in current page administration
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains file | styles.css                    |
      | contains file | approved.txt                  |
      | contains file | own.txt                       |
      | excludes text | PENDING-ATTACHMENT-DEFINITION |
      | excludes file | <filename>                    |

    Examples:
      | filename    |
      | pending.txt |
      | pending.svg |
