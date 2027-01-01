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
    And I should see "The file you started with was not changed."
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

  Scenario: A teacher replaces a file in the course and brings the original back
    Given the following "activities" exist:
      | activity | course | name      | defaultfilename                                | uploaded |
      | resource | RD     | Lab rules | local/docmender/tests/fixtures/practical.docx  | 1        |
    And I log in as "teacher1"
    And I am on "R & D" course homepage
    And I navigate to "Docmender" in current page administration
    And I press "Check now"
    And I click on "practical.docx" "link" in the ".dcm-files" "css_element"
    And I press "Mend a copy"
    And I should see "Keep your own copy of the original before you replace it."
    And I should see "Title: Praktikum Zellbiologie"
    And the page should meet accessibility standards
    When I set the field "I have my own copy of the original and have looked at the mended file." to "1"
    And I press "Replace the file in the course"
    Then I should see "Files replaced: 1."
    And I should see "The mended file is in use."
    And the page should meet accessibility standards
    And I press "Bring the original back"
    And I should see "is back in the course."
    And I should see "The original is back in use."
    And I should not see "Bring the original back" in the ".dcm-history" "css_element"

  Scenario: A teacher mends several files at once and takes everything back
    Given the following "activities" exist:
      | activity | course | name     | defaultfilename                               | uploaded |
      | resource | RD     | Course 1 | local/docmender/tests/fixtures/practical.docx | 1        |
      | resource | RD     | Course 2 | local/docmender/tests/fixtures/practical.docx | 1        |
    And I log in as "teacher1"
    And I am on "R & D" course homepage
    And I navigate to "Docmender" in current page administration
    And I press "Check now"
    And I follow "Describe pictures (1)"
    And the page should meet accessibility standards
    And I set the field "What does the picture show?" to "Cells under the microscope"
    And I press "Save descriptions"
    And I should see "Descriptions saved: 1."
    And I should see "Files that can take your descriptions: 2"
    When I press "Make a plan to put them into the files"
    Then I should see "The plan is ready."
    And I should see "Description of a picture: Cells under the microscope"
    And the page should meet accessibility standards
    And I set the field "I have my own copies of the originals and have read the plan." to "1"
    And I press "Replace all chosen files"
    And I should see "All is done."
    And I should see "Replaced files: 2"
    And the page should meet accessibility standards
    And I press "Bring all these originals back"
    And I should see "The originals are back in the course."
    And I should see "Originals brought back: 2"

  Scenario: A student asks for a better version and a teacher answers
    Given the following "activities" exist:
      | activity | course | name     | defaultfilename                               | uploaded |
      | resource | RD     | Course 1 | local/docmender/tests/fixtures/practical.docx | 1        |
    And I log in as "student1"
    And I am on "R & D" course homepage
    And I navigate to "Ask for a better version of a file" in current page administration
    And the page should meet accessibility standards
    And I set the following fields to these values:
      | What is the trouble?                           | Pictures or diagrams are not described |
      | Anything that helps your teachers (optional)   | Drawing with p<0.05                    |
    And I press "Send"
    And I should see "Your request was sent."
    And I should see "Waiting for your teachers."
    And the page should meet accessibility standards
    When I log in as "teacher1"
    And I am on "R & D" course homepage
    And I navigate to "Docmender" in current page administration
    And I follow "Requests of learners (1)"
    Then I should see "Drawing with p<0.05"
    And I should see "A learner,"
    And I should not see "Sam Student"
    And the page should meet accessibility standards
    And I set the field "Answer to all who asked for this file" to "A new version comes on Monday."
    And I press "Answer and close"
    And I should see "Answer sent. Learners: 1."
    And I should see "There are no open requests."
    And I log in as "student1"
    And I am on "R & D" course homepage
    And I navigate to "Ask for a better version of a file" in current page administration
    And I should see "A new version comes on Monday."

  Scenario: A teacher gets a note after uploading a file with barriers
    Given I log in as "teacher1"
    And I am on "R & D" course homepage with editing mode on
    And I add a resource activity to course "R & D" section "1"
    And I set the field "Name" to "Lab rules"
    And I upload "local/docmender/tests/fixtures/practical.docx" file to "Select files" filemanager
    When I press "Save and return to course"
    Then I should see "Some learners cannot use this file as it is: practical.docx."

  Scenario: A teacher hears what a screen reader says for a file
    Given the following "activities" exist:
      | activity | course | name      | defaultfilename                                | uploaded |
      | resource | RD     | Lab rules | local/docmender/tests/fixtures/practical.docx  | 1        |
    And I log in as "teacher1"
    And I am on "R & D" course homepage
    And I navigate to "Docmender" in current page administration
    And I press "Check now"
    And I click on "practical.docx" "link" in the ".dcm-files" "css_element"
    When I follow "Listen like a screen reader"
    Then I should see "Heading level 1:" in the ".dcm-lines" "css_element"
    And I should see "Praktikum Zellbiologie" in the ".dcm-lines" "css_element"
    And I should see "Picture, no description" in the ".dcm-line-problem" "css_element"
    And I set the field "Voice" to "The language of the text: German"
    And "Read aloud" "button" should be visible
    And the page should meet accessibility standards
    And I follow "Back to the findings"
    And I should see "Picture without description"

  Scenario: A student does not see the page
    Given I log in as "student1"
    When I am on "R & D" course homepage
    Then I should not see "Docmender"

  Scenario: A manager sees the state of all courses and sets a goal
    Given the following "activities" exist:
      | activity | course | name      | defaultfilename                                | uploaded |
      | resource | RD     | Lab rules | local/docmender/tests/fixtures/practical.docx  | 1        |
    And I log in as "admin"
    And I navigate to "Plugins > Local plugins > Docmender" in site administration
    And I set the field "Goal" to "90%"
    And I press "Save changes"
    And I navigate to "Reports > Accessibility of files" in site administration
    And I should see "There are no figures yet."
    And I run the scheduled task "\local_docmender\task\check_files"
    And I run the scheduled task "\local_docmender\task\count_files"
    When I reload the page
    Then I should see "Courses that have reached the goal of 90%: 0 of"
    And I should see "R & D"
    And I should see "Picture without description"
    And the page should meet accessibility standards
    And I set the field "Name of the course" to "nothing like this"
    And I press "Apply"
    And I should see "No course fits."
