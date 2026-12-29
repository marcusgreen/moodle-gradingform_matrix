@gradingform @gradingform_matrix @javascript
Feature: View and download per-criterion grading results
  In order to keep records of how each criterion was marked
  As a teacher
  I need to see and download the level, points and remark for each criterion

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | marker1  | Marker    | 1        | marker1@example.com  |
      | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | format |
      | Course 1 | C1        | topics |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | marker1  | C1     | teacher        |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | name              | intro | course | idnumber | advancedgradingmethod_submissions |
      | assign   | Test assignment 1 | Test  | C1     | assign1  | matrix                            |

  Scenario: Open the results page from the grading form editor
    Given I log in as "teacher1"
    And I change window size to "large"
    And I am on "Course 1" course homepage with editing mode on
    And I go to "Test assignment 1" advanced grading definition page
    And I set the following fields to these values:
      | Name | Assignment 1 matrix |
    And I define the following matrix:
      | Criterion 1 | Level 11 | 0 | Level 12 | 1 |
      | Criterion 2 | Level 21 | 0 | Level 22 | 1 |
    And I press "Save grading form and make it ready"
    And I go to "Student 1" "Test assignment 1" activity advanced grading page
    And I grade by filling the matrix with:
      | Criterion 1 | 1 | Well done |
      | Criterion 2 | 0 |           |
    And I save the advanced grading form
    When I go to "Test assignment 1" advanced grading definition page
    And I click on "View results" "link"
    Then "Grading results" "heading" should exist
    And I should see "The current grade of everyone graded with this form"
    And the following should exist in the "reportbuilder-table" table:
      | First name | Criterion 1: level | Criterion 1: points | Criterion 1: remark | Criterion 2: level | Total points | Grade (% of maximum) |
      | Student 1  | Level 12           | 1                   | Well done           | Level 21           | 1            | 50                   |
    And "Download" "button" should appear before ".reportbuilder-table" "css_element"
    # Core's own download, below the table, would lose text from remarks.
    And "form[action*='reportbuilder/download.php']" "css_element" should not exist
    And I should not see "can't be matched to users"
    # Sorting reloads the table with AJAX.
    And I click on "Total points" "link" in the "reportbuilder-table" "table"
    And I should see "Well done" in the "reportbuilder-table" "table"
    # Non-editing teachers can't open the editing page, but the activity's menu has a link too.
    And I am on the "Test assignment 1" "assign activity" page logged in as "marker1"
    And I navigate to "Grading results" in current page administration
    And I should see "Well done" in the "reportbuilder-table" "table"
    And "Grading results" "text" should exist in the ".breadcrumb" "css_element"
    And "(//ol[contains(@class, 'breadcrumb')]//li[contains(., 'Grading results')])[2]" "xpath_element" should not exist
    And I am on the "Test assignment 1" "assign activity" page logged in as "student1"
    And I should not see "Grading results"
