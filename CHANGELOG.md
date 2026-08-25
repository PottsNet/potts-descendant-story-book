# Changelog

## 0.4.0 — 25 August 2026

First full public release.

### Release highlights

- Promoted the tested 0.4 development series to a normal supported release.
- Creates descendant-focused narrative books from any visible founding ancestor, with child-based branches and up to eight generations.
- Integrates optionally with Potts Biography for Life Story content and Potts Family Books for attributed historical references and excerpts.
- Provides automatic, full and compact profile presentation with privacy-aware facts, relationships and media.
- Adds four cover designs, publication metadata, dedication and editor notes, name and place indexes, A4 and US Letter layouts and browser-based saved edition settings.
- Supports print/PDF output and downloadable standalone HTML editions.
- Includes collapsible on-screen reading controls, sticky book navigation, chapter jumping and horizontal paged preview.
- Retains a 750-profile safety limit for very large descendant trees.
- Includes print-layout fixes for Safari and Chromium, long text wrapping and more efficient multi-page profile flow.

### Compatibility

- webtrees 2.2.x
- PHP 8.3 or later
- Potts Biography 1.0.0-rc.6 or later recommended but optional
- Potts Family Books 1.0.6 or later recommended but optional
- Potts Modern Theme optional; fallback silhouettes are bundled

## 0.4.0-alpha.5 — 19 July 2026

- Corrected print-width calculation so Safari and Chromium no longer scale or clip the right side of A4 and US Letter pages.
- Removed the broad print rule that forced every profile child to full width and caused portraits to appear centred above the biography.
- Added an explicit printable-width container and reset inherited transforms, zoom, Bootstrap gutters and column overflow.
- Made printed chapter headings a stable three-column grid so long titles and branch counts wrap inside the page.
- Tightened compact profiles and their portraits to reduce largely empty continuation pages.
- Allowed long Life Story sections to flow across page breaks while keeping their headings with the following text.
- Changed printed indexes to three columns for more efficient page use.
- Added stronger print wrapping rules for long names, places and historical excerpts.

## 0.4.0-alpha.4 — 19 July 2026

On-screen navigation and paged-preview revision.

### Added

- collapsible book-building settings that close automatically after a book is generated
- a generated-edition heading that separates the publication from its controls
- sticky navigation links for the cover, contents, chapters, Family Books sources and indexes
- a chapter jump selector
- expand-all and collapse-all controls for on-screen book sections
- collapsible child-branch chapters, appendices and indexes, with the founding chapter open by default
- a full-screen horizontal paged preview using the selected A4 or US Letter dimensions
- preview zoom, close and print controls
- automatic revelation of a collapsed chapter when reached from the contents, an index or the navigation bar

### Changed

- print and HTML export now temporarily expand all screen-collapsed sections and then restore the reader’s previous state
- long biographies may flow across preview pages while compact profiles and information panels are kept together where practical
- updated standalone HTML generator metadata to alpha.4

## 0.4.0-alpha.3 — 19 July 2026

Book-design and content-density revision.

### Added

- automatic profile presentation that keeps founders and information-rich people as full biographies while using compact portrait-and-paragraph entries for lightly documented descendants
- explicit full-story and compact-profile presentation choices
- full and compact profile counts in the generated book data
- combined front-matter page for publication details, introduction and contents
- optional integration guidance for the separate Potts Books Hub module

### Changed

- made the founding ancestor Chapter 1 and numbered descendant branches consistently from Chapter 2
- removed the redundant Life Story profile statistic from the cover
- suppressed generic Life Story chapters such as photographs-and-keepsakes or other-parts-of-the-story when they contain no person-specific information
- removed “0 children” from partner summaries
- tightened compact profile spacing and page-break handling to reduce unnecessary page count and large blank areas
- revised print container rules for more reliable A4 and US Letter scaling in Safari and other browsers
- updated the HTML edition generator and metadata to alpha.3

## 0.4.0-alpha.2 — 19 July 2026

- corrected A4 and US Letter print widths so long text and chapter headings wrap instead of being clipped at the right edge
- reset Bootstrap and webtrees container widths during printing
- improved cover sizing and allowed all publication statistics to wrap safely
- replaced web-style profile cards with a cleaner flowing book layout in print
- allowed long biographies to continue naturally across pages instead of creating large blank areas
- kept chapter, generation and profile headings with the content that follows them
- changed printed portrait layout from a two-column grid to a floated portrait so continued pages use the full text width
- hid the technical Potts Biography source label and repeated Family Books disclaimer in published output
- improved contents and index column layout
- changed GEDCOM portraits and Potts Modern silhouettes to eager loading and preloads all book images before opening the print dialog

## 0.4.0-alpha.1 — 19 July 2026

Publishing tools testing release.

### Added

- Custom publication title, subtitle and edition label
- Editor or compiler field
- Contributor acknowledgements
- Optional dedication and editor’s notes pages
- Heritage, portrait, modern and minimal cover designs
- A4 and US Letter print page choices
- Name index covering unique profiles and visible partners
- Place index covering visible birth, death, residence and marriage places
- Browser-saved edition settings using local storage
- Downloadable standalone HTML edition
- Best-effort embedding of permitted portrait and silhouette images in HTML exports
- Publication details page and expanded contents page
- Automatic opening and restoration of family detail panels during printing
- Clearer **Print or save PDF** workflow

### Privacy and storage

- Saved edition presets store configuration in the browser rather than generated family text on the server
- HTML and print editions continue to use the privacy-filtered data available to the current viewer
- Family Books photographs remain excluded from descendant profiles

### Retained

- Potts Biography Life Story integration and profile fallback
- Potts Family Books attributed references, excerpts and source appendix
- Potts Modern male and female portrait silhouettes
- Child-based descendant chapters, branch selection and repeated-descendant cross-references
- 750-profile safety limit

## 0.3.0-alpha.2 — 19 July 2026

Family Books photograph-association correction.

### Changed

- Removed Family Books image extraction and the nearby-image option
- Person portraits now come only from visible media linked to that person’s GEDCOM record
- Retained the Potts Modern male and female silhouettes when no visible GEDCOM portrait is available
- Family Books references, attributed excerpts, original chapter links and the source appendix remain available
- Removed image captions from generated excerpts when they originate from `book-image` shortcodes
- Updated the interface, documentation and testing guidance to make the media-source rule explicit

## 0.3.0-alpha.1 — 19 July 2026

Potts Family Books integration testing release.

### Added

- Read-only compatibility bridge for the protected `data/family-books/` catalogue
- Matching through explicit webtrees person shortcodes rather than unreliable plain-text name matching
- Public visibility filtering for published books and chapters whose research status is **Published**
- Manager access to draft references with a visible **Manager draft** label
- User option to include or exclude Family Books material
- Reference-only and attributed-excerpt modes
- Optional nearby image previews from `book-image` shortcodes, ordinary relative image tags and legacy shared-image paths
- Links to original Family Books chapters when the module route is available
- Per-profile **From the family books** source panels
- Book-level counts for linked profiles, references, source chapters and contributing books
- Family Book source appendix and contents entry
- Clear separation between historical family-book text, generated biography and GEDCOM facts
- Dedicated integration, visibility, image, fallback and print testing guidance

### Retained

- Potts Biography Life Story integration and per-profile fallback
- Potts Modern male and female portrait silhouettes
- Founding ancestor autocomplete and selection
- One-to-eight-generation descendant traversal
- Child-based branch chapters and optional branch selection
- Generation headings within each branch
- Privacy-aware facts, relationships and media
- Cross-references for descendants repeated through multiple branches
- Cover, introduction, contents and edition notes
- Print-friendly layout and 750-profile safety limit

## 0.2.0-alpha.1 — 19 July 2026

Life Story integration testing release.

### Added

- Optional compatibility bridge to the Potts Biography Life Story builder
- Life Story profile mode as the new default
- Life Story introductions, cover quotes, highlights, turning points and narrative chapters
- Per-book integration and fallback profile counts
- Automatic built-in narrative fallback when Potts Biography is unavailable or a profile cannot be built
- Potts Modern male and female portrait silhouettes bundled with the module
- Automatic silhouette use when a visible primary photograph is unavailable
- Consistent silhouette presentation when a different webtrees theme is active
- Expanded integration, portrait, fallback and print testing guidance

### Retained

- Founding ancestor autocomplete and selection
- One-to-eight-generation descendant traversal
- Child-based branch chapters and optional branch selection
- Generation headings within each branch
- Privacy-aware facts, relationships and media
- Cross-references for descendants repeated through multiple branches
- Cover, introduction, contents and edition notes
- Print-friendly layout and 750-profile safety limit

## 0.1.0-alpha.1 — 19 July 2026

Initial testing release.

### Added

- Founding ancestor autocomplete and selection
- One-to-eight-generation descendant traversal
- Child-based branch chapters
- Optional branch selection
- Generation headings within each branch
- Basic birth, family, occupation, residence and death narrative
- Optional primary images
- Webtrees privacy checks for individuals, names and families
- Cross-references for descendants repeated through multiple branches
- Cover, introduction, contents and edition notes
- Print-friendly layout
- 750-profile safety limit
