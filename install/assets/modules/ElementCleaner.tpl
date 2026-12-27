/**
 * ElementCleaner
 *
 * Bulk removal of old templates, TVs, chunks, snippets, plugins, modules and whole categories, with filters, usage check, backup and restore
 *
 * @category    module
 * @version     1.0.2
 * @author      Nicola Lambathakis
 * @license     http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 * @icon        fa fa-eraser
 * @internal    @shareparams 0
 * @internal    @installset base
 * @internal    @modx_category Admin
 * @internal    @properties &backup_dir=Backup folder (relative to site root or absolute path);string;_elementcleaner_backups/
 * @documentation Requirements: Evolution CMS 1.4 or later (3.1 and 3.5 supported), PHP 7.4 or later. https://www.tattoocms.it/extras/modules/elementcleaner.html
 * @reportissues https://github.com/Nicola1971/ElementCleaner/issues
 * @lastupdate  27/12/2026
 */
return require MODX_BASE_PATH . 'assets/modules/elementcleaner/elementcleaner.module.php';
