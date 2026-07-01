@antivirus @antivirus_optimizemedia @javascript
Feature: Images uploaded by users are optimized automatically by antivirus_optimizemedia plugin

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1 | 0 |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |

  @_file_upload
  Scenario: Automatic image resizing via antivirus_optimizemedia
    Given I log in as "admin"
    And I navigate to "Plugins > Antivirus plugins > Manage antivirus plugins" in site administration
    And I click on "Enable" "link" in the "Optimize Media" "table_row"
    And I log out
    And I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on

    When I click on "Add an activity or resource" "button"
    And I click on "File" "link" in the "Add an activity or resource" "dialogue"
    And I set the following fields to these values:
      | Name | Test file |
    And I upload "lib/antivirus/optimizemedia/tests/fixtures/1000x4000.jpg" file to "Select files" filemanager
    And I press "Save and display"
    Then I inspect image ".resourceimg img" size to be 330 x 1320
