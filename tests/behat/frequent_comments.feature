@gradingform @gradingform_matrix @javascript
Feature: Frequently used comments can be inserted into remarks
  In order to give good feedback quickly
  As a teacher
  I need to keep a list of comments and insert them while grading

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
    And I log in as "teacher1"
    And I change window size to "large"
    And I am on "Course 1" course homepage with editing mode on
    And I go to "Test assignment 1" advanced grading definition page
    And I set the following fields to these values:
      | Name | Assignment 1 matrix |
    And I define the following matrix:
      | Criterion 1 | Level 11 | 0 | Level 12 | 1 |

  Scenario: Write comments, insert them while grading, and keep the list from students
    Given I press "Add frequently used comment"
    And I set the field with xpath "(//ul[contains(@class,'comments-list')]//textarea)[1]" to "**Good** use of <evidence>."
    And I press "Add frequently used comment"
    And I set the field with xpath "(//ul[contains(@class,'comments-list')]//textarea)[2]" to "Name your source."
    And I press "Add frequently used comment"
    And I set the field with xpath "(//ul[contains(@class,'comments-list')]//textarea)[3]" to "Delete me"
    And I click on "(//input[@value='Delete comment'])[3]" "xpath_element"
    And I click on "Delete" "button" in the "Confirmation" "dialogue"
    And I click on "(//input[@value='Move comment up'])[2]" "xpath_element"
    When I press "Save grading form and make it ready"
    Then "Name your source." "text" should appear before "**Good** use of <evidence>." "text"
    And I should not see "Delete me"
    And I go to "Student 1" "Test assignment 1" activity advanced grading page
    And I grade by filling the matrix with:
      | Criterion 1 | 1 | Well done. |
    And I press "Insert frequently used comment"
    And I click on "**Good** use of <evidence>." "button" in the "Insert frequently used comment" "dialogue"
    And "Insert frequently used comment" "dialogue" should not exist
    # With the keyboard only. The focus went to the remark, and the buttons come after it.
    And I press the tab key
    And I press the enter key
    And "//strong[text()='Good']" "xpath_element" should exist in the "Preview of the remark" "dialogue"
    And I press the escape key
    And "Preview of the remark" "dialogue" should not exist
    And I press the tab key
    And I press the enter key
    And "Insert frequently used comment" "dialogue" should be visible
    # Past the button that closes the list.
    And I press the tab key
    And I press the tab key
    And I press the enter key
    And "Insert frequently used comment" "dialogue" should not exist
    And I press "Save changes"
    And I should see "The changes to the grade and feedback were saved"
    And I am on the "Test assignment 1" "assign activity" page logged in as student1
    And I should see "Well done."
    And "//*[contains(@class,'gradingform_matrix')]//strong[text()='Good']" "xpath_element" should be visible
    And I should see "Good use of <evidence>."
    And I should not see "**"
    And "Preview" "button" should not exist
    And I should see "Name your source."
    And "Insert frequently used comment" "button" should not exist

  Scenario: There is no button without comments
    Given I press "Save grading form and make it ready"
    When I go to "Student 1" "Test assignment 1" activity advanced grading page
    Then ".gradingform_matrix .remark textarea" "css_element" should be visible
    And "Insert frequently used comment" "button" should not exist
