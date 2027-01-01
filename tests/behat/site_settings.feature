@gradingform @gradingform_matrix
Feature: Change the settings of the Matrix grading method
  In order to decide how Matrix works on my site
  As an administrator
  I need to find and change its settings in Site administration

  Scenario: An administrator changes a setting in Site administration
    Given I log in as "admin"
    When I navigate to "Grades > Grading methods > Rubric (Matrix)" in site administration
    And I set the field "Enable the AI assistant" to "1"
    And I press "Save changes"
    Then I should see "Changes saved"
    And I navigate to "Grades > Grading methods > Rubric (Matrix)" in site administration
    And the field "Enable the AI assistant" matches value "1"
