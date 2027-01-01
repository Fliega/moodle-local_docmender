<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English texts.
 *
 * @package    local_docmender
 * @copyright  2027 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['after'] = 'After';
$string['allfiles'] = 'All files of this course';
$string['andmore'] = '{$a->text}; and {$a->number} more';
$string['applied'] = 'Repairs carried out: {$a}';
$string['apply'] = 'Apply';
$string['ask_heading'] = 'Level of the heading';
$string['ask_language'] = 'Language of the text';
$string['ask_linktext'] = 'Text that says where the link leads';
$string['ask_picture'] = 'What does the picture show?';
$string['ask_slidetitle'] = 'Title of the slide';
$string['ask_tableheader'] = 'The first row holds the column headings';
$string['ask_title'] = 'Title of the document';
$string['before'] = 'Before';
$string['beforeafter'] = 'Findings before: {$a->before}, now: {$a->after}';
$string['cachedef_mended'] = 'Mended files that wait for a decision';
$string['cachedef_use'] = 'Number of learners who opened an activity';
$string['changes'] = 'What was changed';
$string['check'] = 'Check the file';
$string['checknow'] = 'Check now';
$string['checkown'] = 'Check a file from my computer';
$string['clean'] = 'No barriers found. An automatic check cannot judge everything: whether a description fits its picture, for example, only a person can tell.';
$string['compare'] = 'Compare the pages';
$string['comparehint'] = 'Both should look the same. Most repairs are for programs that read the file aloud and cannot be seen.';
$string['comparelink'] = 'Compare the pages (new window)';
$string['confirmreplace'] = 'I have my own copy of the original and have looked at the mended file.';
$string['copies'] = 'occurs {$a} times, describe it once';
$string['copiestitle'] = 'The same file is also here. Replace it there too?';
$string['coursefigures'] = 'Files: {$a->total}. With barriers: {$a->barriers}. Without barriers or hurdles: {$a->clean}.';
$string['courseitself'] = 'The course itself';
$string['decorative'] = 'Only decoration, leave it out when reading aloud';
$string['did_decorative'] = 'Picture marked as decoration';
$string['did_heading'] = 'Heading of level {$a}';
$string['did_language'] = 'Language: {$a}';
$string['did_linktext'] = 'Text of a link: {$a}';
$string['did_picture'] = 'Description of a picture: {$a}';
$string['did_slidetitle'] = 'Title of a slide: {$a}';
$string['did_tableheader'] = 'First row marked as column headings';
$string['did_title'] = 'Title: {$a}';
$string['docmender:mend'] = 'Check and mend files';
$string['downloadcopy'] = 'Download the mended copy ({$a})';
$string['downloadoriginal'] = 'Download the original';
$string['event_file_replaced'] = 'Mended file put in place';
$string['event_file_restored'] = 'Original file brought back';
$string['fact_headings'] = 'Headings: {$a}';
$string['fact_pages'] = 'Pages: {$a}';
$string['fact_pictures'] = 'Pictures: {$a}';
$string['fact_sheets'] = 'Sheets: {$a}';
$string['fact_slides'] = 'Slides: {$a}';
$string['fact_tables'] = 'Tables: {$a}';
$string['fact_words'] = 'Words: {$a}';
$string['fewlearners'] = 'Learners: fewer than {$a}';
$string['filegone'] = 'This file is no longer there. Please choose it again.';
$string['finding_badtitle'] = 'The title says nothing';
$string['finding_badtitle_why'] = 'The program filled it in by itself. Screen readers and browser tabs show this text first.';
$string['finding_fakeheading'] = 'Bold line that looks like a heading';
$string['finding_fakeheading_why'] = 'It is only bold, so people who move by headings never find it. The look stays the same when it is mended.';
$string['finding_headingjump'] = 'A heading level is left out';
$string['finding_headingjump_why'] = 'For example level 3 directly after level 1. People who move by headings think they have missed something. Change the level in your program.';
$string['finding_linktext'] = 'Link that does not say where it leads';
$string['finding_linktext_why'] = 'Many people have only the links of a page read to them. "Here" tells them nothing.';
$string['finding_medianocaptions'] = 'Film or sound, captions not found';
$string['finding_medianocaptions_why'] = 'People who cannot hear need captions or a text. Please check whether there are any.';
$string['finding_nobookmarks'] = 'Long PDF without bookmarks';
$string['finding_nobookmarks_why'] = 'Bookmarks help to find a chapter. Most programs can create them from the headings when exporting.';
$string['finding_noheadings'] = 'Long text without headings';
$string['finding_noheadings_why'] = 'People who cannot skim the page have to listen to everything. Use the heading styles of your program.';
$string['finding_nolanguage'] = 'The language is not noted';
$string['finding_nolanguage_why'] = 'A screen reader has to guess which voice to use.';
$string['finding_notitle'] = 'The document has no title';
$string['finding_notitle_why'] = 'Screen readers, browser tabs and search results show the name of the file instead.';
$string['finding_picturebadalt'] = 'Description that does not describe';
$string['finding_picturebadalt_why'] = 'The text is a file name or a word such as "picture", so it does not help anybody.';
$string['finding_picturenoalt'] = 'Picture without description';
$string['finding_picturenoalt_why'] = 'People who cannot see it only learn that there is a picture.';
$string['finding_scanned'] = 'PDF made of pictures';
$string['finding_scanned_why'] = 'The pages seem to be scans. Nobody can have them read aloud, search them or enlarge the text. Use text recognition or the original document.';
$string['finding_sheetname'] = 'Sheet without a name of its own';
$string['finding_sheetname_why'] = 'Give the sheet a name that says what is in it.';
$string['finding_slidenotitle'] = 'Slide without title';
$string['finding_slidenotitle_why'] = 'Slides are chosen by their titles. If there is no title on the slide, the new one is put just outside of it, so nothing moves.';
$string['finding_slidesametitle'] = 'Slides with the same title';
$string['finding_slidesametitle_why'] = 'They cannot be told apart in a list. Adding "1 of 2" is enough.';
$string['finding_tablenoheader'] = 'Table without column headings';
$string['finding_tablenoheader_why'] = 'When a table is read cell by cell, nobody knows which column a value belongs to. In slides, the first row can look different afterwards.';
$string['finding_titlehidden'] = 'The title is not shown';
$string['finding_titlehidden_why'] = 'The file has a title, but programs show the name of the file instead.';
$string['finding_untagged'] = 'PDF without tags';
$string['finding_untagged_why'] = 'Headings, lists and the order of reading are missing. This cannot be added safely afterwards: export the PDF again from the original document, with tags.';
$string['finding_wronglanguage'] = 'The language does not fit the text';
$string['finding_wronglanguage_why'] = 'A screen reader uses the voice of another language, and the text is hard to understand.';
$string['goon'] = 'Show these in the mended copy';
$string['headinglevel'] = 'Level {$a}';
$string['hiddenplace'] = 'Hidden from learners';
$string['history'] = 'Replaced files';
$string['history_changed'] = 'Somebody has changed the file since.';
$string['history_gone'] = 'The file is no longer in the course.';
$string['history_inuse'] = 'The mended file is in use.';
$string['history_undone'] = 'The original is back in use.';
$string['intro'] = 'Choose a Word, PowerPoint, Excel, OpenDocument or PDF file. Docmender looks for things that shut people out, for example those who use a screen reader, and asks you a few questions. You get a mended copy. Your file is not changed.';
$string['learners'] = 'Learners: {$a}';
$string['leave'] = 'Leave as it is';
$string['left'] = 'Still open';
$string['level_barrier'] = 'Barrier';
$string['level_hint'] = 'Please check';
$string['level_hurdle'] = 'Hurdle';
$string['linkedplaces'] = 'Places that link to this file and change as well: {$a}';
$string['lookagain'] = 'Look again';
$string['mend'] = 'Mend a copy';
$string['mendedname'] = '{$a} (mended)';
$string['morefindings'] = 'And {$a} more of this kind. Mend these first, then check the copy again.';
$string['nofiles'] = 'There are no documents in this course that you may change. You can check a file from your computer.';
$string['noheading'] = 'Not a heading';
$string['nohistory'] = 'No file of this course has been replaced yet.';
$string['nomatch'] = 'No file fits these choices.';
$string['nopages'] = 'This server cannot show the pages of this kind of file, so the look was not compared.';
$string['notconfirmed'] = 'The file was not replaced. Please confirm first that you have a copy of the original.';
$string['noted'] = 'Noted so far: {$a}';
$string['nothingchosen'] = 'You have not chosen or filled in anything yet, so nothing was changed.';
$string['notreplaced'] = 'Not replaced: {$a}';
$string['originalkept'] = 'The file you started with was not changed.';
$string['originaluntil'] = 'The original is kept until {$a}.';
$string['otherfile'] = 'Check another file';
$string['pagesfailed'] = 'The pages could not be prepared. Please compare the files in their program.';
$string['pageswait'] = 'The pages are being prepared. Please look again in a moment.';
$string['place_sheet'] = 'Sheet {$a}';
$string['place_slides'] = 'Slide {$a}';
$string['pluginname'] = 'Docmender';
$string['privacy:metadata:core_files'] = 'Originals of replaced files are kept for a time, with the person who uploaded them.';
$string['privacy:metadata:local_docmender_change'] = 'Replaced files';
$string['privacy:metadata:local_docmender_change:changes'] = 'What was changed in the file';
$string['privacy:metadata:local_docmender_change:filename'] = 'Name of the file';
$string['privacy:metadata:local_docmender_change:timecreated'] = 'Time of the change';
$string['privacy:metadata:local_docmender_change:timeundone'] = 'Time when the original was brought back';
$string['privacy:metadata:local_docmender_change:userid'] = 'The person who replaced the file';
$string['privacy:metadata:local_docmender_text'] = 'Descriptions of pictures';
$string['privacy:metadata:local_docmender_text:description'] = 'The description';
$string['privacy:metadata:local_docmender_text:timemodified'] = 'Time of the description';
$string['privacy:metadata:local_docmender_text:userid'] = 'The person who described the picture';
$string['proof'] = 'Parts of the file that are the same byte by byte: {$a}. The text was compared before and after.';
$string['proof_pdf'] = 'The original bytes are all still there, the changes were added at the end. Pages: {$a}.';
$string['receipt'] = 'Receipt';
$string['refused_busy'] = 'Somebody else is changing this file at the moment. Please try again.';
$string['refused_changed'] = 'Somebody has changed this file in the meantime, so it was left as it is.';
$string['refused_expired'] = 'The original is no longer stored or is already back.';
$string['refused_forbidden'] = 'You may not change files there.';
$string['refused_gone'] = 'The file is no longer in the course.';
$string['refused_same'] = 'The new file is the same as the old one.';
$string['replacebutton'] = 'Replace the file in the course';
$string['replaced'] = 'Files replaced: {$a}. You can bring the originals back here.';
$string['replacehow'] = 'Download both files and open the mended one in its program: does it look as it should? Links in the course stay the same, and learners get the new file at once. Docmender keeps the original until {$a}, and you can bring it back until then, as long as nobody has changed the file in the meantime.';
$string['replacetitle'] = 'Put it in the place of the old file';
$string['replacewarning'] = 'Keep your own copy of the original before you replace it.';
$string['searchname'] = 'Name of a file or activity';
$string['short_crashed'] = 'The check was stopped, the file is too complex.';
$string['short_damaged'] = 'The file is damaged.';
$string['short_locked'] = 'Protected with a password.';
$string['short_notwritten'] = 'The copy could not be written.';
$string['short_oldformat'] = 'Old format. Save it as docx, pptx, xlsx or OpenDocument.';
$string['short_proof'] = 'The comparison failed.';
$string['short_signed'] = 'Signed.';
$string['short_toolarge'] = 'Too large to be checked.';
$string['short_unsupported'] = 'Not a file that can be read.';
$string['show'] = 'Show';
$string['show_all'] = 'All files';
$string['show_barriers'] = 'With barriers';
$string['show_mendable'] = 'Can be mended here';
$string['show_unreadable'] = 'Cannot be read';
$string['show_waiting'] = 'Not checked yet';
$string['skipped'] = 'Repairs that were not possible: {$a}';
$string['startwith'] = 'Start with these';
$string['startwithwhy'] = 'They have the worst barriers and are opened by the most learners.';
$string['state_barrier'] = 'Barriers';
$string['state_clean'] = 'No barriers found';
$string['state_hurdle'] = 'Hurdles';
$string['state_unreadable'] = 'Cannot be read';
$string['state_waiting'] = 'Not checked yet';
$string['taskcheck'] = 'Check files for barriers';
$string['taskcleanup'] = 'Delete stored originals whose time is over';
$string['thisone'] = 'The picture this question is about';
$string['times'] = '{$a} times';
$string['undo'] = 'Bring the original back';
$string['undone'] = 'The original of "{$a}" is back in the course.';
$string['unreadable_crashed'] = 'The check of "{$a}" was stopped twice. The file is probably too complex for this server.';
$string['unreadable_damaged'] = '"{$a}" is damaged or not built as it should be. Open it in its program, save it again and try once more.';
$string['unreadable_locked'] = '"{$a}" is protected with a password or encrypted. Screen readers and programs for learning can be shut out as well. Save it without protection and try again.';
$string['unreadable_notwritten'] = 'The copy of "{$a}" could not be written. Please try again later.';
$string['unreadable_oldformat'] = '"{$a}" has an old format that cannot be mended. Open it in its program and save it as docx, pptx, xlsx or an OpenDocument file.';
$string['unreadable_proof'] = 'The comparison with the original of "{$a}" failed, so the mended copy was thrown away. Your file was not changed.';
$string['unreadable_signed'] = 'This file is signed. A change would break the signature, so please mend the original document and sign it again.';
$string['unreadable_toolarge'] = '"{$a}" is too large to be checked here.';
$string['unreadable_unsupported'] = '"{$a}" is not a file that Docmender can read.';
$string['waitingfiles'] = 'Not checked yet: {$a}. This happens in the background.';
