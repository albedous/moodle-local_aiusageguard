@local @local_aiusageguard
Feature: Pausing AI when the site limit is reached
  In order to keep the use of AI within what my site can afford
  As an administrator
  I need AI to be paused at the site limit, to see that it is, and to resume it

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
      | manager1 | Max       | Manager  |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following config values are set as admin:
      | name      | value | plugin              |
      | enabled   | 1     | aiplacement_editor  |
      | sitelimit | 5     | local_aiusageguard  |
    And the following "local_aiusageguard > requests" exist:
      | user     | course | count |
      | student1 | C1     | 5     |

  @javascript @accessibility
  Scenario: The report says that AI is paused, and "Resume now" ends the pause
    Given the following config values are set as admin:
      | name  | value | plugin             |
      | pause | 1     | local_aiusageguard |
    And I run the scheduled task "\local_aiusageguard\task\check_limits"
    When I am on the "local_aiusageguard > Report" page logged in as "admin"
    Then I should see "AI is paused."
    And "Resume now" "button" should exist
    And the page should meet accessibility standards with "wcag22aa" extra tests
    When I press "Resume now"
    Then I should see "The AI placements are on again."
    And I should not see "AI is paused."
    And "Resume now" "button" should not exist
    # The next run does not pause again in the same month.
    And I run the scheduled task "\local_aiusageguard\task\check_limits"
    And I am on the "local_aiusageguard > Report" page
    And I should not see "AI is paused."

  Scenario: Someone who may not change the site's settings sees the notice without the button
    Given the following config values are set as admin:
      | name  | value | plugin             |
      | pause | 1     | local_aiusageguard |
    And I run the scheduled task "\local_aiusageguard\task\check_limits"
    When I am on the "local_aiusageguard > Report" page logged in as "manager1"
    Then I should see "AI is paused."
    And "Resume now" "button" should not exist

  @javascript
  Scenario: Turning the setting off ends the pause
    Given I log in as "admin"
    When I navigate to "AI > AI Usage Guard" in site administration
    Then the field "Pause AI when the site limit is reached" matches value "0"
    And the field "Send course alerts to people in the course" matches value "0"
    And I should see "The check runs once an hour"
    And I set the field "Pause AI when the site limit is reached" to "1"
    And I press "Save changes"
    And I run the scheduled task "\local_aiusageguard\task\check_limits"
    And I am on the "local_aiusageguard > Report" page
    And I should see "AI is paused."
    And I navigate to "AI > AI Usage Guard" in site administration
    And I set the field "Pause AI when the site limit is reached" to "0"
    And I press "Save changes"
    And the field "Pause AI when the site limit is reached" matches value "0"
    And I am on the "local_aiusageguard > Report" page
    And I should not see "AI is paused."

  Scenario: Nothing is paused after installation
    Given I run the scheduled task "\local_aiusageguard\task\check_limits"
    When I am on the "local_aiusageguard > Report" page logged in as "admin"
    Then I should see "Limit reached"
    And I should not see "AI is paused."
