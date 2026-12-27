@local @local_aiusageguard
Feature: The plugin is installed
  In order to know that AI Usage Guard is on my site
  As an administrator
  I need to see it in the plugins overview

  Scenario: The plugin is listed in the plugins overview
    Given I log in as "admin"
    When I navigate to "Plugins > Plugins overview" in site administration
    Then I should see "AI Usage Guard"
