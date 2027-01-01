# Changelog

All notable changes to this plugin are listed here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [0.9.0] - 2027-01-01

First public beta.

### Added

- List of all documents in a course with their barriers. Files with the worst barriers that most learners open come first.
- Scheduled task that checks new and changed files. The same content is checked once for the whole site.
- Replacing a file in the course by its mended version: list of all changes, pages side by side for PDF files and wherever a
  document converter of Moodle is set up, a warning to keep an own copy, and a confirmation. Links stay the same.
- The same file in other activities and courses can be replaced in the same step.
- The original is stored before anything else happens and can be brought back with one click. Nothing happens when somebody has
  changed the file in the meantime. A task deletes originals after one year.
- Mass work: a plan for many files that changes nothing, a trial with three files, then all others, and one button to take
  everything back. All originals can be downloaded as one archive first. The work goes on when the page is closed.
- A page that shows each picture without description once for all files of a course. The description then goes into all of them.
- Learners can ask for a better version of a file, from the menu of the course or from a link below the file. They say what the
  trouble is and decide whether teachers see their name. Teachers see these files first, answer all learners at once, and a
  replaced file closes its requests by itself. Learners get a message each time.
- A note right after an upload when a new file has barriers.
- More kinds of files: web pages, electronic books (EPUB), drawings (SVG), plain text, Markdown and CSV are checked and mended.
  Captions are checked for wrong times and letters, films and sounds for missing captions, and ZIP archives for documents with
  barriers inside. Files of Pages, Numbers and Keynote get the advice which format to export.
- A film counts as captioned when a caption file with the same name lies beside it.
- A file that does not contain what its name says, such as a saved error page called "script.docx", is reported.
- Overview for a category or the whole site: share of files without barriers over half a year, a goal, what is found most often,
  and the courses that need help first, with a download as Excel, CSV and other formats. It holds no figures about people.
- Monthly reminder for teachers, off until an administrator switches it on.
- Settings for the goal, the note after an upload, the reminder, the time originals are kept and the time for checks.
- "Listen like a screen reader": reads a document aloud in its order, with headings, tables, slides and pictures, in the voice of the
  language noted in the file. Lines where something is missing are marked. Works before and after mending.
- For a PDF without tags: the Word, PowerPoint or OpenDocument files it was probably made from, in all courses in which the teacher
  may change files, with the steps for a new export.
- A note when a newer file with nearly the same name is in the course.
- Descriptions of pictures are part of the backup of a course and of its copies.
- Files that are built to keep a server busy are refused after a minute at most, and before they fill the memory. An archive has one
  minute for all files in it.
- A mended file is checked at once, so the list shows what is left.
- Requests without a name are not written to the log. Requests go when somebody leaves the course, and after two years.
- Documents in about 50 languages are recognised, among them Arabic, Persian, Hebrew, Chinese, Japanese, Korean, Hindi, Thai, Greek,
  Russian and most languages of Europe. The language is noted where office programs look for it in each kind of writing, and
  simplified and traditional Chinese are told apart.
- Old text files, captions and web pages with Cyrillic, Greek, Hebrew, Arabic, Thai, Chinese, Japanese or Korean letters are
  read correctly and can be converted to UTF-8. When the format is not clear, nothing is converted.
- Web pages in Arabic or Hebrew that do not say that they run from right to left are reported.
- Long OpenDocument texts are checked ten times faster.
- Descriptions of pictures are remembered for the other files of a course.

## [0.1.0] - 2027-01-01

First test version: one file at a time.

### Added

- Check of Word, PowerPoint, Excel, OpenDocument and PDF files for titles, language, descriptions of pictures, headers of tables,
  headings, links, titles of slides, tags, scans and bookmarks.
- Mended copy of a file, compared with the original before anybody gets it, and a receipt of what was changed.
- Page in the course menu to check and mend one file. A picture that occurs several times is described once.
