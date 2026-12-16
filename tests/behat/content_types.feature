@local @local_downloadcenter
Feature: Content types in the Download center ZIP
  In order to read pages, books, glossaries and assignments offline
  As a teacher or student
  I need their content exported into the ZIP archive

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher1 | teacher1@example.com |
      | student1 | Sam1      | Student1 | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | numsections | initsections |
      | Course 1 | C1        | 0        | 1           | 0            |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following Downloadcenter sections exist:
      | course | section | name      |
      | C1     | 1       | Materials |

  Scenario: A plain page is downloaded as an HTML file
    Given the following "activities" exist:
      | activity | name       | course | section | content                       |
      | page     | Plain page | C1     | 1       | <p>Plain page marker 1234</p> |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html                |
      | Materials/Plain page.html |
    And the Downloadcenter ZIP entry "Materials/Plain page.html" should contain "Plain page marker 1234"
    And the Downloadcenter ZIP entry "Materials/Plain page.html" should contain "<title>Plain page</title>"

  Scenario: A page with an embedded image is downloaded as HTML plus a folder with the image
    Given the following "activities" exist:
      | activity | name       | course | section | content                                                         |
      | page     | Image page | C1     | 1       | <p>Picture</p><img src="@@PLUGINFILE@@/gd-logo.png" alt="logo"> |
    And the following Downloadcenter activity files exist:
      | activity | name       | filearea | source                         |
      | page     | Image page | content  | lib/tests/fixtures/gd-logo.png |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path | Materials/Image page.html             |
      | contains path | Materials/Image page/data/gd-logo.png |
    And the Downloadcenter ZIP entry "Materials/Image page/data/gd-logo.png" should match fixture "lib/tests/fixtures/gd-logo.png"
    And the Downloadcenter ZIP entry "Materials/Image page.html" should contain "data/gd-logo.png"

  Scenario Outline: Embedded images use the cleaned page directory in the ZIP
    Given the following "activities" exist:
      | activity | name    | course | section | content                                           |
      | page     | <title> | C1     | 1       | <img src="@@PLUGINFILE@@/gd-logo.png" alt="logo"> |
    And the following Downloadcenter activity files exist:
      | activity | name    | filearea | source                         |
      | page     | <title> | content  | lib/tests/fixtures/gd-logo.png |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    And I set the field "Add numbering to files and folders" to "<numbering>"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP entry "<path>.html" should contain "<encoded>/data/gd-logo.png"
    And the Downloadcenter ZIP entry "<path>/data/gd-logo.png" should match fixture "lib/tests/fixtures/gd-logo.png"
    And every relative link in the Downloadcenter ZIP entry "<path>.html" should point to a ZIP entry
    And every relative link in the Downloadcenter ZIP entry "index.html" should point to a ZIP entry

    Examples:
      | title              | numbering | path                         | encoded                  |
      | Issue 19 - p_q?r:s | 0         | Materials/Issue 19 - p_q_rs  | Issue%2019%20-%20p_q_rs  |
      | Week*? #1          | 1         | 1_Materials/1_Week__ #1     | 1_Week__%20%231          |
      | A+B?100%           | 0         | Materials/A+B_100%          | A%2BB_100%25             |
      | %20?literal        | 0         | Materials/%20_literal       | %2520_literal            |
      | Übung*             | 1         | 1_Materials/1_Übung_        | 1_%C3%9Cbung_            |

  Scenario: A book is downloaded as one HTML file with all chapters
    Given the following "activities" exist:
      | activity | name      | course | section |
      | book     | Test Book | C1     | 1       |
    And the following "mod_book > chapters" exist:
      | book      | title          | content                  |
      | Test Book | Kappa chapter  | First chapter text 1111  |
      | Test Book | Omega chapter  | Second chapter text 2222 |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html               |
      | Materials/Test Book.html |
    And the Downloadcenter ZIP entry "Materials/Test Book.html" should contain "Kappa chapter</h"
    And the Downloadcenter ZIP entry "Materials/Test Book.html" should contain "First chapter text 1111"
    And the Downloadcenter ZIP entry "Materials/Test Book.html" should contain "Omega chapter</h"
    And the Downloadcenter ZIP entry "Materials/Test Book.html" should contain "Second chapter text 2222"

  Scenario: A glossary is downloaded with its entries
    Given the following "activities" exist:
      | activity | name          | course | section |
      | glossary | Test Glossary | C1     | 1       |
    And the following "mod_glossary > entries" exist:
      | glossary      | concept  | definition               | user     |
      | Test Glossary | Aardvark | Aardvark definition 3333 | teacher1 |
      | Test Glossary | Zebra    | Zebra definition 4444    | teacher1 |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP entry "Materials/Test Glossary/Test Glossary.html" should contain "Aardvark"
    And the Downloadcenter ZIP entry "Materials/Test Glossary/Test Glossary.html" should contain "Aardvark definition 3333"
    And the Downloadcenter ZIP entry "Materials/Test Glossary/Test Glossary.html" should contain "Zebra definition 4444"

  Scenario: A glossary without print view is offered to teachers only
    Given the following "activities" exist:
      | activity | name            | course | section | allowprintview |
      | glossary | Closed glossary | C1     | 1       | 0              |
      | page     | Other page      | C1     | 1       |                |
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    Then "Closed glossary" should be listed in the Downloadcenter section "Materials"
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    And I should not see "Closed glossary"
    And "Other page" should be listed in the Downloadcenter section "Materials"

  Scenario: A file resource that is an alias to a private file is downloaded with the content of the original
    Given the following "activities" exist:
      | activity | name       | course | section |
      | resource | Alias file | C1     | 1       |
    And the following Downloadcenter alias files exist:
      | user     | name       | source                                                   |
      | teacher1 | Alias file | local/downloadcenter/tests/fixtures/downloadcenter_a.txt |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    And "Alias file" should be listed in the Downloadcenter section "Materials"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html               |
      | Materials/Alias file.txt |
    And the Downloadcenter ZIP entry "Materials/Alias file.txt" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_a.txt"
    And the Downloadcenter private file "downloadcenter_a.txt" of "teacher1" is replaced with fixture "local/downloadcenter/tests/fixtures/downloadcenter_b.txt"
    And I am on the "C1" "local_downloadcenter > Download center" page
    And I download the selected Downloadcenter resources
    And the Downloadcenter ZIP entry "Materials/Alias file.txt" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_b.txt"

  Scenario: Assignment description files are downloaded for teachers and students
    Given the following "activities" exist:
      | activity | name            | course | section | intro                 | alwaysshowdescription |
      | assign   | Test Assignment | C1     | 1       | Assignment intro 5555 | 1                     |
    And the following Downloadcenter activity files exist:
      | activity | name            | filearea        | source                                                   |
      | assign   | Test Assignment | introattachment | local/downloadcenter/tests/fixtures/downloadcenter_a.txt |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP entry "Materials/Test Assignment/intro/downloadcenter_a.txt" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_a.txt"
    And the Downloadcenter ZIP entry "Materials/Test Assignment/intro/intro.html" should contain "Assignment intro 5555"
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I download the selected Downloadcenter resources
    And the Downloadcenter ZIP should satisfy:
      | contains path | Materials/Test Assignment/intro/downloadcenter_a.txt |
