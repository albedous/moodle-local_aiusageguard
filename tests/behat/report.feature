@local @local_aiusageguard
Feature: The monthly AI usage report
  In order to keep the use of AI within what my site can afford
  As an administrator
  I need to set monthly limits and see this month's requests against them

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
      | Course 2 | C2        |
    And the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
      | student2 | Tess      | Student  |
      | manager1 | Max       | Manager  |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |

  @javascript @accessibility
  Scenario: Set the limits and see them in the report
    Given the following "local_aiusageguard > requests" exist:
      | user     | course | success | count |
      | student1 | C1     | 1       | 8     |
      | student2 | C2     | 1       | 3     |
      | student2 |        | 1       | 1     |
      | student1 | C1     | 0       | 2     |
    And I log in as "admin"
    When I navigate to "AI > AI Usage Guard" in site administration
    And I set the following fields to these values:
      | Monthly limit for the site    | 15 |
      | Monthly limit for each course | 10 |
    And I press "Save changes"
    And I am on the "local_aiusageguard > Report" page
    Then I should see "12" in the "Successful requests" "local_aiusageguard > Figure"
    And I should see "15" in the "Monthly limit for the site" "local_aiusageguard > Figure"
    And I should see "80%" in the "Percentage used" "local_aiusageguard > Figure"
    And I should see "Close to the limit" in the "Percentage used" "local_aiusageguard > Figure"
    And I should see "2" in the "Failed attempts" "local_aiusageguard > Figure"
    And the following should exist in the "local_aiusageguard-table" table:
      | Course                      | Requests | Limit    | Percentage used | State              |
      | Course 1                    | 8        | 10       | 80%             | Close to the limit |
      | Course 2                    | 3        | 10       | 30%             | Within the limit   |
      | Outside a course or deleted | 1        | No limit |                 |                    |
    And "Course 1" "table_row" should appear before "Course 2" "table_row"
    And the page should meet accessibility standards with "wcag22aa" extra tests
    And I click on "Users" "link" in the ".local_aiusageguard-report" "css_element"
    And the following should exist in the "local_aiusageguard-table" table:
      | Name         | Requests |
      | Sam Student  | 8        |
      | Tess Student | 4        |
    And "Sam Student" "table_row" should appear before "Tess Student" "table_row"
    And the page should meet accessibility standards with "wcag22aa" extra tests

  Scenario: Without limits the report shows no percentage
    Given the following "local_aiusageguard > requests" exist:
      | user     | course | count |
      | student1 | C1     | 2     |
    When I am on the "local_aiusageguard > Report" page logged in as "admin"
    Then I should see "2" in the "Successful requests" "local_aiusageguard > Figure"
    And I should see "No limit" in the "Monthly limit for the site" "local_aiusageguard > Figure"
    And I should see "No limit is set for courses."
    And I should not see "Percentage used"
    And I should not see "Within the limit"

  Scenario: A limit must be a whole number
    Given I log in as "admin"
    When I navigate to "AI > AI Usage Guard" in site administration
    And I set the field "Monthly limit for the site" to "-5"
    And I press "Save changes"
    Then I should see "Some settings were not changed due to an error."
    And I set the field "Monthly limit for the site" to "2.5"
    And I press "Save changes"
    And I should see "Some settings were not changed due to an error."
    And I set the field "Monthly limit for the site" to "25"
    And I press "Save changes"
    And I should see "Changes saved"

  @javascript
  Scenario: Change the month
    Given the following "local_aiusageguard > requests" exist:
      | user     | course | timecreated                 | count |
      | student1 | C1     |                             | 2     |
      | student2 | C2     | ##first day of last month## | 5     |
    And I am on the "local_aiusageguard > Report" page logged in as "admin"
    And I should see "2" in the "Successful requests" "local_aiusageguard > Figure"
    And I should see "Course 1" in the "local_aiusageguard-table" "table"
    And I should not see "Course 2" in the "local_aiusageguard-table" "table"
    When I set the field "Month" to "##first day of last month##%B %Y##"
    Then I should see "5" in the "Successful requests" "local_aiusageguard > Figure"
    And I should see "Course 2" in the "local_aiusageguard-table" "table"
    And I should not see "Course 1" in the "local_aiusageguard-table" "table"

  Scenario: A month without requests says so
    When I am on the "local_aiusageguard > Report" page logged in as "admin"
    Then I should see "No AI requests were made in"
    And I should not see "Successful requests"

  Scenario: A manager sees the report
    When I am on the "local_aiusageguard > Report" page logged in as "manager1"
    Then I should see "Monthly AI usage"
    And I should see "No AI requests were made in"

  Scenario: A user without the capability is refused
    When I log in as "student1"
    Then I should be refused the monthly AI usage report
