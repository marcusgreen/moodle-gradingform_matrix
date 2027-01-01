@gradingform @gradingform_matrix @javascript
Feature: The popped out matrix can be maximised and resized
  In order to read a large matrix while grading
  As a teacher
  I should be able to change the size of the popped out grading form

  Scenario: Maximise the popout, and resize it with the keyboard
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
      | Criterion 1 | Level **11** | 0 | Level 12 | 1 | Level 13 | 2 |
    # The editor shows the text formatted.
    And "//strong[text()='11']" "xpath_element" should be visible
    And I press "Save grading form and make it ready"
    And I go to "Student 1" "Test assignment 1" activity advanced grading page
    When I click on "[data-region=popout-button]" "css_element"
    Then ".fitem.popout.local_gradinglib-popout .gradingform_matrix" "css_element" should be visible
    And I click on "Maximise" "button"
    And ".fitem.popout.local_gradinglib-maximised" "css_element" should exist
    And I click on "Maximise" "button"
    And ".fitem.popout.local_gradinglib-maximised" "css_element" should not exist
    And I click on ".local_gradinglib-resizegrip" "css_element"
    And I press the home key
    And ".fitem.popout[style*='width: 320px'][style*='height: 240px']" "css_element" should exist
    And I press the right key
    And I press the down key
    And ".fitem.popout[style*='width: 340px'][style*='height: 260px']" "css_element" should exist
