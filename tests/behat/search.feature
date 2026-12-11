@local @local_downloadcenter @javascript
Feature: Searching content in the Download center
  In order to find content in a big course
  As a teacher or student
  I need to filter the Download center by title

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Sam1      | Student1 | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | numsections | initsections |
      | Course 1 | C1        | 0        | 3           | 0            |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following Downloadcenter sections exist:
      | course | section | name          |
      | C1     | 1       | Materials     |
      | C1     | 2       | Later         |
      | C1     | 3       | Empty section |
    And the following "activities" exist:
      | activity | name       | course | section | defaultfilename                                          | uploaded | content    |
      | page     | Alpha Page | C1     | 1       |                                                          |          | Alpha text |
      | resource | Beta file  | C1     | 1       | local/downloadcenter/tests/fixtures/downloadcenter_a.txt | 1        |            |
      | resource | Delta file | C1     | 2       | local/downloadcenter/tests/fixtures/downloadcenter_b.txt | 1        |            |
    And I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"

  Scenario: Typing filters items by title regardless of case
    When I set the field "downloadcenter-search-input" to "PAGE"
    Then I should see "Search results: 1"
    And I should see "Alpha Page" in the "region-main" "region"
    And I should not see "Beta file" in the "region-main" "region"
    And I should not see "Delta file" in the "region-main" "region"
    And I should not see "Later" in the "region-main" "region"
    And I set the field "downloadcenter-search-input" to "file"
    And I should see "Search results: 2"
    And I should see "Beta file" in the "region-main" "region"
    And I should see "Delta file" in the "region-main" "region"
    And I should not see "Alpha Page" in the "region-main" "region"

  Scenario: Ticks are kept across searches and after clearing the search
    Given I set the field "Beta file" to ""
    When I set the field "downloadcenter-search-input" to "delta"
    And I set the field "Delta file" to ""
    And I set the field "downloadcenter-search-input" to "file"
    Then the field "Beta file" matches value ""
    And the field "Delta file" matches value ""
    And I click on "#downloadcenter-search-clear" "css_element"
    And the field "downloadcenter-search-input" matches value ""
    And I should not see "Search results"
    And I should see "Alpha Page" in the "region-main" "region"
    And I should see "Beta file" in the "region-main" "region"
    And the field "Beta file" matches value ""
    And the field "Delta file" matches value ""
    And the field "Alpha Page" matches value "1"

  Scenario Outline: Empty sections reappear when the search is cleared
    Given I should see "Empty section" in the "region-main" "region"
    And I set the field "Beta file" to ""
    When I set the field "downloadcenter-search-input" to "p"
    Then I should see "Search results: 1"
    And I should not see "Empty section" in the "region-main" "region"
    When I click on "#downloadcenter-search-input" "css_element"
    And I <clear action>
    Then the field "downloadcenter-search-input" matches value ""
    And I should see "Empty section" in the "region-main" "region"
    And the field "Beta file" matches value ""
    And the field "Alpha Page" matches value "1"

    Examples:
      | clear action                                         |
      | click on "#downloadcenter-search-clear" "css_element" |
      | press the backspace key                              |

  Scenario: Downloading after a search only includes the matching items
    When I set the field "downloadcenter-search-input" to "file"
    And I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html              |
      | Materials/Beta file.txt |
      | Later/Delta file.txt    |
