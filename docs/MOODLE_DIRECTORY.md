# Listing for the Moodle Marketplace

## Name

Docmender: accessibility checker that mends documents

## Short summary

Finds and repairs accessibility problems in Word, PowerPoint, Excel, OpenDocument, PDF and EPUB files of a course: alternative text, headings, slide titles, language, table headers. For Moodle 4.5 to 5.3.

## Description

`Local plugin [local/docmender]`

A student with a screen reader opens your slides and hears "graphic, graphic, slide seven". Docmender finds such files in a course, asks you what only a person can answer, and repairs them. Teachers open it from the course menu. It works alone and needs no other plugin or outside service. This is a beta.

**Highlights**

- **All files at a glance**: the documents of a course with their barriers, and those that matter to most learners on top
- **Real repairs**: descriptions of pictures, titles, headings, table headers and the language are written into the file
- **Describe once**: the same diagram in twelve files is asked about one time
- **Listen like a screen reader**: hear a document the way a blind student gets it, before and after
- **Safe replacing**: you see each change first, links stay the same, and the original comes back with one click
- **Mass work**: plan many files, try it with three, then do the rest or take it all back
- **Requests of learners**: they ask for a better version, with or without their name, and get a message when it is there
- **Many languages**: recognises about 50, among them German, French, Arabic and Chinese, so that the right voice reads the text

*Limits: A PDF without tags has to be exported again from its original. Contrast is not checked, scans are not turned into text, and captions are not written. Mended files have not yet been tried in Word, PowerPoint and Acrobat themselves. No check can promise that a file suits everybody.*

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. One slide about the plant cell, seen and heard. Before mending, a blind student hears: Slide 7, Graphic. After mending: Slide 7, The plant cell, and a description of the drawing.
2. List of all files of a course. Lecture 3 was opened by 38 learners and asked for three times, so it is on top. Each file shows its barriers.
3. A presentation with two slides without a title and a drawing without a description. The teacher has typed: Plant cell with a thick wall, nucleus and large vacuole.
4. Listen like a screen reader. The presentation as a list of spoken lines. Lines such as "Picture, no description" have a red mark.
5. Describe pictures. Each picture of the course once, with the files it is in and a field for what it shows.
6. Requests of learners for one file. Two of them have not given their name. The teacher can mend the file or answer all at once.
7. The mended presentation. Findings before: 6, now: 0. Below are the list of changes, the receipt, and the warning to keep an own copy.

## Tags

accessibility, accessible documents, alt text, screen reader, WCAG, PDF, Word, PowerPoint

## Links

- Source code: https://github.com/Fliega/moodle-local_docmender
- Documentation: https://github.com/Fliega/moodle-local_docmender#readme
- Issue tracker: https://github.com/Fliega/moodle-local_docmender/issues
