# Docmender

A lecturer uploads slides. Most people open them and read. One student hears "graphic, graphic, slide seven, graphic", in an English
voice that reads German words.

Docmender opens the file, finds what causes this, asks the few questions only a person can answer, and writes a mended copy.

> This is an early version (0.1.0, alpha). It checks and mends one file at a time. It does not replace files in a course yet.

## What happens to a file

1. You choose a file on the page **Docmender** in the menu of your course.
2. You see what shuts people out, and why. Where the file gives a hint, the answer is filled in already: the title from the first
   heading, the language from the words, the title of a slide from its highest line.
3. You answer what is left. A logo that is on fourteen slides is described once.
4. You get a copy and a receipt. The original is never written to.

## What it can do with which file

| File | It finds | It can mend |
| --- | --- | --- |
| Word | title, language, pictures, tables, headings, links | all of these except missing heading styles and left out levels |
| PowerPoint | titles of slides, pictures, tables, language, title, films without captions | all except captions and double titles |
| Excel | title, pictures and charts, sheets without a name | title, pictures |
| OpenDocument text, slides, sheets | title, language, pictures, tables, headings, titles of slides | title, language, pictures, tables |
| PDF | tags, language, title, scans, bookmarks | language and title |

A PDF without tags cannot be mended safely from outside. Docmender says so and asks for a new export from the original document.

## Why the copy can be trusted

Office files are ZIP archives with many parts. Docmender changes only the parts with a repair, then opens the copy again and compares
every other part with the original, byte by byte, and the text of the changed parts word by word. PDF files are only extended: all
original bytes stay where they were. If a comparison fails, the copy is thrown away and you are told.

Signed files are checked but never changed. Files with a password cannot be read.

## Limits

An automatic check finds missing descriptions, not wrong ones. It does not replace a look at the file, and it is no proof that a file
meets a law or a standard. Old formats (doc, ppt, xls, rtf) have to be saved in a new format first.

## Installation

Moodle 4.5 to 5.3. Put the folder into `local/docmender` (`public/local/docmender` from Moodle 5.1) and open the notifications page.
Teachers with editing rights and managers can use it, through the capability `local/docmender:mend`. Nothing is sent to another
server, and the plugin stores no data of its own.

[Test plan](docs/TEST_PLAN.md) | [Changes](CHANGELOG.md) | [Contributing](CONTRIBUTING.md) | [Security](SECURITY.md)
| [fliega.com](http://fliega.com)

GNU GPL v3 or later. Use at your own risk.
