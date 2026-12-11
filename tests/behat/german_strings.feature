@local @local_downloadcenter
Feature: German strings of the Download center
  In order to use the Download center in German
  As a teacher or student
  I need the Download center to show the strings of the German language pack

  Background:
    Given the "de" language pack is installed
    And the following "users" exist:
      | username | firstname | lastname | email                | lang |
      | teacher1 | Tina      | Teacher1 | teacher1@example.com | de   |
      | student1 | Sam1      | Student1 | student1@example.com | de   |
      | manager1 | Max       | Manager1 | manager1@example.com | de   |
    And the following "courses" exist:
      | fullname | shortname | category | numsections | initsections |
      | Course 1 | C1        | 0        | 1           | 0            |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | manager1 | C1     | manager        |
    And the following Downloadcenter sections exist:
      | course | section | name      |
      | C1     | 1       | Materials |

  Scenario Outline: Teachers and students open the German Download center from the course navigation
    Given I am on the "C1" "Course" page logged in as "<user>"
    When I click on "Download Center" "link" in the ".secondary-navigation" "css_element"
    Then the url should match "/local/downloadcenter/index\.php\?courseid=\d+$"
    And "Download Center" "heading" should exist
    And "ZIP-Archiv erstellen" "button" should exist

    Examples:
      | user     |
      | teacher1 |
      | student1 |

  Scenario: The capability has its German label on the course permissions page
    When I am on the "C1" "permissions" page logged in as "manager1"
    Then "Download Center anzeigen" "text" should exist in the "local/downloadcenter:view" "table_row"

  Scenario: Teachers see the German info message with the note about students
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    Then I should see "Hier können Sie einzelne oder alle verfügbaren Inhalte dieses Kurses als ZIP-Archiv herunterladen."
    And I should see "(Studierende können nur sichtbar/ nicht verborgene Aktivitäten und Materialien herunterladen.)"

  Scenario: Students see the German info message without the note
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    Then I should see "Hier können Sie einzelne oder alle verfügbaren Inhalte dieses Kurses als ZIP-Archiv herunterladen."
    And I should not see "Studierende können nur sichtbar"

  Scenario: Students download the ZIP with the German download button
    Given the following "activities" exist:
      | activity | name       | course | section | content                       |
      | page     | Plain page | C1     | 1       | <p>Plain page marker 1234</p> |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    And "ZIP-Archiv erstellen" "button" should exist
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html                |
      | Materials/Plain page.html |
