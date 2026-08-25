# Contributing

Contributions, bug reports and tested compatibility information are welcome.

## Before reporting a problem

Please check the current release and include enough information to reproduce the issue:

- webtrees version
- PHP version
- active theme
- founding ancestor xref where appropriate
- generation count and selected branches
- whether partners, images, Potts Biography and Potts Family Books were enabled
- browser and device
- whether the problem occurred on screen, in paged preview, print/PDF or HTML export
- the relevant webtrees error message or stack trace

Do not post private genealogy data about living people in a public GitHub issue. Use anonymised examples where possible.

## Code contributions

Keep changes compatible with the supported webtrees 2.2.x and PHP versions. Do not modify webtrees core files. Preserve webtrees privacy checks and avoid bypassing `canShow()`, fact visibility or media visibility rules.

Before submitting a change:

1. Run PHP syntax checks over all PHP and PHTML files.
2. Test the affected book workflow using the scenarios in `TESTING.md`.
3. Test with optional companion modules both enabled and disabled when the change touches an integration.
4. Review print/PDF and HTML export when changing layout or publication code.
5. Add an appropriate changelog entry for user-visible changes.

By contributing code, you agree that it may be distributed under the GNU General Public License v3.0 or later used by this project.
