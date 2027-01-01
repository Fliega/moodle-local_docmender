# Docmender: reference

## What happens to a file

1. The page **Docmender** in the menu of your course lists all its documents. Those with the worst barriers that most learners open
   come first. You choose one, or a file from your computer.
2. You see what shuts people out, and why. Where the file gives a hint, the answer is filled in already: the title from the first
   heading, the language from the words, the title of a slide from its highest line.
3. You answer what is left. A logo that is on fourteen slides is described once.
4. You get a mended copy and a list of every change. The file you started with stays as it is.
5. If you like the result, you put it in the place of the old file. Links in the course stay the same.

Learners can ask for a better version of a file they cannot use. They do not have to give their name or a reason. Such a file moves to
the top of the list, and as soon as it is replaced, everybody who asked gets a message.

**Hear it yourself.** "Listen like a screen reader" reads the document aloud the way a blind student gets it: "Picture, no
description". Play it once before and once after mending.

For a PDF without tags, Docmender looks for the Word or PowerPoint file it was made from, in all your courses, and tells you how to
export it again.

**Keep your own copy of the original before you replace a file**, and open the mended one in its program. Docmender stores the
original too, for one year, and brings it back with one click. If somebody has uploaded another version in the meantime, nothing is
overwritten, in neither direction.

## What it can do with which file

| File | It finds | It can mend |
| --- | --- | --- |
| Word | title, language, pictures, tables, headings, links | all of these except missing heading styles and left out levels |
| PowerPoint | titles of slides, pictures, tables, language, title, films without captions | all except captions and double titles |
| Excel | title, pictures and charts, sheets without a name | title, pictures |
| OpenDocument text, slides, sheets | title, language, pictures, tables, headings, titles of slides | title, language, pictures, tables |
| PDF | tags, language, title, scans, bookmarks | language and title |
| Web page (HTML) | pictures, tables, title, language, headings, links, captions, blocked zoom | pictures, tables, title, language |
| Electronic book (EPUB) | the same in every chapter | pictures, tables, title, language |
| Drawing (SVG) | description | description |
| Text, Markdown, CSV | wrong letters, pictures in Markdown | both |
| Captions (VTT, SRT) | wrong times, captions that are too fast, wrong letters, format | wrong letters |
| Film, sound | missing captions or text | nothing, captions have to be written |
| ZIP archive | the documents inside | nothing, unpack it first |

Documents may be in any of about 50 languages, also in Arabic, Hebrew, Chinese, Japanese, Korean, Hindi or Russian. Docmender hears
the language from the words or letters and proposes it; a teacher confirms it. Languages that share their letters and most of their
words, such as Danish and Norwegian, can be mixed up in short texts.

A PDF without tags cannot be mended safely from outside. Docmender says so and asks for a new export from the original document.

## Why the copy can be trusted

Office files are ZIP archives with many parts. Docmender changes only the parts with a repair, then opens the copy again and compares
every other part with the original, byte by byte, and the text of the changed parts word by word. PDF files are only extended: all
original bytes stay where they were. If a comparison fails, the copy is thrown away and you are told.

Signed files are checked but never changed. Files with a password cannot be read.

## For faculties and administrators

Under **Reports > Accessibility of files**, and in the menu of a category, stands how many files have no barriers, how this changes
from week to week, what is found most often, and which courses need help first. It holds no figures about people. A goal, a monthly
reminder for teachers, the note after an upload and the time originals are kept are in the settings.

## Settings and rights

| Setting | Default |
| --- | --- |
| Goal for the share of files without barriers | 80 % |
| Note after an upload when a file has barriers | on |
| Monthly reminder for teachers | off |
| Time originals are kept | one year |
| Time for checks in each run of the task | 10 minutes |

| Right | Who has it | What for |
| --- | --- | --- |
| `local/docmender:mend` | teachers with editing rights, managers | list, check, mend, replace |
| `local/docmender:viewoverview` | managers | figures of a category or the site |
| `local/docmender:request` | learners | ask for a better version |

A request without a name is not written to the log. When it is answered, Moodle notes in the log of the site that a message was sent to
this person, without the course. Site administrators can see that line.

## Limits

One file has one minute of computing time and two million elements at most. That is enough for 200 full slides or a text with
half a million words; files built to keep a server busy are refused.


An automatic check finds missing descriptions, not wrong ones. It does not replace a look at the file, and it is no proof that a file
meets a law or a standard. Old formats (doc, ppt, xls, rtf) have to be saved in a new format first.

## Installation

Moodle 4.5 to 5.3. Put the folder into `local/docmender` (`public/local/docmender` from Moodle 5.1) and open the notifications page.
Teachers with editing rights and managers can use it, through the capability `local/docmender:mend`. Nothing is sent to another
server. New files are checked by a scheduled task, each content once, also when it is used in twelve courses. The results contain no
personal data. Of a replaced file, the plugin stores the original and who replaced it, and for a request of a learner who asked, for which file and why.

[Test plan](TEST_PLAN.md) | [Changes](../CHANGELOG.md) | [Contributing](../CONTRIBUTING.md) | [Security](../SECURITY.md)
| [fliega.com](http://fliega.com)

GNU GPL v3 or later. Use at your own risk.
