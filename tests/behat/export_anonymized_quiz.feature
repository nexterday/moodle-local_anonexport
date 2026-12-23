@local @local_anonexport
Feature: Export an anonymized quiz backup for debugging
  In order to share a real quiz and its attempts with developers without leaking PII or exam content
  As a manager
  I need to configure and queue an anonymized quiz export from the quiz settings

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Secret    | Student  | student1@example.com |
      | manager1 | Manager   | One      | manager1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | manager1 | C1     | manager        |
    And the following "activities" exist:
      | activity | name        | course | idnumber |
      | quiz     | Secret Exam | C1     | quiz1    |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name          | questiontext              |
      | Test questions   | truefalse | Secret TF Q1  | Confidential question one |
    And quiz "Secret Exam" contains the following questions:

      | question     | page |
      | Secret TF Q1 | 1    |

  @javascript
  Scenario: Manager queues an anonymized quiz export and receives notification after cron
    Given I am on the "Secret Exam" "quiz activity" page logged in as "manager1"
    When I navigate to "Export anonymized backup (.mbz)" in current page administration
    Then I should see "Export Anonymized Quiz for Debugging"
    And I should see "Check the file before you share it"
    And the field "Mask question and answer text" matches value "1"
    When I set the field "Exclude specific question slot numbers from text masking" to "1"
    And I set the field "Exclude specific question slot numbers from scrambling" to "1"
    And I press "Start Background Anonymized Export"
    Then I should see "Your anonymized backup has been queued in the background"
    When I run all adhoc tasks
    And I click on "#nav-notification-popover-container" "css_element"
    Then I should see "Anonymized Quiz Backup Ready: Secret Exam"

  Scenario: Teachers do not see the export without the permission to back up user data
    When I am on the "Secret Exam" "quiz activity" page logged in as "teacher1"
    Then I should see "Secret Exam"
    And "Export anonymized backup (.mbz)" "link" should not exist
