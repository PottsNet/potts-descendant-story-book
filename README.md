# Potts Descendant Story Book

Potts Descendant Story Book is a custom module for webtrees 2.2.x. It creates a narrative family-history publication that begins with a selected ancestor and follows their descendants through separate child-based family branches.

## Version

0.4.0

Version 0.4 is the first full public release. It combines the descendant structure, Potts Biography integration, Potts Family Books references and Potts Modern portrait fallbacks developed through Versions 0.1–0.3 with publishing tools, collapsible on-screen reading controls, sticky book navigation and a horizontal paged preview while leaving printed and exported editions fully expanded.

## Main features

### Descendant book structure

- Select any visible individual as the founding ancestor
- Choose from one to eight descendant generations
- Build a separate chapter for each child of the founding ancestor
- Include every child branch or select particular branches
- Group descendants by generation within each chapter
- Cross-reference descendants who occur through more than one branch instead of repeating their full profile
- Limit each generated edition to 750 profiles to protect performance on very large trees

### Narrative and historical material

- Use Potts Biography Life Story chapters when the companion module is active
- Fall back automatically to the built-in privacy-aware narrative when Life Story output is unavailable
- Choose Life Story chapters, standard narrative or a brief family outline
- Choose automatic, full or compact profile presentation
- In automatic mode, keep the founding ancestor and branch founders as full biographies while shortening lightly documented descendants to portrait-and-paragraph profiles
- Suppress generic Life Story filler chapters when they add no person-specific information
- Read linked Potts Family Books chapters without modifying the Family Books catalogue
- Match Family Books material only through explicit webtrees person shortcodes
- Choose attributed excerpts or source references only
- Keep historical family-book text separate from generated narrative and GEDCOM facts
- Provide a Family Book sources appendix

### Images

- Use a visible primary image attached to the person’s GEDCOM record
- Use the bundled Potts Modern male or female silhouette when no suitable primary image is available
- Keep the Potts Modern silhouette appearance under other webtrees themes
- Never assign a Family Books photograph to a person merely because it appears near their name in a chapter

### Version 0.4 publishing tools

- Custom publication title and subtitle
- Edition label
- Editor or compiler name
- Contributor acknowledgements
- Dedication page
- Editor’s notes page
- Four cover designs:
  - Heritage book
  - Founding ancestor portrait
  - Modern feature cover
  - Minimal
- A4 and US Letter print output
- Name index for profiled descendants and visible partners
- Place index compiled from visible birth, death, residence and marriage places
- Book-style cover and combined front matter containing publication details, introduction and contents
- Consistent chapter numbering beginning with the founding ancestor as Chapter 1
- Improved print layout with closed family-detail panels opened automatically for printing
- Compact printed profiles for lightly documented descendants, reducing repetition and large blank areas
- Partner summaries omit the unhelpful “0 children” wording
- Safari-friendly print width handling that avoids shrinking the book inside webtrees containers
- Browser print output suitable for **Save as PDF**
- Downloadable standalone HTML edition
- Browser-saved edition presets for reusing a book’s selections and publication settings
- Collapsible **Edit book settings** panel after an edition has been generated
- Sticky in-book navigation for the cover, contents, chapters, sources and indexes
- Chapter jump selector plus expand-all and collapse-all controls
- Family branches, source appendices and indexes collapsed by default on screen
- Horizontal paged preview using the selected A4 or US Letter page size
- Preview zoom control and direct access to the print workflow
- Automatic expansion of all screen-collapsed content for printing and HTML export

## Companion modules

- **Potts Biography 1.0.0-rc.6 or later** is recommended for Life Story chapters.
- **Potts Family Books 1.0.6 or later** is recommended for historical chapter references and excerpts.
- **Potts Modern Theme** is not required because the male and female portrait silhouettes are bundled with this module.
- **Potts Books Hub** is optional and can combine the installed Potts book modules under one **Books** dropdown.

The Biography and Family Books integrations are optional. The descendant book still works when either companion module is disabled or not installed. The Books Hub is also optional and changes navigation only.

## Installation or upgrade

1. Back up the webtrees site and database.
2. Back up `data/family-books/` as a general precaution when Potts Family Books is in use.
3. Remove, back up or rename the existing `modules_v4/potts_descendant_story_book` folder.
4. Extract the release ZIP.
5. Upload the new `potts_descendant_story_book` folder to `modules_v4`.
6. Sign in as an administrator.
7. Open **Control panel → Modules → All modules**.
8. Enable **Potts Descendant Story Book**.
9. Confirm that Potts Biography and Potts Family Books are enabled when their integrations are required.
10. Clear the webtrees cache if the updated module does not appear immediately.

The module does not modify `data/family-books/` and Version 0.4 does not create server-side edition files. Install the separate optional `potts_books_hub` module when one combined Books dropdown is preferred.

## Creating a publication

1. Open **Descendant Book** from the webtrees menu.
2. Start typing the founding ancestor’s name and choose the correct autocomplete result.
3. Select the number of descendant generations.
4. Choose partners, person images, narrative detail and the full/compact profile presentation.
5. Select whether linked Potts Family Books material should be included.
6. Add the publication title, edition details, editor, contributors, dedication or editorial notes as required.
7. Choose the cover design and print page size.
8. Select the required child branches.
9. Choose whether to include the name and place indexes.
10. Build the book.

After generating the book:

- use **Print or save PDF** and select the browser’s PDF destination for a PDF edition
- use **Download HTML edition** for a standalone HTML copy
- use **Saved edition settings** to retain the form configuration in that browser

## Profile presentation

The profile presentation setting controls publication density:

- **Automatic** keeps the founding ancestor and each child-branch founder as a full biography. Other descendants receive a full story when their visible record contains enough meaningful life detail and a compact profile when only a small number of facts are available.
- **Full** requests the complete available story for every person.
- **Compact** keeps only the founding ancestor as a full story and presents later descendants as concise profiles.

A compact profile retains the visible GEDCOM-linked portrait or Potts Modern silhouette, name, relationship, lifespan and a short privacy-aware narrative. Family Books references remain separately attributed.

## Saved edition settings

Saved presets are stored in the browser’s local storage. They contain the form configuration, including the selected person, branches and publication fields.

They do not:

- write generated biographies or private genealogy data to the server
- create a permanent server-side snapshot
- transfer automatically to another browser or device

Clearing browser site data will remove the presets.

## HTML export

The HTML export copies the completed book into a standalone file. The export attempts to embed each currently permitted portrait or silhouette as a data image so it remains visible away from the website. If the browser cannot retrieve an image, its absolute webtrees URL is retained instead.

Links to webtrees people and original Family Books chapters remain links to the website. Before sharing an exported edition, review it for living-person details, manager-only material and copyright restrictions.

## Indexes

The name index includes:

- each unique profiled descendant
- visible partners listed in included family summaries

A partner entry links to the descendant profile where that partnership is described.

The place index uses visible places from:

- birth facts
- death facts
- residences included in the profile data
- marriages shown in included partnership summaries

Indexes are generated from the same privacy-aware profile data used in the publication.

## Privacy

The module uses webtrees objects and privacy-aware fact and media access. A book generated by a manager may contain more information than a book generated by a visitor.

Potts Family Books chapter HTML is editorial content rather than GEDCOM data. Managers must avoid publishing private living-person information, sensitive notes or copyrighted text without permission. Draft Family Books material visible to a manager remains marked as manager-only draft material in the generated book.

Downloaded HTML and PDF editions are outside webtrees once saved. They should be reviewed before distribution.

## Current limitations

Version 0.4 does not yet:

- save permanent server-side snapshots of generated editions
- provide a visual chapter editor or drag-and-drop page layout
- export an editable Word document
- generate a server-side PDF without using the browser print system
- include every event-specific GEDCOM photograph or document inside Life Story chapters
- automatically update a previously downloaded HTML or PDF file after the tree changes

## Compatibility

- webtrees 2.2.x
- PHP 8.3 or later
- Potts Biography recommended but optional
- Potts Family Books 1.0.6 or later recommended but optional
- no changes to webtrees core files

## Support

Project home and issue tracking:

`https://github.com/PottsNet/potts-descendant-story-book`

## Licence

GNU General Public License v3.0 or later.
