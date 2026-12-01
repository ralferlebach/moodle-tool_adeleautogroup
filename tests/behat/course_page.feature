@tool @tool_adeleautogroup
Feature: Opting a course in to automatic ADELE groups
  In order to put ADELE learners into groups without surprises
  As a teacher
  I need to see the state of my course and activate the automation only after a preview of a valid rule

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
      | Host 1   | H1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | editor   | Erika     | Editor   |
      | assist   | Anton     | Assist   |
      | learner  | Lena      | Lernt    |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | editor  | C1     | editingteacher |
      | assist  | C1     | teacher        |
      | learner | H1     | student        |

  Scenario: Without a rule the preview offers no activation and the course stays inactive
    Given I log in as "editor"
    When I am on the "C1" "tool_adeleautogroup > Course" page
    Then I should see "Not active. Nothing is changed automatically."
    And I should see "No rules yet."
    When I press "Activate…"
    Then I should see "What a run would do now. Nothing has been changed."
    And I should see "The automation can only be activated with at least one enabled rule."
    And "Continue" "button" should not exist
    When I press "Back"
    Then I should see "Not active. Nothing is changed automatically."

  Scenario: With a learning path and a valid rule the course is activated from the preview
    Given the ADELE learning path "Lernpfad Behat" has the node course "C1" and is embedded in "H1"
    And "learner" takes part in the ADELE learning path "Lernpfad Behat"
    And I log in as "editor"
    When I am on the "C1" "tool_adeleautogroup > Course" page
    And I press "Add rule"
    And I set the field "Mode" to "One group per learning path"
    And I press "Save changes"
    Then I should see "Not active. Nothing is changed automatically."
    When I press "Activate…"
    Then I should see "What a run would do now. Nothing has been changed."
    And I should see "Lernpfad Behat"
    When I press "Continue"
    Then I should see "The automation is active. The first run has been queued."
    And I should see "Active since"
    When I run all adhoc tasks
    And I am on the "C1" "tool_adeleautogroup > Course" page
    Then the following should exist in the "adeleautogroup-runs" table:
      | Started by | Added | Errors |
      | activation | 1     | 0      |
    And I am on the "C1" "groups" page
    And I should see "Lernpfad Behat"

  Scenario: The preview alone changes nothing
    Given I log in as "editor"
    When I am on the "C1" "tool_adeleautogroup > Preview" page
    And I press "Back"
    Then I should see "Not active. Nothing is changed automatically."

  Scenario: Only who may manage the course finds the page in the course navigation
    Given I log in as "editor"
    When I am on "Course 1" course homepage
    Then I should see "ADELE – automatic groups"
    And I log out
    And I log in as "assist"
    When I am on "Course 1" course homepage
    Then I should not see "ADELE – automatic groups"
