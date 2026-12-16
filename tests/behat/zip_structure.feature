@local @local_downloadcenter
Feature: ZIP archive structure of the Download center
  In order to work with the course content offline
  As a teacher or student
  I need a ZIP archive with one folder per section and the selected content

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher1 | teacher1@example.com |
      | student1 | Sam1      | Student1 | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | numsections | initsections |
      | Course 1 | C1        | 0        | 3           | 0            |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following Downloadcenter sections exist:
      | course | section | name      |
      | C1     | 1       | Materials |
    And the following "activities" exist:
      | activity | name      | course | section | defaultfilename                                          | uploaded | content          |
      | resource | Test File | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |                  |
      | page     | Test Page | C1     | 1       |                                                          |          | Page marker 4711 |

  Scenario: Default download has one folder per non-empty section, files keep their content
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html               |
      | Materials/Test File.txt  |
      | Materials/Test Page.html |
    And the Downloadcenter ZIP entry "Materials/Test File.txt" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_a.txt"
    And the Downloadcenter ZIP entry "Materials/Test Page.html" should contain "Page marker 4711"
    And the Downloadcenter ZIP filename should match "/^C1_\d{8}_\d{4}\.zip$/"

  Scenario: The ZIP contains exactly the selected items
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    And I set the field "Test Page" to ""
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html              |
      | Materials/Test File.txt |

  Scenario: Unticking a section leaves it out of the ZIP
    Given the following "activities" exist:
      | activity | name         | course | section | defaultfilename                                          | uploaded |
      | resource | General file | C1     | 0       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I set the field with xpath "//input[@name='item_topic_1']" to ""
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html               |
      | General/General file.txt |

  Scenario: Folders keep their subfolders, folders shown on the course page download too
    Given the following "activities" exist:
      | activity | name          | course | section | display |
      | folder   | Test Folder   | C1     | 1       | 0       |
      | folder   | Inline folder | C1     | 1       | 1       |
    And the following Downloadcenter activity files exist:
      | activity | name          | filearea | filepath     | source                                                   |
      | folder   | Test Folder   | content  | /            | local/downloadcenter/tests/fixtures/downloadcenter_a.txt |
      | folder   | Test Folder   | content  | /Sub folder/ | local/downloadcenter/tests/fixtures/downloadcenter_b.txt |
      | folder   | Inline folder | content  | /            | local/downloadcenter/tests/fixtures/downloadcenter_b.txt |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html                                            |
      | Materials/Test File.txt                               |
      | Materials/Test Page.html                              |
      | Materials/Test Folder/downloadcenter_a.txt            |
      | Materials/Test Folder/Sub folder/downloadcenter_b.txt |
      | Materials/Inline folder/downloadcenter_b.txt          |
    And the Downloadcenter ZIP entry "Materials/Test Folder/Sub folder/downloadcenter_b.txt" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_b.txt"

  Scenario: Sections without a custom name use the name shown in the course
    Given the following "activities" exist:
      | activity | name         | course | section | defaultfilename                                          | uploaded |
      | resource | General file | C1     | 0       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
      | resource | Unnamed file | C1     | 2       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path | General/General file.txt     |
      | contains path | New section/Unnamed file.txt |

  Scenario: The first section uses its custom title as folder name
    Given the following "activities" exist:
      | activity | name         | course | section | defaultfilename                                          | uploaded |
      | resource | General file | C1     | 0       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
    And the following Downloadcenter sections exist:
      | course | section | name         |
      | C1     | 0       | Course intro |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path      | Course intro/General file.txt |
      | excludes path text | General/                      |

  Scenario: Special characters in section names give a valid folder name
    Given the following Downloadcenter sections exist:
      | course | section | name                                    |
      | C1     | 1       | Week 1: Intro? <Basics> "quoted" & more |
    And the following "activities" exist:
      | activity | name        | course | section | defaultfilename                                          | uploaded |
      | resource | Lecture 1.2 | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path      | Week 1 Intro_  quoted  more/Test File.txt   |
      | contains path      | Week 1 Intro_  quoted  more/Lecture 1.2.txt |
      | excludes path text | :                                           |
      | excludes path text | ?                                           |
      | excludes path text | "                                           |
      | excludes path text | <                                           |

  Scenario: Sections and activities with the same name are numbered
    Given the following Downloadcenter sections exist:
      | course | section | name      |
      | C1     | 2       | Same name |
      | C1     | 3       | Same name |
    And the following "activities" exist:
      | activity | name      | course | section | defaultfilename                                          | uploaded |
      | resource | Dup       | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |
      | resource | Dup       | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
      | resource | Sec2 file | C1     | 2       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |
      | resource | Sec3 file | C1     | 3       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path | Materials/Dup1.txt       |
      | contains path | Materials/Dup2.txt       |
      | contains path | Same name1/Sec2 file.txt |
      | contains path | Same name2/Sec3 file.txt |
    And the Downloadcenter ZIP entry "Materials/Dup1.txt" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_a.txt"
    And the Downloadcenter ZIP entry "Materials/Dup2.txt" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_b.txt"

  Scenario Outline: Cleaned section and file names keep distinct contents and index links
    Given the following Downloadcenter sections exist:
      | course | section | name |
      | C1     | 2       | x_y  |
      | C1     | 3       | x?y  |
    And the following "activities" exist:
      | activity | name  | course | section | defaultfilename                                          | uploaded |
      | resource | Pair_ | C1     | 2       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |
      | resource | Pair? | C1     | 2       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
      | resource | Pair_ | C1     | 3       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I set the field with xpath "//input[@name='item_topic_1']" to ""
    And I set the field "Add numbering to files and folders" to "<numbering>"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP entry "<first>" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_a.txt"
    And the Downloadcenter ZIP entry "<second>" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_b.txt"
    And the Downloadcenter ZIP entry "<third>" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_b.txt"
    And the Downloadcenter ZIP entry "index.html" should contain "./<first>"
    And the Downloadcenter ZIP entry "index.html" should contain "./<second>"
    And the Downloadcenter ZIP entry "index.html" should contain "./<third>"
    And every relative link in the Downloadcenter ZIP entry "index.html" should point to a ZIP entry

    Examples:
      | numbering | first             | second            | third             |
      | 0         | x_y1/Pair_1.txt   | x_y1/Pair_2.txt   | x_y2/Pair_.txt    |
      | 1         | 1_x_y/1_Pair_.txt | 1_x_y/2_Pair_.txt | 2_x_y/1_Pair_.txt |

  Scenario Outline: Downloading colliding names without an index preserves just the selected files
    Given the following "activities" exist:
      | activity | name  | course | section | defaultfilename                                          | uploaded |
      | resource | Pair? | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |
      | resource | Pair* | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    And I set the field "Create table of contents" to ""
    And I set the field "Test File" to ""
    And I set the field "Test Page" to ""
    And I set the field "Pair?" to "<first>"
    And I set the field "Pair*" to "<second>"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | Materials/Pair_.txt |
    And the Downloadcenter ZIP entry "Materials/Pair_.txt" should match fixture "local/downloadcenter/tests/fixtures/<fixture>"

    Examples:
      | first | second | fixture              |
      | 1     | 0      | downloadcenter_a.txt |
      | 0     | 1      | downloadcenter_b.txt |

  Scenario: Numbered section names are reserved before duplicate sections are renamed
    Given the following Downloadcenter sections exist:
      | course | section | name     |
      | C1     | 1       | Example  |
      | C1     | 2       | Example  |
      | C1     | 3       | Example1 |
    And the following "activities" exist:
      | activity | name      | course | section | content       |
      | page     | Test Page | C1     | 2       | Second marker |
      | page     | Test Page | C1     | 3       | Third marker  |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP entry "Example2/Test Page.html" should contain "Page marker 4711"
    And the Downloadcenter ZIP entry "Example3/Test Page.html" should contain "Second marker"
    And the Downloadcenter ZIP entry "Example1/Test Page.html" should contain "Third marker"
    And every relative link in the Downloadcenter ZIP entry "index.html" should point to a ZIP entry

  Scenario: A subsection and a sibling Folder keep separate files after cleaning
    Given the following "activities" exist:
      | activity   | name  | course | section | defaultfilename                                          | uploaded |
      | subsection | Lab/1 | C1     | 1       |                                                          |          |
      | resource   | Notes | C1     | 4       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |
      | folder     | Lab1  | C1     | 1       |                                                          |          |
    And the following Downloadcenter activity files exist:
      | activity | name | filearea | filename  | source                                                   |
      | folder   | Lab1 | content  | Notes.txt | local/downloadcenter/tests/fixtures/downloadcenter_b.txt |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP entry "Materials/Lab1/Notes.txt" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_a.txt"
    And the Downloadcenter ZIP entry "Materials/Lab11/Notes.txt" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_b.txt"
    And the Downloadcenter ZIP entry "index.html" should contain "./Materials/Lab1/Notes.txt"
    And the Downloadcenter ZIP entry "index.html" should contain "./Materials/Lab11/Notes.txt"
    And every relative link in the Downloadcenter ZIP entry "index.html" should point to a ZIP entry

  Scenario: Subsection content is put in a nested folder
    Given the following "activities" exist:
      | activity   | name         | course | section | defaultfilename                                          | uploaded |
      | subsection | Subsection 1 | C1     | 1       |                                                          |          |
      | resource   | Sub file     | C1     | 4       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path | Materials/Subsection 1/Sub file.txt |

  Scenario: Long section and activity names are shortened to 64 characters
    Given the following Downloadcenter sections exist:
      | course | section | name                                                                         |
      | C1     | 2       | A section title that is clearly much longer than sixty-four characters total |
    And the following "activities" exist:
      | activity | name                                                                     | course | section | defaultfilename                                          | uploaded |
      | resource | A resource name that is clearly much longer than sixty-four characters!! | C1     | 2       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path | A section title that is clearly___an sixty-four characters total/A resource name that is clearly___r than sixty-four characters!!.txt |

  Scenario: A file resource with several files downloads only its main file
    Given the following Downloadcenter activity files exist:
      | activity | name      | filearea | source                                                   | filename  | main |
      | resource | Test File | content  | local/downloadcenter/tests/fixtures/downloadcenter_b.txt |           | 1    |
      | resource | Test File | content  | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | other.txt |      |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html               |
      | Materials/Test File.txt  |
      | Materials/Test Page.html |
    And the Downloadcenter ZIP entry "Materials/Test File.txt" should match fixture "local/downloadcenter/tests/fixtures/downloadcenter_b.txt"

  Scenario: File resources keep the extension of the uploaded file
    Given the following "activities" exist:
      | activity | name  | course | section | defaultfilename                                          | uploaded |
      | resource | Notes | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |
      | resource | Photo | C1     | 1       | lib/tests/fixtures/1.jpg                                 | 1        |
      | resource | Clip  | C1     | 1       | lib/editor/tiny/tests/behat/fixtures/moodle-logo.mp4     | 1        |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html               |
      | Materials/Test File.txt  |
      | Materials/Test Page.html |
      | Materials/Notes.txt      |
      | Materials/Photo.jpg      |
      | Materials/Clip.mp4       |

  Scenario: A section name of only spaces is shown and downloaded as "Untitled"
    Given the following "activities" exist:
      | activity | name        | course | section | defaultfilename                                          | uploaded |
      | resource | Spaces file | C1     | 2       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I turn editing mode on
    And I edit the section "2"
    And I set the field "Section name" to "   "
    And I press "Save changes"
    And I am on the "C1" "local_downloadcenter > Download center" page
    And "Spaces file" should be listed in the Downloadcenter section "Untitled"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path | Untitled/Spaces file.txt |

  @javascript
  Scenario: A deleted section is not listed and not downloaded
    Given the following "activities" exist:
      | activity | name      | course | section | defaultfilename                                          | uploaded |
      | resource | Sec2 file | C1     | 2       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |
      | resource | Sec3 file | C1     | 3       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |
    And I am on the "C1" "Course" page logged in as "teacher1"
    And I turn editing mode on
    And I delete section "2"
    And I click on "Delete" "button" in the "Delete section?" "dialogue"
    When I am on the "C1" "local_downloadcenter > Download center" page
    Then the Downloadcenter page should show 3 section cards
    And I should not see "Sec2 file"
    And I should see "Sec3 file"
    And I download the selected Downloadcenter resources
    And the Downloadcenter ZIP should satisfy:
      | excludes file | Sec2 file.txt |
      | contains file | Sec3 file.txt |
