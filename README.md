# ElementCleaner

Module for Evolution CMS that clears out old elements in bulk: the chunks and TVs left behind by a template you no longer use, or the dozens of snippets and modules of a big package you have replaced.

## Features

- **Multiple selection** of templates, TVs, chunks, snippets, plugins and modules, with one checkbox for a whole category.
- **Filters** by name (contains, starts with, ends with, exact, or with an asterisk such as `DocLister_*`), description, type, category, active or disabled status, last change.
- **Usage check**: finds the elements the site no longer calls. A chunk that belongs only to a template without documents is reported as not in use.
- **Summary before deleting**, with a checkbox for each element: those still called by something that stays start unticked, and you decide whether to delete them anyway.
- **Backup and restore**: deleted elements come back with their ids, TV values, template assignments and plugin events.
- **Categories** left empty are deleted too, if you want.
- Templates used by documents and the default template are protected.
- Respects the manager permissions, light and dark themes.
- English, Italian, German, Spanish, French, Dutch, Russian, Ukrainian.

ElementCleaner deletes the elements from the manager, not their files in `assets/`.

## Requirements

- Evolution CMS 1.4.x, 3.1.x or 3.5.x
- PHP 5.6 or later (PHP 8.x supported)

## Installation

Install the zip with Extras.

## Changelog

- 1.0.0: first release

## License

GPL
