@gradingform @gradingform_matrix @javascript
Feature: Links in level text work while grading
  In order to look up guidance while grading
  As a teacher
  I need to follow links in a level's text without changing the selected level

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | format |
      | Course 1 | C1        | topics |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | name              | intro | course | idnumber | advancedgradingmethod_submissions |
      | assign   | Test assignment 1 | Test  | C1     | assign1  | matrix                            |

  Scenario: Following a link does not select the level
    Given I log in as "teacher1"
    And I change window size to "large"
    And I am on "Course 1" course homepage
    And I go to "Test assignment 1" advanced grading definition page
    And I set the following fields to these values:
      | Name | Assignment 1 matrix |
    And I define the following matrix:
      | Spelling | Weak | 0 | See [the guide](#guidelink) | 1 |
    And I press "Save grading form and make it ready"
    And I go to "Student 1" "Test assignment 1" activity advanced grading page
    When I click on "the guide" "link" in the ".gradingform_matrix" "css_element"
    Then the url should match "#guidelink"
    And ".gradingform_matrix .level.checked" "css_element" should not exist
    And I click on "Weak" "text" in the ".gradingform_matrix" "css_element"
    And ".gradingform_matrix .level.checked" "css_element" should exist
