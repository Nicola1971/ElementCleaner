<?php
/**
 * ElementCleaner 1.0.0 for Evolution CMS 1.4.x, 3.1 and 3.5 (PHP 7.4 or later)
 *
 * Included by the module code (install/assets/modules/ElementCleaner.tpl)
 * inside evalModule(): the module properties are local variables.
 *
 * @author  Nicola Lambathakis http://www.tattoocms.it/
 * @license GPL
 */
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true) {
    die('<b>INCLUDE_ORDERING_ERROR</b><br /><br />Please use the EVO Content Manager instead of accessing this file directly.');
}
if (!isset($modx) || !is_object($modx)) {
    $modx = function_exists('evo') ? evo() : evolutionCMS();
}
$ecBase = rtrim(str_replace('\\', '/', MODX_BASE_PATH), '/') . '/';
$ecPath = $ecBase . 'assets/modules/elementcleaner/';
require_once $ecPath . 'includes/functions.php';
require_once $ecPath . 'classes/ElementCleaner.php';
require_once $ecPath . 'classes/ElementCleanerUsage.php';
require_once $ecPath . 'classes/ElementCleanerBackups.php';

$ecVersion = '1.0.0';
$ecModuleId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$ecLang = ec_load_lang($ecPath . 'lang/', ec_cfg($modx, 'manager_language', 'english'));
$ecTab = isset($_GET['ec_tab']) && in_array($_GET['ec_tab'], array('clean', 'backups', 'help'), true) ? $_GET['ec_tab'] : 'clean';
$ecUrl = 'index.php?a=112&id=' . $ecModuleId;
// Evo 3.5.8+: every request to a=112 (GET too) must carry the manager CSRF token
if (defined('EVO_CORE_PATH') && function_exists('csrf_token') && csrf_token()) {
    $ecUrl .= '&_token=' . rawurlencode(csrf_token());
}

$ecCleaner = new ElementCleaner($modx, $ecModuleId);
$ecTypes = $ecCleaner->allowedTypes();
if (!count($ecTypes)) {
    return ec_page($modx, $ecLang, '', array(array('alert', ec_h($ecLang['no_permission']))), $ecVersion, $ecUrl, $ecTab);
}

$ecDir = ec_resolve_dir(isset($backup_dir) ? $backup_dir : '', $ecBase, '_elementcleaner_backups/');
$ecBackups = new ElementCleanerBackups($ecDir, $ecBase);
$ecDirError = $ecBackups->prepare();

// messages saved before the redirect (POST -> redirect -> GET)
$ecMessages = isset($_SESSION['elementcleaner_messages']) ? (array)$_SESSION['elementcleaner_messages'] : array();
unset($_SESSION['elementcleaner_messages']);
if (empty($_SESSION['elementcleaner_token'])) {
    $_SESSION['elementcleaner_token'] = ec_random(16);
}
$ecToken = $_SESSION['elementcleaner_token'];
// the 1.4 installer does not read @icon: the module sets its own icon while it has none
if ($ecModuleId > 0) {
    $ecIcon = $ecCleaner->rows('icon', 'site_modules', 'id=' . $ecModuleId);
    if (isset($ecIcon[0]) && trim((string)$ecIcon[0]['icon']) === '') {
        $modx->db->update(array('icon' => 'fa fa-eraser'), $modx->getFullTableName('site_modules'), 'id=' . $ecModuleId);
    }
}
$ecCounts = function (array $counts) use ($ecLang) {
    $out = array();
    foreach (array_filter($counts) as $type => $n) {
        $out[] = $ecLang['type_' . $type] . ': ' . $n;
    }
    return implode(', ', $out);
};

// ------------------------------------------------------------------ actions (POST)
$ecDo = isset($_POST['ec_do']) ? (string)$_POST['ec_do'] : '';
$ecConfirm = null;
if ($ecDo !== '') {
    if (!isset($_POST['ec_token']) || !is_string($_POST['ec_token']) || !hash_equals($ecToken, $_POST['ec_token'])) {
        $_SESSION['elementcleaner_messages'] = array(array('alert', ec_h($ecLang['invalid_request'])));
        ec_redirect($ecUrl);
    }
    @set_time_limit(0);
    $msg = array();
    $file = isset($_POST['ec_file']) ? (string)$_POST['ec_file'] : '';

    if ($ecDo === 'confirm' || $ecDo === 'delete') {
        $sel = ec_parse_selection(isset($_POST['ec_sel']) ? $_POST['ec_sel'] : '', array_merge($ecTypes, array('categories')));
        $catIds = isset($sel['categories']) ? $sel['categories'] : array();
        unset($sel['categories']);
        $elements = $ecCleaner->elements($ecTypes);
        $sel = $ecCleaner->deletable($sel, $elements);
        // selected categories: only the empty ones; the others go when they become empty
        $catIds = array_intersect($catIds, $ecCleaner->emptyCategories());
        if (!count($sel) && !count($catIds)) {
            $msg[] = array('alert', ec_h($ecLang['nothing_selected']));
        } elseif ($ecDo === 'confirm') {
            $usage = new ElementCleanerUsage($ecCleaner, $ecBase);
            $ecConfirm = array('sel' => $sel, 'cats' => $catIds, 'elements' => $elements, 'usage' => $usage->run(),
                'values' => $ecCleaner->tvValues(isset($sel['tvs']) ? $sel['tvs'] : array()));
        } else {
            $counts = array();
            $list = array();
            foreach ($sel as $type => $ids) {
                $counts[$type] = count($ids);
                $names = array();
                foreach ($ids as $id) {
                    $names[] = $elements[$type][$id]['name'];
                    $catIds[] = $elements[$type][$id]['category'];
                }
                $list[] = '<b>' . ec_h($ecLang['type_' . $type]) . '</b>: ' . ec_h(implode(', ', $names));
            }
            $emptied = !empty($_POST['ec_empty_cats']);
            $backup = '';
            if (!empty($_POST['ec_backup'])) {
                $backup = $ecDirError === '' ? $ecBackups->save($ecCleaner->backupData($sel, $catIds)) : false;
            }
            if ($backup === false) {
                // no backup, no deletion
                $msg[] = array('alert', ec_h($ecLang['backup_failed']));
            } else {
                $ecCleaner->delete($sel);
                $explicit = isset($_POST['ec_sel']) ? ec_parse_selection($_POST['ec_sel'], array('categories')) : array();
                if (!$emptied) {
                    $catIds = isset($explicit['categories']) ? $explicit['categories'] : array();
                }
                $cats = $ecCleaner->deleteCategories($catIds);
                $counts['categories'] = count($cats);
                if (count($cats)) {
                    $list[] = '<b>' . ec_h($ecLang['type_categories']) . '</b>: ' . ec_h(implode(', ', $cats));
                }
                $modx->clearCache('full');
                $modx->logEvent(0, 1, ec_h($ecLang['deleted']) . '<br />' . implode('<br />', $list) . ($backup ? '<br />Backup: ' . $backup : ''), 'ElementCleaner');
                $msg[] = array('success', '<b>' . ec_h($ecLang['deleted']) . '</b> ' . ec_h($ecCounts($counts))
                    . ($backup ? '<br />' . ec_h($ecLang['backup_saved']) . ' <a href="' . ec_h($ecUrl . '&ec_tab=backups') . '">' . ec_h($ecLang['tab_backups']) . '</a>' : ''));
            }
        }
    } elseif ($ecDo === 'restore') {
        $ecTab = 'backups';
        $data = $ecBackups->load($file);
        if (!$data) {
            $msg[] = array('alert', ec_h($ecLang['invalid_file']));
        } else {
            $res = $ecCleaner->restore($data);
            $modx->clearCache('full');
            $counts = array_map('count', $res['restored']);
            $modx->logEvent(0, 1, ec_h($ecLang['restored'] . ' ' . $ecCounts($counts) . ' (' . $file . ')'), 'ElementCleaner');
            $msg[] = count($counts)
                ? array('success', '<b>' . ec_h($ecLang['restored']) . '</b> ' . ec_h($ecCounts($counts)))
                : array('warning', ec_h($ecLang['restored_none']));
            if (count($res['skipped'])) {
                $msg[] = array('warning', ec_h($ecLang['restore_skipped']) . ' ' . ec_h(implode(', ', $res['skipped'])));
            }
        }
    } elseif ($ecDo === 'download') {
        $path = $ecBackups->file($file);
        if ($path) {
            ec_end_buffers();
            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="' . $file . '"');
            header('Content-Length: ' . filesize($path));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
            readfile($path);
            exit;
        }
        $ecTab = 'backups';
        $msg[] = array('alert', ec_h($ecLang['invalid_file']));
    } elseif ($ecDo === 'remove') {
        $ecTab = 'backups';
        $path = $ecBackups->file($file);
        $msg[] = $path && @unlink($path) ? array('success', ec_h($ecLang['backup_removed'])) : array('alert', ec_h($ecLang['invalid_file']));
    }
    if ($ecConfirm === null) {
        $_SESSION['elementcleaner_messages'] = $msg;
        ec_redirect($ecUrl . '&ec_tab=' . $ecTab);
    }
}

// ------------------------------------------------------------------ page
if ($ecDirError !== '') {
    $ecMessages[] = array('alert', ec_h($ecLang[$ecDirError]) . ': <b>' . ec_h($ecDir) . '</b>');
}
ob_start();
include $ecPath . 'includes/' . ($ecConfirm !== null ? 'confirm' : $ecTab) . '.view.php';
$ecBody = ob_get_clean();

return ec_page($modx, $ecLang, $ecBody, $ecMessages, $ecVersion, $ecUrl, $ecTab);
