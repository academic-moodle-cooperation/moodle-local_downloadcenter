@local @local_downloadcenter
Feature: Students only download what they can access in the course
  In order to protect hidden and restricted content
  As a teacher
  I need students to get only the content they could open from the course page

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher1 | teacher1@example.com |
      | student1 | Sam1      | Student1 | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | numsections | initsections |
      | Course 1 | C1        | 0        | 2           | 0            |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following config values are set as admin:
      | allowstealth | 1 |
    And the following Downloadcenter sections exist:
      | course | section | name           | visible |
      | C1     | 1       | Materials      | 1       |
      | C1     | 2       | Hidden section | 0       |
    And the following "activities" exist:
      | activity | name            | course | section | visible | visibleoncoursepage | availability                                                            |
      | page     | Visible page    | C1     | 1       | 1       | 1                   |                                                                         |
      | page     | Hidden page     | C1     | 1       | 0       | 1                   |                                                                         |
      | page     | Stealth page    | C1     | 1       | 1       | 0                   |                                                                         |
      | page     | Restricted page | C1     | 1       | 1       | 1                   | {"op":"&","c":[{"type":"date","d":">=","t":4102444800}],"showc":[true]} |
      | page     | Section page    | C1     | 2       | 1       | 1                   |                                                                         |

  Scenario: Students do not get hidden, stealth or restricted content
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html                  |
      | Materials/Visible page.html |

  Scenario: Teachers get hidden, stealth and restricted content
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "teacher1"
    When I download the selected Downloadcenter resources
    Then the Downloadcenter ZIP should contain exactly:
      | index.html                       |
      | Materials/Visible page.html      |
      | Materials/Hidden page.html       |
      | Materials/Stealth page.html      |
      | Materials/Restricted page.html   |
      | Hidden section/Section page.html |

  Scenario: Students do not see restricted content in the Download center
    When I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    Then "Visible page" should be listed in the Downloadcenter section "Materials"
    And I should not see "Restricted page"
    And I should not see "Hidden section"

  Scenario: A student cannot download a hidden item by adding it to the request
    Given I am on the "C1" "local_downloadcenter > Download center" page logged in as "student1"
    When I download the selected Downloadcenter resources with the extra field "item_page:Hidden page"
    Then the Downloadcenter ZIP should contain exactly:
      | index.html                  |
      | Materials/Visible page.html |
