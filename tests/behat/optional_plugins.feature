@local @local_downloadcenter
Feature: Optional activity plugins in the Download center
  In order to download content from optional activity plugins
  As a teacher or student
  I need the supported plugins to be listed and downloaded and the other plugins to be left out

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher1 | teacher1@example.com |
      | student1 | Sam1      | Student1 | student1@example.com |
      | student2 | Sam2      | Student2 | student2@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | numsections | initsections |
      | Course 1 | C1        | 0        | 1           | 0            |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following Downloadcenter sections exist:
      | course | section | name      |
      | C1     | 1       | Materials |

  Scenario Outline: A Lightbox gallery is listed under its section
    Given the "mod_lightboxgallery" plugin is installed
    And the following "activities" exist:
      | activity        | name         | course | section |
      | lightboxgallery | Test gallery | C1     | 1       |
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "<user>"
    Then "Test gallery" should be listed in the Downloadcenter section "Materials"

    Examples:
      | user     |
      | teacher1 |
      | student1 |

  Scenario: The images of a Lightbox gallery are downloaded into a folder named after the gallery
    Given the "mod_lightboxgallery" plugin is installed
    And the following "activities" exist:
      | activity        | name         | course | section |
      | lightboxgallery | Test gallery | C1     | 1       |
    And the following Downloadcenter activity files exist:
      | activity        | name         | filearea       | source                         |
      | lightboxgallery | Test gallery | gallery_images | lib/tests/fixtures/gd-logo.png |
      | lightboxgallery | Test gallery | gallery_images | lib/tests/fixtures/1.jpg       |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html                         |
      | Materials/Test gallery/gd-logo.png |
      | Materials/Test gallery/1.jpg       |
    And the Downloadcenter ZIP entry "Materials/Test gallery/gd-logo.png" should match fixture "lib/tests/fixtures/gd-logo.png"
    And the Downloadcenter ZIP entry "Materials/Test gallery/1.jpg" should match fixture "lib/tests/fixtures/1.jpg"

  Scenario: A Checkmark activity is not listed
    Given the "mod_checkmark" plugin is installed
    And the following "activities" exist:
      | activity  | name           | course | section |
      | checkmark | Test checkmark | C1     | 1       |
      | page      | Other page     | C1     | 1       |
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    Then "Other page" should be listed in the Downloadcenter section "Materials"
    And I should not see "Test checkmark"

  Scenario: An Organizer activity is not listed
    Given the "mod_organizer" plugin is installed
    And the following "activities" exist:
      | activity | name       | course | section |
      | page     | Other page | C1     | 1       |
    And I log in as "teacher1"
    And I add a "organizer" activity to course "Course 1" section "1" and I fill the form with:
      | Organizer name | Test organizer |
    And I am on the "Test organizer" "organizer activity" page
    When I am on the "C1" "local_downloadcenter > Download center" page
    Then "Other page" should be listed in the Downloadcenter section "Materials"
    And I should not see "Test organizer"

  Scenario Outline: An Etherpad is listed under its section
    Given the "mod_etherpadlite" plugin is installed
    And the following "activities" exist:
      | activity     | name     | course | section |
      | etherpadlite | Test pad | C1     | 1       |
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "<user>"
    Then "Test pad" should be listed in the Downloadcenter section "Materials"

    Examples:
      | user     |
      | teacher1 |
      | student1 |

  Scenario: An Etherpad is downloaded as an HTML file of the pad
    Given the "mod_etherpadlite" plugin is installed
    And the following "activities" exist:
      | activity     | name     | course | section |
      | etherpadlite | Test pad | C1     | 1       |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html                       |
      | Materials/Test pad/Test pad.html |
    And the Downloadcenter ZIP entry "Materials/Test pad/Test pad.html" should contain "something <b>formatted</b>"

  Scenario: A hidden Etherpad is downloaded by teachers only
    Given the "mod_etherpadlite" plugin is installed
    And the following "activities" exist:
      | activity     | name       | course | section | visible |
      | etherpadlite | Test pad   | C1     | 1       | 1       |
      | etherpadlite | Hidden pad | C1     | 1       | 0       |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I download the selected Downloadcenter resources
    And the Downloadcenter ZIP should satisfy:
      | contains path | Materials/Hidden pad/Hidden pad.html |
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    Then I should not see "Hidden pad"
    And I download the selected Downloadcenter resources
    And the Downloadcenter ZIP should satisfy:
      | contains path      | Materials/Test pad/Test pad.html |
      | excludes path text | Hidden pad                       |

  Scenario: An Etherpad in separate groups mode gives one file per group and an all participants file for teachers
    Given the "mod_etherpadlite" plugin is installed
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | GA       |
      | Group B | C1     | GB       |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
      | student2 | GB    |
    And the following "activities" exist:
      | activity     | name      | course | section | groupmode |
      | etherpadlite | Group pad | C1     | 1       | 1         |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    And I download the selected Downloadcenter resources
    And the Downloadcenter ZIP should contain exactly:
      | index.html                                          |
      | Materials/Group pad/Group pad_All participants.html |
      | Materials/Group pad/Group pad_Group A.html          |
      | Materials/Group pad/Group pad_Group B.html          |
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    And I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html                                 |
      | Materials/Group pad/Group pad_Group A.html |
