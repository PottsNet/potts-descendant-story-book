# Testing guide — 0.4.0

This guide covers the Version 0.4.0 release. Back up the webtrees site and database before upgrading and use a staging site where practical for major family publications.

## Recommended first test

Use Oliver Henry Potts with:

- four descendant generations
- all available branches
- partners and family summaries enabled
- person images enabled
- Life Story chapters
- automatic profile presentation
- Family Books excerpts enabled
- name and place indexes enabled
- Heritage cover and A4 output

## Upgrade checks

1. Replace the complete `potts_descendant_story_book` module folder.
2. Clear the webtrees cache.
3. Confirm the module reports `0.4.0` in the control panel.
4. Confirm an existing Version 0.3 style book still generates before adding publication details.
5. Confirm the profile-presentation selector offers Automatic, Full and Compact.

## On-screen navigation and preview

1. Generate a book and confirm **Edit book settings** is closed by default.
2. Open and close the settings panel and use the separate **Edit book settings** button.
3. Confirm Chapter 1 is open while descendant branches, sources and indexes begin collapsed.
4. Use **Collapse sections** and **Expand sections**.
5. Use the chapter jump selector and confirm the selected chapter opens before scrolling into view.
6. Follow links from the contents and indexes to collapsed chapters.
7. Open **Paged preview** and confirm the publication flows horizontally across separate A4 or US Letter page columns.
8. Test 60%, 75%, 90% and 100% preview zoom.
9. Close the preview with its button and with the Escape key.
10. Confirm printing and HTML export include all chapter content even when sections are collapsed on screen.

## Publishing fields

Test blank and completed values for:

- publication title
- subtitle
- edition label
- editor or compiler
- contributors
- dedication
- editor’s notes

Confirm blank optional fields do not create empty publication pages.

## Cover designs

Generate the same small book with each cover:

- Heritage book
- Founding ancestor portrait
- Modern feature cover
- Minimal

For the portrait cover, test:

- a founding ancestor with a visible primary photograph
- a male founding ancestor without a photograph
- a female founding ancestor without a photograph
- a person whose sex is unknown and has no photograph

The GEDCOM-linked photograph should take priority. The Potts Modern silhouette should be used only when appropriate. Unknown sex without a photograph should not be given an incorrect silhouette.

## Print and PDF

Test A4 and US Letter separately.

1. Open a few closed **Family details** panels.
2. Select **Print or save PDF**.
3. Confirm the details are printed even when they were closed on screen.
4. Confirm the panels return to their previous open or closed state after printing.
5. Check that the cover, publication-details page, dedication and chapters break cleanly.
6. Save a PDF and inspect the first, middle and final pages.
7. Check name and place index columns do not overlap.

## HTML export

1. Select **Download HTML edition**.
2. Open the downloaded file while still connected to the internet.
3. Confirm the cover, profiles, indexes and source appendix display.
4. Disconnect from the internet and reopen the file.
5. Confirm GEDCOM portraits and Potts Modern silhouettes were embedded where the browser could retrieve them.
6. Confirm internal contents and index links work.
7. Confirm links to webtrees people and Family Books chapters remain external website links.
8. Confirm no builder controls or webtrees navigation are present.

Test the export with at least one private image while signed in as a manager. Review the saved file carefully because embedded images remain in the downloaded edition after the webtrees session ends.

## Saved edition settings

1. Enter a distinctive title, editor and dedication.
2. Select only two child branches.
3. Save the settings under a named preset.
4. Change several fields and branch selections.
5. Load the preset.
6. Confirm all saved values and selected branches are restored.
7. Build the book and confirm the restored configuration is applied.
8. Delete the preset and confirm it disappears.
9. Confirm presets are not visible in another browser or private-browsing session.
10. Clear site storage and confirm the presets are removed.

## Name index

Confirm:

- each unique descendant profile appears once
- visible partners appear when family summaries are enabled
- a partner entry links to the profile where the relationship appears
- repeated descendants are not duplicated as full profile entries
- links return to the correct person profile
- disabling the name index removes both its contents entry and its section

## Place index

Confirm visible birth, death, residence and marriage places appear as expected.

Check:

- identical place text is consolidated
- each person and event type is listed under the correct place
- index links return to the correct profile
- private fact places are not exposed
- disabling the place index removes both its contents entry and its section

## Profile-density checks

Generate the same three-to-six-generation book in each presentation mode.

### Automatic

Confirm:

- the founding ancestor is a full biography
- each direct child who begins a branch is a full biography
- information-rich descendants retain highlights, turning points and meaningful Life Story chapters
- descendants with only a birth or a few facts become compact portrait-and-paragraph entries
- Family Books references remain separately attributed even when a profile is compact
- generic **Photographs and keepsakes** and **Other parts of the story** sections do not appear when they contain only stock wording

### Full

Confirm every included descendant receives the complete available story.

### Compact

Confirm the founding ancestor remains full and later descendants are concise. Check that names, relationships, lifespans, portraits or silhouettes and the short narrative remain visible.

## Front-matter and chapter checks

1. Confirm the cover fills the intended printable page without a large unused lower area.
2. Confirm publication details, introduction and contents appear together on one front-matter page.
3. Confirm the founding ancestor is shown as Chapter 1 in both contents and body.
4. Confirm the first child branch is Chapter 2 and all later chapter numbers remain consistent.
5. Confirm the cover no longer repeats both person-profile and Life Story-profile totals.
6. Confirm partner summaries do not display “0 children”.
7. Print from Safari and another browser and compare scaling and right-edge wrapping.


## Companion-module fallbacks

Repeat a small test with:

- Potts Biography disabled
- Potts Family Books disabled
- both companion modules disabled
- Potts Modern Theme disabled and Clouds active

The book and publishing tools should remain usable. The built-in narrative and bundled silhouettes should continue to work.

## Privacy review

Compare the same book as:

- administrator or tree manager
- signed-in ordinary member
- signed-out visitor

Check people, names, facts, places, media and Family Books draft material. A downloaded manager edition may contain information that a visitor cannot see and must not be shared without review.

## Large-book check

Build a book near the 750-profile limit and test:

- browser responsiveness
- name and place index generation
- print preview
- HTML download

For very large editions, reduce generations or select fewer child branches when the browser becomes resource constrained.

## Report useful detail

For any error, record:

- webtrees version
- PHP version
- active theme
- founding ancestor xref
- generation count
- selected branches
- cover style and page size
- whether Potts Biography and Potts Family Books were active
- whether the problem occurred on screen, in print preview, PDF or downloaded HTML
- the browser and device used

## Print regression checks

1. Generate a four-generation book with at least five cover statistics.
2. Select A4 and choose **Print or save PDF**.
3. Confirm every cover statistic is visible and the cover border remains inside the page.
4. Confirm long chapter titles wrap and no text is cut off on the right.
5. Confirm a long Life Story can continue across pages and the continuation uses the full page width rather than preserving an empty portrait column.
6. Confirm generation headings are not left alone at the bottom of a page.
7. Confirm there are no large blank pages caused by a whole profile moving to the next page.
8. Check several late-generation profiles to confirm photos and Potts Modern silhouettes are present rather than blank placeholders.
9. Repeat with US Letter.

## A4/Letter clipping regression

1. Generate a book containing long chapter titles, long place names and Family Books excerpts.
2. Print to A4 PDF at 100% scale with browser headers and footers disabled.
3. Confirm no paragraph, chapter title or branch count is clipped at the right edge.
4. Confirm full-profile portraits sit at the left of the opening biography rather than centred across the full page.
5. Confirm long Life Story sections can continue onto the following page without forcing a mostly blank page.

