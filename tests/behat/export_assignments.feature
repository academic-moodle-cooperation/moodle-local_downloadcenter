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

  Scenario Outline: The table of contents links to team submission files
    Given the following "activity" exists:
      | activity                           | assign    |
      | course                             | EXPORTS   |
      | name                               | Team work |
      | teamsubmission                     | 1         |
      | submissiondrafts                   | 0         |
      | assignsubmission_file_enabled      | 1         |
      | assignsubmission_file_maxfiles     | 1         |
      | assignsubmission_file_maxsizebytes | 1048576   |
    And the following "mod_assign > submissions" exist:
      | assign    | user     | file                                                     |
      | Team work | studenta | local/downloadcenter/tests/fixtures/downloadcenter_a.txt |
    And I am on the "EXPORTS" "local_downloadcenter > Download center" page logged in as "<user>"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP entry "index.html" should contain "Submissions/Group%20Group%20A/downloadcenter_a.txt"
    And every relative link in the Downloadcenter ZIP entry "index.html" should point to a ZIP entry

    Examples:
      | user     |
      | tutor    |
      | studenta |

  Scenario: A teacher downloads both online texts from students with the same name
    Given the following "users" exist:
      | username | firstname | lastname | email                  |
      | alex1    | Alex      | Smith    | alex1@example.invalid  |
      | alex2    | Alex      | Smith    | alex2@example.invalid  |
    And the following "course enrolments" exist:
      | user  | course  | role    |
      | alex1 | EXPORTS | student |
      | alex2 | EXPORTS | student |
    And the following "activity" exists:
      | activity                            | assign  |
      | course                              | EXPORTS |
      | name                                | Essay   |
      | submissiondrafts                    | 0       |
      | assignsubmission_onlinetext_enabled | 1       |
    And the following "mod_assign > submissions" exist:
      | assign | user  | onlinetext      |
      | Essay  | alex1 | First response  |
      | Essay  | alex2 | Second response |
    And I am on the "EXPORTS" "local_downloadcenter > Download center" page logged in as "tutor"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain "2" files named "Online text.html"
    And the Downloadcenter ZIP should satisfy:
      | contains text | First response  |
      | contains text | Second response |
    And every relative link in the Downloadcenter ZIP entry "index.html" should point to a ZIP entry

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
    And I am on the "Test assignment" "assign activity" page logged in as "studentb"
    And I should not see "ASSIGNMENT-DESCRIPTION"
    And I am on "Test course" course homepage
    And I navigate to "Download center" in current page administration
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains file | index.html             |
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
