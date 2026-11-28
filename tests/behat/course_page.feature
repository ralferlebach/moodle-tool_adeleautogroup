@tool @tool_adeleautogroup
Feature: Opting a course in to automatic ADELE groups
  In order to put ADELE learners into groups without surprises
  As a teacher
  I need to see the state of my course and activate the automation only after a preview

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | editor   | Erika     | Editor   |
      | assist   | Anton     | Assist   |
    And the following "course enrolments" exist:
      | user   | course | role           |
      | editor | C1     | editingteacher |
      | assist | C1     | teacher        |

  Scenario: The course page starts inactive and is activated from the preview
    Given I log in as "editor"
    When I am on the "C1" "tool_adeleautogroup > Course" page
    Then I should see "Not active. Nothing is changed automatically."
    And I should see "No rules yet."
    When I press "Activate…"
    Then I should see "What a run would do now. Nothing has been changed."
    And I should see "A run would change no membership."
    When I press "Continue"
    Then I should see "The automation is active. The first run has been queued."
    And I should see "Active since"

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
