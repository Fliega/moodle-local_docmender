@local @local_docmender @javascript @accessibility @_file_upload
Feature: Mend a file
  In order to give everybody a file they can use
  As a teacher
  I need to check a file, answer some questions and get a mended copy

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tina      | Teacher  |
      | student1 | Sam       | Student  |
    And the following "courses" exist:
      | fullname | shortname |
      | R & D    | RD        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | RD     | editingteacher |
      | student1 | RD     | student        |

  Scenario: A teacher mends a Word file
    Given I log in as "teacher1"
    And I am on "R & D" course homepage
    And I navigate to "Docmender" in current page administration
    And I follow "Check a file from my computer"
    When I upload "local/docmender/tests/fixtures/practical.docx" file to "File" filemanager
    And I press "Check the file"
    Then I should see "Picture without description"
    And I should see "Auswertung & Bericht"
    And the field "Title of the document" matches value "Praktikum Zellbiologie"
    And the field "Language of the text" matches value "German"
    And I set the field "What does the picture show?" to "Red square"
    And I press "Mend a copy"
    And I should see "practical (mended).docx"
    And I should see "Your original file was not changed."
    And I should see "A heading level is left out"
    And I should not see "Picture without description"

  Scenario: A teacher sees the files of the course
    Given the following "activities" exist:
      | activity | course | name      | defaultfilename                                | uploaded |
      | resource | RD     | Lab rules | local/docmender/tests/fixtures/practical.docx  | 1        |
    And I log in as "teacher1"
    And I am on "R & D" course homepage
    And I navigate to "Docmender" in current page administration
    And I should see "Not checked yet: 1"
    When I press "Check now"
    Then I should see "Files: 1. With barriers: 1."
    And I should see "Start with these"
    And the page should meet accessibility standards
    And I set the field "Show" to "Cannot be read"
    And I press "Apply"
    And I should see "No file fits these choices."
    And I set the field "Show" to "With barriers"
    And I press "Apply"
    And I click on "practical.docx" "link" in the ".dcm-files" "css_element"
    And I should see "Picture without description"

  Scenario: A student does not see the page
    Given I log in as "student1"
    When I am on "R & D" course homepage
    Then I should not see "Docmender"
