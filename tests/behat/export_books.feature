# @author Clemens Marx
@local @local_downloadcenter @local_downloadcenter_exports @local_downloadcenter_export_books
Feature: Book exports follow chapter visibility and print permissions
  In order to archive readable course books
  As a course participant
  I can download permitted chapters and their files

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

  Scenario: Book exports include files from visible chapters
    Given the following "local_downloadcenter > export fixtures" exist:
      | course  | scenario |
      | EXPORTS | book     |
    And I am on the "Test book" "book activity" page logged in as "studentb"
    And I should see "Visible chapter"
    And I should not see "Hidden chapter"
    And I am on "Test course" course homepage
    And I navigate to "Download center" in current page administration
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains file | public.txt          |
      | excludes text | HIDDEN-CHAPTER-TEXT |
      | excludes file | hidden.txt          |

  Scenario Outline: Book exports require read and print permissions
    Given the following "local_downloadcenter > export fixtures" exist:
      | course  | scenario   |
      | EXPORTS | <scenario> |
    And user "studentb" should lack capability "<capability>" in activity "Test book"
    And I log in as "studentb"
    And I am on "Test course" course homepage
    When I navigate to "Download center" in current page administration
    Then "#region-main input[name^='item_book_']" "css_element" should not exist

    Examples:
      | scenario   | capability           |
      | book_read  | mod/book:read        |
      | book_print | booktool/print:print |
