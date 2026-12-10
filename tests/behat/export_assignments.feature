# @author Clemens Marx
@local @local_downloadcenter @local_downloadcenter_exports @local_downloadcenter_export_assignments
Feature: Assignment exports follow groups, participant identities and opening dates
  In order to archive assignment materials and submissions
  As a student or grader
  I can download the content available to my role and groups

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

  Scenario: A tutor exports submissions from their permitted groups
    Given the following "local_downloadcenter > export fixtures" exist:
      | course  | scenario |
      | EXPORTS | groups   |
    And I am on the "Test assignment" "assign activity" page logged in as "tutor"
    And I follow "Submissions"
    And I should see "Test StudentA"
    And I should not see "Test StudentB"
    And I am on "Test course" course homepage
    And I navigate to "Download center" in current page administration
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains file | a-submission.txt |
      | contains text | SUBMISSION-A     |
      | excludes file | b-submission.txt |

  Scenario: A tutor without group membership exports no student submissions
    Given the following "local_downloadcenter > export fixtures" exist:
      | course  | scenario  |
      | EXPORTS | no_groups |
    And I am on the "Test assignment" "assign activity" page logged in as "tutor"
    And "Submissions" "link" should not exist
    And I should not see "Test StudentA"
    And I should not see "Test StudentB"
    And I am on "Test course" course homepage
    And I navigate to "Download center" in current page administration
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains file | intro.html       |
      | excludes file | a-submission.txt |
      | excludes file | b-submission.txt |

  Scenario: Anonymous assignment exports use participant identifiers
    Given the following "local_downloadcenter > export fixtures" exist:
      | course  | scenario |
      | EXPORTS | blind    |
    And I am on the "Test assignment" "assign activity" page logged in as "tutor"
    And I follow "Submissions"
    And I should not see "Test StudentA"
    And I should not see "Test StudentB"
    And I am on "Test course" course homepage
    And I navigate to "Download center" in current page administration
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain "2" files named "answer.txt"
    And the Downloadcenter ZIP should satisfy:
      | contains text      | SUBMISSION-A  |
      | contains text      | SUBMISSION-B  |
      | excludes path text | Test StudentA |
      | excludes path text | Test StudentB |

  Scenario Outline: Assignment introductory files follow the student's effective opening date
    Given the following "local_downloadcenter > export fixtures" exist:
      | course  | scenario   |
      | EXPORTS | <scenario> |
    And the following "activities" exist:
      | activity | name           | course  | content              |
      | page     | Public control | EXPORTS | PUBLIC-PAGE-CONTROL  |
    And I am on the "Test assignment" "assign activity" page logged in as "studentb"
    And I should not see "ASSIGNMENT-DESCRIPTION"
    And I am on "Test course" course homepage
    And I navigate to "Download center" in current page administration
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains text | PUBLIC-PAGE-CONTROL    |
      | excludes text | ASSIGNMENT-DESCRIPTION |
      | excludes file | assessment.txt         |

    Examples:
      | scenario       |
      | user_override  |
      | group_override |

  Scenario: A grader with access to all groups can download both group submissions
    Given the following "local_downloadcenter > export fixtures" exist:
      | course  | scenario   |
      | EXPORTS | all_groups |
    And I log in as "tutor"
    And I am on "Test course" course homepage
    And I navigate to "Download center" in current page administration
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains file | a-submission.txt |
      | contains file | b-submission.txt |

  Scenario: A student exports only their own submission
    Given the following "local_downloadcenter > export fixtures" exist:
      | course  | scenario |
      | EXPORTS | groups   |
    And I log in as "studentb"
    And I am on "Test course" course homepage
    And I navigate to "Download center" in current page administration
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains file | b-submission.txt |
      | excludes file | a-submission.txt |
