# Test plan

Tester: ________ Date: ________ Version: ________ Moodle: ________ Browser: ________

## Setup

- Moodle 4.5 or 5.3 with developer debugging, PHP 8.1 or later with `zip`, `dom`, `gd` and `zlib`.
- One course named "R & D", one teacher with editing rights, one student.
- Sample files: `tests/fixtures/practical.docx`, and those made by `tests/fixtures/samples.php` (one file per format, each with known
  barriers). In addition some files of your own.

## Automatic tests

```bash
vendor/bin/phpunit --testsuite local_docmender_testsuite
vendor/bin/phpunit --filter test_find_and_mend local/docmender/tests/local/document/document_test.php
php admin/tool/behat/cli/run.php --tags=@local_docmender
```

A pass ends with `OK` and no skipped tests. On Moodle 5.3, PHPUnit mentions annotations that Moodle 4.5 still needs.

## Smoke test

- [ ] TP-01 The teacher finds "Docmender" in the course menu, the student does not.
- [ ] TP-02 `practical.docx` shows the wrong language, two pictures without description and a table without column headings.
- [ ] TP-03 Answer everything, choose "Mend a copy", download it and open it in Word. It opens without a repair message.
- [ ] TP-04 Check the copy again. Only the left out heading level remains.

## Cases

### Word

- [ ] TP-10 In the mended copy, "Auswertung & Bericht" is in the navigation pane of Word and looks as before.
- [ ] TP-11 The English paragraph is read with an English voice, the rest with a German one.
- [ ] TP-12 Mark a picture as decoration. Word shows the tick "Mark as decorative" in its description pane.
- [ ] TP-13 A text with tracked changes and comments: all of them are still there in the copy.

### PowerPoint

- [ ] TP-20 Order of slides differs from the numbers in the file (move slides first): the numbers in the list match PowerPoint.
- [ ] TP-21 Give a title to a slide without one. The slide looks the same, the title is in the outline view.
- [ ] TP-22 The same logo on many slides is asked about once, and each copy has the description afterwards.
- [ ] TP-23 A table gets a header row. Look at the colours of the first row, they can change with the table style.

### OpenDocument, Excel, PDF

- [ ] TP-30 Mended odt, odp and ods files open in LibreOffice without a message.
- [ ] TP-31 A chart in Excel has its description in the pane for alternative text.
- [ ] TP-32 Title and language of a mended PDF are shown in the properties of a PDF reader. Form fields and comments are still there.
- [ ] TP-33 A scanned PDF is called a scan, and a PDF with text is not.

### Files of a course

- [ ] TP-34 Course with a file, a folder, a page with a linked PDF and an assignment with a template: all are listed. A submission of a
  learner is not, also for the manager.
- [ ] TP-35 Two activities with the same file: after one check both have a result.
- [ ] TP-36 Somebody replaces a file in the settings of the activity. The list says "Not checked yet", and the new result appears after
  the next run of the task.
- [ ] TP-37 A file opened by seven learners comes before one that nobody has opened. Fewer than five are shown as "fewer than 5".
- [ ] TP-38 A teacher who may not edit one activity does not see its file.

### Replacing a file in the course

- [ ] TP-60 Mend a file of the course and replace it. A learner opens it at the old link and gets the new version at once, also in a
  browser that had opened it before.
- [ ] TP-61 The button without the tick does nothing. The warning names the day until which the original is kept.
- [ ] TP-62 Bring the original back. Download it and compare it with your own copy: it is the same byte by byte.
- [ ] TP-63 Open the page with the warning, then upload another version in the settings of the activity in a second tab. Now replace:
  the upload of the second tab stays, and a message says why.
- [ ] TP-64 The same after replacing: upload another version, then try to bring the original back.
- [ ] TP-65 The same file in two courses: the other course is offered only if you teach there, and is not ticked beforehand.
- [ ] TP-66 An alias to the file in another folder: the page says how many places change as well.
- [ ] TP-67 PDF: both versions side by side. Word file without a document converter: the page says that the look was not compared.
- [ ] TP-68 Delete the activity. The original can still be downloaded, and "Bring the original back" is gone.
- [ ] TP-69 A learner opens the address of a stored original: refused.

### Many files at once

- [ ] TP-70 Choose twelve files of different kinds and make a plan. Open two of them in the course: nothing has changed yet.
- [ ] TP-71 Download all originals. The archive holds each file once, also those with the same name.
- [ ] TP-72 Trial with three files, look at them, then go on with the rest. Take the tick away from two files: they stay as they are.
- [ ] TP-73 Close the page during the work and come back after cron has run: all is done.
- [ ] TP-74 Stop the web server during the work for a minute. The page says that the server does not answer, and the work is complete later.
- [ ] TP-75 Click twice quickly on "Try it with the first 3 files": three files are replaced, none is reported as refused.
- [ ] TP-76 A colleague uploads another version of one planned file before "Replace all": that file is left alone and named.
- [ ] TP-77 Bring all originals back. Compare two of them byte by byte with the archive of TP-71.
- [ ] TP-78 A logo that is in twelve files is shown once. Describe it, make the plan: twelve files are in it.
- [ ] TP-79 Mark a picture as decoration. In OpenDocument files nothing is offered for it, because the format has no such mark.
- [ ] TP-80 A second teacher opens the address of the job: it does not exist for them.

### More kinds of files

- [ ] TP-81 Save a page of a website with its pictures, describe them and download the copy. It looks the same in the browser, and a
  comparison of both files shows only the new descriptions, the title and the language.
- [ ] TP-82 A web page in an old encoding (ISO 8859-1) with the title "Übung": title and text are still right after mending.
- [ ] TP-83 An electronic book with twelve chapters: the pictures are shown, the mended book opens in two different readers.
- [ ] TP-84 A protected book from a shop: it is called protected, nothing is changed.
- [ ] TP-85 A drawing from Inkscape with names for single shapes: it still asks for a description of the whole drawing.
- [ ] TP-86 A text file saved by an old editor with "Größe": the line is shown correctly, and after the conversion Moodle shows it right.
- [ ] TP-87 Put `Cells.mp4` into a folder: captions are missing. Add `Cells.en.vtt` beside it: the film is no longer listed for that.
- [ ] TP-88 Captions where one line ends before it begins: that line is named.
- [ ] TP-89 A film of two gigabytes: the check takes no longer than for a short one.
- [ ] TP-90 A ZIP archive with a good and a bad document and a program: only the bad document is named.
- [ ] TP-91 A file of Pages: the page says which format to export.
- [ ] TP-92 Save an error page as `script.docx` and upload it: the page says that the content does not fit the name.

### Requests of learners

- [ ] TP-100 As a learner, open a file, follow "Trouble reading this?" below it and send a request without a name. It says "Waiting".
- [ ] TP-101 As the teacher: one message, no name in it, none in the list, none in the log of the course. The file is on top of the list.
- [ ] TP-102 Three more learners ask for the same file: no further message, the number in the list grows.
- [ ] TP-103 Mend and replace the file: the request is closed and each learner gets a message. Bring the original back: it is open again.
- [ ] TP-104 Upload another file in the settings of the activity instead. After the next run of the check task the request is closed too.
- [ ] TP-105 Write an answer with `<b>` and "p<0.05": the learner sees exactly these letters, on the page and in the message.
- [ ] TP-106 Separate groups, a teacher without "Access all groups": the name of a learner from another group is not shown.
- [ ] TP-107 Hide the activity: a learner cannot choose its files any more, also not by changing the number in the form.
- [ ] TP-108 Ask for ten files, then for another one: the page says that an answer has to come first.
- [ ] TP-109 A guest and a teacher do not find the page in the menu. Its address is refused.
- [ ] TP-110 Upload a file with barriers to a folder: the note names it. Save the folder again without changes: no second note.

### Languages

Write two or three sentences about the same subject in each language, in the program itself and not copied from a web page.

- [ ] TP-120 A Word text in Arabic that was written on an English computer: Arabic is proposed. After mending, the screen reader uses an
  Arabic voice, and the spelling check of Word is set to Arabic.
- [ ] TP-121 The same with Chinese, once simplified and once traditional. The list offers both, and the right one is chosen.
- [ ] TP-122 A German text with a long quotation in French: German is proposed, and the quotation keeps its mark as French.
- [ ] TP-123 A Japanese presentation with the title 細胞: two signs are a full title and are not reported.
- [ ] TP-124 Links with the text 点击这里, اضغط هنا and здесь in a Word text: all three are reported.
- [ ] TP-125 A Russian text file from an old computer (Windows-1251): the line shown is readable, and so is the converted file.
- [ ] TP-126 Chinese captions in GB18030: Moodle shows signs without meaning before the conversion, and the right text after it.
- [ ] TP-127 A web page in Hebrew without `dir="rtl"`: the missing direction is reported. With it, nothing is.
- [ ] TP-128 File names and titles in Arabic stand at the right place on every page, with an English and with an Arabic menu.
- [ ] TP-129 A text in a language that is not on the list, for example Maltese: no language is proposed, and none is called wrong.

### Overview of a faculty

The figures come from two tasks. Run "Check files for barriers" and then "Count files for the overview".

- [ ] TP-140 As a manager of the whole site: "Reports > Accessibility of files" shows the same number of files as the pages of the courses.
- [ ] TP-141 As a manager of one category: the overview is in the menu of this category. It counts the categories below it and no others;
  another number in the address is refused.
- [ ] TP-142 A teacher opens the address of the overview: refused.
- [ ] TP-143 A person with the right for the overview, but without "View hidden courses": a hidden course is neither listed nor counted.
- [ ] TP-144 Mend and replace ten files and run both tasks: the share rises, and the course shows fewer barriers.
- [ ] TP-145 Order by the smallest share, search for a part of a name with "&", go to the second page: order and search stay.
- [ ] TP-146 Download as CSV and as Excel with a course named "=1+1" and one named "علم اللغة": both are names, not a result or question marks.
- [ ] TP-147 Goal 90%, then "No goal": the line in the chart and the sentence appear and disappear.
- [ ] TP-148 Switch the reminder on and run its task: a teacher with three courses gets one message. Courses that are over, hidden or
  not yet started are not in it. The teacher switches it off in the message preferences and gets none any more.
- [ ] TP-149 Delete a course: its figures are gone from all weeks.
- [ ] TP-150 Overview with 2,000 courses and a year of figures: the page opens within three seconds.

### Listening and files that belong together

- [ ] TP-160 Open `practical.docx`, "Listen like a screen reader", "Read aloud": the voice follows the marked line. German words sound
  English, because the file says so. Choose "The language of the text: German" and listen again.
- [ ] TP-161 "Stop", another speed, another voice, the back button while it reads: the voice ends at once each time.
- [ ] TP-162 Mend the file and choose "Listen to the mended copy": the descriptions are read, and the red marks are gone.
- [ ] TP-163 A presentation: each slide is announced with number and title, and the title is not read a second time.
- [ ] TP-164 An Arabic and a Chinese document: the right voice, or a note that this device has none.
- [ ] TP-165 A browser without voices: the list stays readable, and a note says why nothing is heard.
- [ ] TP-166 A PDF without tags named "Lecture 3_final.pdf" and "Lecture 3 v2.docx" in another course of the same teacher: the Word
  file is named with its course. A teacher without rights in that course does not see it.
- [ ] TP-167 Upload "Lab rules (1).docx" with other content after "Lab rules.docx": the older file shows the note, the newer does not.
- [ ] TP-168 Change the number of the file in the address of the listening page to one of another course: "no longer there".

### Backup, restore, deletion

- [ ] TP-170 Describe two pictures, one of them as decoration. Back up the course and restore it as a new one: "Describe pictures" does not
  ask for them again.
- [ ] TP-171 Restore the same backup on another site without user data: the descriptions are there, without a name.
- [ ] TP-172 Replace a file, then duplicate the activity: the copy has the mended file. Bringing the original back changes only the first one.
- [ ] TP-173 Delete an activity with a replaced file, and restore it from the recycle bin: no error on the history page.
- [ ] TP-174 Export and delete the data of a teacher and of a learner who asked for a file: request and name are gone, the mended
  files stay.
- [ ] TP-175 Uninstall the plugin: no tables, files, settings or tasks are left, and the mended files still open.

### Refusals

- [ ] TP-40 A file with a password, an old `doc` file, a renamed picture and a damaged file: each gets a reason and the next step.
- [ ] TP-41 A signed document shows its findings, but no button to mend it.
- [ ] TP-42 "Mend a copy" without any answer: a note says that nothing was changed.
- [ ] TP-43 Copy the address with the number of the file and open it as another teacher: "This file is no longer there".
- [ ] TP-46 Put the number of a file from another course into the address. The same message appears.
- [ ] TP-44 Open the address of the page as a student: access is refused.
- [ ] TP-45 Open the check in two tabs and mend in both. Two copies, no error.

### Access and strange files

- [ ] TP-180 Suspend the enrolment of a teacher in course B. In course A, the teacher mends a file that is also in B: the copy in B is
  neither named nor replaced. A plan for many files that was made before refuses the files of B.
- [ ] TP-181 Ask for a file without a name, then read the live log as a manager: nothing tells who asked.
- [ ] TP-182 Unenrol a learner with an open request: the request is gone.
- [ ] TP-183 `vendor/bin/phpunit --filter hostile_test`: files built to keep the server busy are refused within seconds.
- [ ] TP-184 Open course B of TP-180 for guests without a password. The suspended teacher can look at the course, but still not mend
  its files.
- [ ] TP-185 Two learners ask, one with and one without a name, and get an answer. The log of the site names the course only in the line
  for the learner with the name.
- [ ] TP-186 Put photos and a presentation with 200 slides into one course and run the check task: no photo is called too large.
- [ ] TP-187 A teacher who sees only the own groups is also in a group for messages: its members are not counted.

### Surroundings

- [ ] TP-50 Width of a phone (390 pixels), dark mode, right-to-left language, keyboard only, screen reader. In Moodle 5.3 each person
  chooses dark mode in the user menu, the setting of the browser is not enough.
- [ ] TP-52 After replacing a file, the list shows at once what is left, not "Not checked yet".
- [ ] TP-51 A text of 300 pages and a presentation with 200 pictures: the page answers within half a minute.

## Measured figures

| What | Result | Version, date |
| --- | --- | --- |
| Presentation, 203 slides, 202 pictures, 28 MB | check below 1 second, 606 findings before and 5 after | 0.9.0, 2027-01-01, same computer, PHP 8.3 |
| Plan for 180 files of one course | 0.6 seconds, replaced in about 2 seconds | 0.9.0, 2027-01-01, same computer |
| Word text with 266,000 words | 3.3 seconds | 0.1.0, 2027-01-01, Apple laptop, PHP 8.4 |
| Word text with 499,000 words | 6.8 seconds, 279 MB | 0.1.0, 2027-01-01, same computer |

## Tracing a fault

Turn on developer debugging and repeat the check. The reason of a refusal is in `unreadable_exception`, its message names the part of
the file. A docx, pptx, xlsx or odt file can be unpacked with any ZIP program to look at that part. A report needs the versions of
Moodle, PHP and the program that wrote the file, and if possible a small file that shows the fault, without personal data.
