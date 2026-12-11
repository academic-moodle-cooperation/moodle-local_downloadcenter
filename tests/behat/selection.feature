@local @local_downloadcenter @javascript
Feature: Selecting content in the Download center
  In order to download only what I need
  As a teacher or student
  I need to select sections, all or none, and content types

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Sam1      | Student1 | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | numsections | initsections |
      | Course 1 | C1        | 0        | 2           | 0            |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following Downloadcenter sections exist:
      | course | section | name      |
      | C1     | 1       | Materials |
      | C1     | 2       | Later     |
    And the following "activities" exist:
      | activity | name       | course | section | defaultfilename                                          | uploaded | content    |
      | page     | Alpha page | C1     | 1       |                                                          |          | Alpha text |
      | resource | Beta file  | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |            |
      | page     | Gamma page | C1     | 2       |                                                          |          | Gamma text |
      | resource | Delta file | C1     | 2       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |            |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"

  Scenario: Section checkboxes select and unselect their content
    When I set the field with xpath "//input[@name='item_topic_1']" to ""
    Then the field "Alpha page" matches value ""
    And the field "Beta file" matches value ""
    And the field "Gamma page" matches value "1"
    And I set the field "Beta file" to "1"
    And the field with xpath "//input[@name='item_topic_1']" matches value "1"
    And I set the field "Beta file" to ""
    And the field with xpath "//input[@name='item_topic_1']" matches value ""

  Scenario: Select all and none tick and untick every item
    When I click on "#downloadcenter-none-included" "css_element"
    Then the field "Alpha page" matches value ""
    And the field "Delta file" matches value ""
    And the field with xpath "//input[@name='item_topic_1']" matches value ""
    And the field with xpath "//input[@name='item_topic_2']" matches value ""
    And the field "Create table of contents" matches value "1"
    And I click on "#downloadcenter-all-included" "css_element"
    And the field "Alpha page" matches value "1"
    And the field "Delta file" matches value "1"
    And the field with xpath "//input[@name='item_topic_2']" matches value "1"

  Scenario: Type options select one content type in all sections
    When I click on "Show type options" "link"
    And I wait "1" seconds
    Then I should see "Hide type options"
    And I should see "Pages" in the "#mod_select_links" "css_element"
    And I should see "Files" in the "#mod_select_links" "css_element"
    And "#downloadcenter-all-mod_book" "css_element" should not exist
    And I click on "#downloadcenter-none-mod_resource" "css_element"
    And the field "Beta file" matches value ""
    And the field "Delta file" matches value ""
    And the field "Alpha page" matches value "1"
    And the field "Gamma page" matches value "1"
    And I download the selected Downloadcenter resources
    And the Downloadcenter ZIP should contain exactly:
      | index.html                |
      | Materials/Alpha page.html |
      | Later/Gamma page.html     |
    And I click on "Hide type options" "link"
    And I should see "Show type options"

  Scenario: Selecting a type after selecting none ticks the parent sections
    When I click on "#downloadcenter-none-included" "css_element"
    And I click on "Show type options" "link"
    And I wait "1" seconds
    And I click on "#downloadcenter-all-mod_resource" "css_element"
    Then the field "Beta file" matches value "1"
    And the field "Delta file" matches value "1"
    And the field "Alpha page" matches value ""
    And the field with xpath "//input[@name='item_topic_1']" matches value "1"
    And the field with xpath "//input[@name='item_topic_2']" matches value "1"
    And I download the selected Downloadcenter resources
    And the Downloadcenter ZIP should contain exactly:
      | index.html              |
      | Materials/Beta file.txt |
      | Later/Delta file.txt    |
