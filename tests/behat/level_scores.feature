@gradingform @gradingform_matrix @javascript
Feature: New levels get a sensible score
  In order to build a grading form without correcting scores
  As a teacher
  I need new levels to follow the scores already there, even when one is blank or uses a decimal comma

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

  Scenario: A blank score is left out when a level is added
    Given I log in as "teacher1"
    And I change window size to "large"
    And I am on "Course 1" course homepage
    And I go to "Test assignment 1" advanced grading definition page
    And I define the following matrix:
      | Spelling | Weak | 0 | Fair | 1 | Good | 2 |
    And I replace "1" matrix level with "" in "Spelling" criterion
    When I click on "matrix[criteria][NEWID1][levels][addlevel]" "button"
    Then the field "matrix[criteria][NEWID1][levels][NEWID4][score]" matches value "3"

  Scenario: Scores with a decimal comma are read in languages that use one
    Given the following "language customisations" exist:
      | component       | stringid | value |
      | core_langconfig | decsep   | ,     |
    And I log in as "teacher1"
    And I change window size to "large"
    And I am on "Course 1" course homepage
    And I go to "Test assignment 1" advanced grading definition page
    And I define the following matrix:
      | Spelling | Weak | 0 | Fair | 1 | Good | 2 |
    And I set the field "matrix[criteria][NEWID1][levels][NEWID3][score]" to "2,5"
    When I click on "matrix[criteria][NEWID1][levels][addlevel]" "button"
    Then the field "matrix[criteria][NEWID1][levels][NEWID4][score]" matches value "3,5"
