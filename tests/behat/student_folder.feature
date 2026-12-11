@local @local_downloadcenter
Feature: Student folder in the Download center
  In order to get the files shared in a Student folder
  As a teacher or student
  I need the Download center to offer the files I can see in the Student folder

  Background:
    Given the "mod_publication" plugin is installed
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher1 | teacher1@example.com |
      | student1 | Sam1      | Student1 | student1@example.com |
      | student2 | Sam2      | Student2 | student2@example.com |
      | student3 | Sam3      | Student3 | student3@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | numsections | initsections |
      | Course 1 | C1        | 0        | 1           | 0            |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
    And the following Downloadcenter sections exist:
      | course | section | name      |
      | C1     | 1       | Materials |
    And the following "activities" exist:
      | activity    | name           | course | section | groupmode | obtainteacherapproval | obtainstudentapproval |
      | publication | Student folder | C1     | 1       | 0         | 1                     | 1                     |
    And the following Downloadcenter student folder files exist:
      | activity       | user     | source                                                   | filename           | teacherapproval | studentapproval |
      | Student folder | student2 | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | s2_both.txt        | 1               | 1               |
      | Student folder | student2 | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | s2_teacheronly.txt | 1               | 0               |
      | Student folder | student3 | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | s3_studentonly.txt | 0               | 1               |
      | Student folder | student1 | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | s1_own.txt         | 0               | 0               |

  Scenario Outline: A Student folder is listed under its section
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "<user>"
    Then "Student folder" should be listed in the Downloadcenter section "Materials"

    Examples:
      | user     |
      | teacher1 |
      | student1 |

  Scenario: Teachers get all files of the Student folder
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path text | Materials/Student folder/Sam2 Student2_s2_both_        |
      | contains path text | Materials/Student folder/Sam2 Student2_s2_teacheronly_ |
      | contains path text | Materials/Student folder/Sam3 Student3_s3_studentonly_ |

  Scenario: Students get the files of others that the Student folder shows them
    Given I am on the "Student folder" "publication activity" page logged in as "student1"
    And I should see "s2_both.txt"
    And I should see "s1_own.txt"
    And I should not see "s2_teacheronly.txt"
    And I should not see "s3_studentonly.txt"
    And I am on the "C1" "local_downloadcenter > Download center" page
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path text | Materials/Student folder/s2_both_ |
      | contains path text | Materials/Student folder/s1_own_  |
      | excludes path text | s2_teacheronly_                   |
      | excludes path text | s3_studentonly_                   |

  Scenario: Teachers get all files of a Student folder that imports from an assignment
    Given the following "activities" exist:
      | activity | name              | course | section | assignsubmission_file_enabled | assignsubmission_file_maxfiles | assignsubmission_file_maxsizebytes | assignsubmission_onlinetext_enabled | submissiondrafts |
      | assign   | Source assignment | C1     | 1       | 1                             | 1                              | 1024000                            | 0                                   | 0                |
    And the following "mod_assign > submissions" exist:
      | assign            | user     | file                                                     |
      | Source assignment | student1 | local/downloadcenter/tests/fixtures/downloadcenter_a.txt |
      | Source assignment | student2 | local/downloadcenter/tests/fixtures/downloadcenter_b.txt |
    And the following "activities" exist:
      | activity    | name            | course | section | groupmode | obtainteacherapproval | obtainstudentapproval |
      | publication | Imported folder | C1     | 1       | 0         | 1                     | 0                     |
    And the Downloadcenter student folder "Imported folder" imports from the assignment "Source assignment"
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path text | Materials/Imported folder/ |
    And the Downloadcenter ZIP should contain 1 files named "*downloadcenter_a_*"
    And the Downloadcenter ZIP should contain 1 files named "*downloadcenter_b_*"

  Scenario: Students get only the imported files that the Student folder shows them
    Given the following "activities" exist:
      | activity | name              | course | section | assignsubmission_file_enabled | assignsubmission_file_maxfiles | assignsubmission_file_maxsizebytes | assignsubmission_onlinetext_enabled | submissiondrafts |
      | assign   | Source assignment | C1     | 1       | 1                             | 1                              | 1024000                            | 0                                   | 0                |
    And the following "mod_assign > submissions" exist:
      | assign            | user     | file                                                     |
      | Source assignment | student1 | local/downloadcenter/tests/fixtures/downloadcenter_a.txt |
      | Source assignment | student2 | local/downloadcenter/tests/fixtures/downloadcenter_b.txt |
    And the following "activities" exist:
      | activity    | name            | course | section | groupmode | obtainteacherapproval | obtainstudentapproval |
      | publication | Imported folder | C1     | 1       | 0         | 1                     | 0                     |
    And the Downloadcenter student folder "Imported folder" imports from the assignment "Source assignment"
    And the Downloadcenter student folder file "downloadcenter_b.txt" in "Imported folder" is approved by the teacher
    And I am on the "Imported folder" "publication activity" page logged in as "student3"
    And I should see "downloadcenter_b.txt"
    And I should not see "downloadcenter_a.txt"
    And I am on the "C1" "local_downloadcenter > Download center" page
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain 1 files named "*downloadcenter_b_*"
    And the Downloadcenter ZIP should contain 0 files named "*downloadcenter_a_*"

  Scenario: Teachers get the imported files of a team submission
    Given the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | GA       |
      | Group B | C1     | GB       |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
      | student2 | GB    |
    And the following "activities" exist:
      | activity | name              | course | section | assignsubmission_file_enabled | assignsubmission_file_maxfiles | assignsubmission_file_maxsizebytes | assignsubmission_onlinetext_enabled | submissiondrafts | teamsubmission |
      | assign   | Source assignment | C1     | 1       | 1                             | 1                              | 1024000                            | 0                                   | 0                | 1              |
    And the following "mod_assign > submissions" exist:
      | assign            | user     | file                                                     |
      | Source assignment | student1 | local/downloadcenter/tests/fixtures/downloadcenter_a.txt |
      | Source assignment | student2 | local/downloadcenter/tests/fixtures/downloadcenter_b.txt |
    And the following "activities" exist:
      | activity    | name            | course | section | groupmode | obtainteacherapproval | obtainstudentapproval |
      | publication | Imported folder | C1     | 1       | 0         | 1                     | 0                     |
    And the Downloadcenter student folder "Imported folder" imports from the assignment "Source assignment"
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path text | Materials/Imported folder/Group A_downloadcenter_a |
      | contains path text | Materials/Imported folder/Group B_downloadcenter_b |
