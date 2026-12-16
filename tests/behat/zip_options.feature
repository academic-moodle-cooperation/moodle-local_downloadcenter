@local @local_downloadcenter
Feature: Download options of the Download center
  In order to get the ZIP archive in the form I need
  As a teacher or student
  I need options for the table of contents, original file names and numbering

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher1 | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | numsections | initsections |
      | Course 1 | C1        | 0        | 3           | 0            |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following Downloadcenter sections exist:
      | course | section | name      |
      | C1     | 1       | Materials |
      | C1     | 3       | Later     |
    And the following "activities" exist:
      | activity   | name         | course | section | defaultfilename                                          | uploaded | content          |
      | resource   | Test File    | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |                  |
      | page       | Test Page    | C1     | 1       |                                                          |          | Page marker 4711 |
      | subsection | Subsection 1 | C1     | 1       |                                                          |          |                  |
      | resource   | Later file   | C1     | 3       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |                  |
      | resource   | Sub file     | C1     | 4       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |                  |

  Scenario: The table of contents links to every downloaded file
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP entry "index.html" should contain "Table of contents"
    And the Downloadcenter ZIP entry "index.html" should contain "Course 1"
    And the Downloadcenter ZIP entry "index.html" should contain "/course/view.php?id="
    And the Downloadcenter ZIP entry "index.html" should contain "Materials"
    And the Downloadcenter ZIP entry "index.html" should contain "Subsection 1"
    And the Downloadcenter ZIP entry "index.html" should contain "Later"
    And the Downloadcenter ZIP entry "index.html" should contain "Materials/Test%20File.txt"
    And the Downloadcenter ZIP entry "index.html" should contain "Materials/Subsection%201/Sub%20file.txt"
    And every relative link in the Downloadcenter ZIP entry "index.html" should point to a ZIP entry

  Scenario Outline: The table of contents links to files in a section with special characters
    Given the following Downloadcenter sections exist:
      | course | section | name                    |
      | C1     | 1       | Week a:b_c\d*e?f"gi\|j |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I set the field "Download files with original file name" to "<original>"
    And I set the field "Add numbering to files and folders" to "<numbering>"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP entry "index.html" should contain "<link>"
    And every relative link in the Downloadcenter ZIP entry "index.html" should point to a ZIP entry

    Examples:
      | original | numbering | link                                         |
      | 0        | 0         | Week%20ab_cd_e_fgij/Test%20File.txt          |
      | 0        | 1         | 1_Week%20ab_cd_e_fgij/1_Test%20File.txt      |
      | 1        | 0         | Week%20ab_cd_e_fgij/downloadcenter_a.txt     |
      | 1        | 1         | 1_Week%20ab_cd_e_fgij/1_downloadcenter_a.txt |

  Scenario: Without the table of contents option there is no index.html
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I set the field "Create table of contents" to ""
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | excludes path | index.html              |
      | contains path | Materials/Test File.txt |

  Scenario: File resources can be downloaded with their original file name
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I set the field "Download files with original file name" to "1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path | Materials/downloadcenter_a.txt              |
      | excludes path | Materials/Test File.txt                     |
      | contains path | Materials/Test Page.html                    |
      | contains path | Later/downloadcenter_b.txt                  |
      | contains path | Materials/Subsection 1/downloadcenter_b.txt |

  Scenario: Numbering prefixes sections and items in course order
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I set the field "Add numbering to files and folders" to "1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html                                |
      | 1_Materials/1_Test File.txt               |
      | 1_Materials/2_Test Page.html              |
      | 1_Materials/3_Subsection 1/1_Sub file.txt |
      | 2_Later/1_Later file.txt                  |

  Scenario: Numbering only counts the sections that are downloaded
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I set the field with xpath "//input[@name='item_topic_1']" to ""
    And I set the field "Add numbering to files and folders" to "1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html               |
      | 1_Later/1_Later file.txt |

  Scenario: Original file names and numbering can be combined
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I set the field "Download files with original file name" to "1"
    And I set the field "Add numbering to files and folders" to "1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should satisfy:
      | contains path | 1_Materials/1_downloadcenter_a.txt |
      | contains path | 2_Later/1_downloadcenter_b.txt     |

  Scenario: The ZIP filename starts with the course short name and ends with the time
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP filename should match "/^C1_\d{8}_\d{4}\.zip$/"
