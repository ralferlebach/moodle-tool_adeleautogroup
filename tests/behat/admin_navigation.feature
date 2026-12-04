@tool @tool_adeleautogroup @javascript
Feature: The tool in Moodle's navigation without debugging messages (#7)
  In order to use Moodle with the tool installed
  As a teacher, a learner or a manager without site configuration
  I need the dashboard and the course navigation to work without "parent does not exist!", and the
  overview of configured courses where my capability allows it

  # Behat sites run with developer debugging: a debugging() message on any page fails the step
  # (Moodle's exception and debugging check after every step). The explicit checks below say the same.

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | editor   | Erika     | Editor   |
      | learner  | Lena      | Lernt    |
      | manager  | Max       | Manager  |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | editor  | C1     | editingteacher |
      | learner | C1     | student        |
    And the following "role assigns" exist:
      | user    | role    | contextlevel | reference |
      | manager | manager | System       |           |

  Scenario: A teacher without site configuration navigates dashboard and course without debugging messages
    Given I log in as "editor"
    When I visit "/my/"
    Then "[data-rel='debugging']" "css_element" should not exist
    When I am on "Course 1" course homepage
    Then "[data-rel='debugging']" "css_element" should not exist
    # The teacher's course function of the tool is unchanged.
    When I am on the "C1" "tool_adeleautogroup > Course" page
    Then I should see "Not active. Nothing is changed automatically."
    And "[data-rel='debugging']" "css_element" should not exist

  Scenario: A learner navigates dashboard and course without debugging messages
    Given I log in as "learner"
    When I visit "/my/"
    Then "[data-rel='debugging']" "css_element" should not exist
    When I am on "Course 1" course homepage
    Then "[data-rel='debugging']" "css_element" should not exist

  Scenario: A manager without site configuration reaches the overview through the site administration
    Given I log in as "manager"
    When I visit "/my/"
    Then "[data-rel='debugging']" "css_element" should not exist
    When I navigate to "Reports > ADELE AutoGroup overview" in site administration
    Then I should see "Courses that have a configuration for automatic groups. Counts only." in the "#region-main" "css_element"
    And I should see "No course uses automatic groups yet." in the "#region-main" "css_element"
    And "[data-rel='debugging']" "css_element" should not exist
