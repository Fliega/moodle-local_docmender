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

### Refusals

- [ ] TP-40 A file with a password, an old `doc` file, a renamed picture and a damaged file: each gets a reason and the next step.
- [ ] TP-41 A signed document shows its findings, but no button to mend it.
- [ ] TP-42 "Mend a copy" without any answer: a note says that nothing was changed.
- [ ] TP-43 Copy the address with the number of the file and open it as another teacher: "This file is no longer there".
- [ ] TP-46 Put the number of a file from another course into the address. The same message appears.
- [ ] TP-44 Open the address of the page as a student: access is refused.
- [ ] TP-45 Open the check in two tabs and mend in both. Two copies, no error.

### Surroundings

- [ ] TP-50 Width of a phone (390 pixels), dark mode, right-to-left language, keyboard only, screen reader.
- [ ] TP-51 A text of 300 pages and a presentation with 200 pictures: the page answers within half a minute.

## Measured figures

| What | Result | Version, date |
| --- | --- | --- |
| Word text with 266,000 words | 3.3 seconds | 0.1.0, 2027-01-01, Apple laptop, PHP 8.4 |
| Word text with 499,000 words | 6.8 seconds, 279 MB | 0.1.0, 2027-01-01, same computer |

## Tracing a fault

Turn on developer debugging and repeat the check. The reason of a refusal is in `unreadable_exception`, its message names the part of
the file. A docx, pptx, xlsx or odt file can be unpacked with any ZIP program to look at that part. A report needs the versions of
Moodle, PHP and the program that wrote the file, and if possible a small file that shows the fault, without personal data.
