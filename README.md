<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Docmender. One slide with a drawing of a plant cell and a small table. Before mending, a blind student hears: Slide 7. Graphic. Part, size, nucleus, six. After mending: Slide 7: The plant cell. Picture: plant cell with a thick wall, nucleus and large vacuole. Part: nucleus. Size: 6 micrometres."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-local_docmender/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md"><img src="docs/images/button-guide.svg" width="148" alt="Guide"></a>
<a href="docs/TEST_PLAN.md"><img src="docs/images/button-testplan.svg" width="166" alt="Test plan"></a>
</p>

Most students open the slides and read. One of them listens, and hears "graphic, graphic, slide seven, graphic". Docmender finds the
files in a Moodle course that shut people out, asks the teacher what only a person can know, and mends the files.

It is an accessibility checker for Word, PowerPoint, Excel, OpenDocument, PDF, web pages, e-books and captions that also repairs.
Everything happens on your own server. **This is a beta: open a mended file in its program before you put it online.**

<table>
<tr>
<td width="33%" valign="top">

### 1. Look

The course menu lists all documents. Files that learners have asked for, or that many of them open, are on top.

</td>
<td width="33%" valign="top">

### 2. Answer

"What does this picture show?" A logo on fourteen slides is asked about once. Titles and languages are filled in already.

</td>
<td width="33%" valign="top">

### 3. Replace

You see every change first. Links stay the same, and the original comes back with one click for a year.

</td>
</tr>
</table>

![A presentation in Docmender. Two slides have no title and a drawing of a plant cell has no description. Next to the drawing is a field with the question: What does the picture show?](docs/screenshots/2-check.png)

**Hear it yourself.** Docmender reads a document aloud the way a blind student gets it. Play it before and after.

**A whole semester at once.** Plan many files, try it with three, go on with the rest, or take everything back.

**Learners can ask.** They name the file that gives them trouble, with or without their own name, and get a message when it is mended.

<details>
<summary><b>What it cannot do.</b> A PDF without tags has to be exported again. Docmender looks for the document it was made from.</summary>

<br>

- It sees that a description is missing, not that it is wrong. No automatic check can promise that a file suits everybody.
- Colours and contrast are not checked, and scanned pages are recognised but not turned into text.
- Films without captions are found. Writing the captions is up to you.
- Signed files are checked but never changed. Files with a password cannot be read.
- `doc`, `ppt`, `xls` and `rtf` have to be saved in a newer format first.
- Text that is typed into Moodle itself is not its subject.

[What is checked and mended in which kind of file](docs/reference.md#what-it-can-do-with-which-file)

</details>

<details>
<summary><b>Can it damage my file?</b> Only the repaired parts change, and the copy is compared with the original before you get it.</summary>

<br>

A Word file is an archive with many parts. Parts without a repair stay the same byte by byte, and the text is compared word by word.
A PDF is only extended at its end. If a comparison fails, the copy is thrown away. If a colleague has uploaded a newer version in the
meantime, nothing is overwritten.

</details>

**Install** (Moodle 4.5 to 5.3; from 5.1 the folder is `public/local/docmender`)

```sh
git clone https://github.com/Fliega/moodle-local_docmender.git local/docmender
php admin/cli/upgrade.php
```

## Quality

<details>
<summary>Tried with 180 files in one course and a presentation with 203 slides. Mended files were not yet opened in Word, PowerPoint or Acrobat.</summary>

<br>

| What | How much (version 0.9.0) |
|---|---|
| Unit tests | 204 tests with 1,120 checks, Moodle 4.5 and 5.3, PostgreSQL, MariaDB and MySQL |
| Browser tests | 9 scenarios with 169 steps in Chrome, Moodle 4.5 and 5.3, with an automatic accessibility check |
| Pages looked at | 390 to 1920 pixels wide, light and dark, and with a right-to-left menu |
| Mass work | a plan for 180 files in 0.6 seconds, replaced in about 2 seconds |
| Large presentation | 203 slides, 202 pictures, 28 MB: 606 findings before, 5 after |
| Files made to do harm | hidden entities, parts that contain themselves, tens of thousands of nested tables: refused or read within a minute |

Mended Word, PowerPoint and OpenDocument files were opened with the preview of macOS and looked the same as before. Try it on a test
site first; the [test plan](docs/TEST_PLAN.md) shows how.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
