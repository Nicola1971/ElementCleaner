<?php
/**
 * ElementCleaner - helper functions
 *
 * @author  Nicola Lambathakis http://www.tattoocms.it/
 * @license GPL
 */
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true) {
    die('<b>INCLUDE_ORDERING_ERROR</b><br /><br />Please use the EVO Content Manager instead of accessing this file directly.');
}

function ec_h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ec_cfg($modx, $key, $default = '')
{
    if (method_exists($modx, 'getConfig')) {
        $v = $modx->getConfig($key);
        if ($v !== null && $v !== false) {
            return $v;
        }
    }
    return isset($modx->config[$key]) ? $modx->config[$key] : $default;
}

/**
 * Language strings: english as base, the manager language over it.
 * Evo 1.4 uses names (italian, francais-utf8), Evo 3 uses codes (it, fr).
 */
function ec_load_lang($dir, $language)
{
    $names = array(
        'english' => 'en', 'italian' => 'it', 'german' => 'de', 'spanish' => 'es', 'francais' => 'fr',
        'nederlands' => 'nl', 'russian' => 'ru', 'ukrainian' => 'uk',
    );
    $code = preg_replace('/-utf-?8$/', '', strtolower(trim((string)$language)));
    if (isset($names[$code])) {
        $code = $names[$code];
    }
    $lang = include $dir . 'en.php';
    if ($code !== 'en' && preg_match('/^[a-z]{2}$/', $code) && is_file($dir . $code . '.php')) {
        $lang = array_merge($lang, include $dir . $code . '.php');
    }
    return $lang;
}

/**
 * Replaces {key} placeholders.
 */
function ec_ph($str, array $ph)
{
    foreach ($ph as $k => $v) {
        $str = str_replace('{' . $k . '}', (string)$v, $str);
    }
    return $str;
}

function ec_random($bytes)
{
    return bin2hex(function_exists('random_bytes') ? random_bytes($bytes) : openssl_random_pseudo_bytes($bytes));
}

/**
 * Folder from the module configuration: relative to the site root or absolute.
 */
function ec_resolve_dir($dir, $base, $default)
{
    $dir = trim(str_replace('\\', '/', (string)$dir));
    if ($dir === '') {
        $dir = $default;
    }
    if (!preg_match('#^(/|[A-Za-z]:/)#', $dir)) {
        $dir = $base . ltrim($dir, '/');
    }
    return rtrim($dir, '/') . '/';
}

/**
 * Selection sent by the page: "chunks:1,2|snippets:5".
 */
function ec_parse_selection($str, array $types)
{
    $sel = array();
    foreach (explode('|', (string)$str) as $part) {
        $part = explode(':', $part, 2);
        if (count($part) !== 2 || !in_array($part[0], $types, true)) {
            continue;
        }
        foreach (explode(',', $part[1]) as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $sel[$part[0]][$id] = $id;
            }
        }
    }
    return $sel;
}

function ec_pack_selection(array $sel)
{
    $out = array();
    foreach ($sel as $type => $ids) {
        if (count($ids)) {
            $out[] = $type . ':' . implode(',', $ids);
        }
    }
    return implode('|', $out);
}

function ec_size($bytes)
{
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . ' MB';
    }
    return $bytes >= 1024 ? round($bytes / 1024, 1) . ' KB' : (int)$bytes . ' B';
}

function ec_end_buffers()
{
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
}

function ec_redirect($url)
{
    ec_end_buffers();
    header('Location: ' . $url);
    exit;
}

/** icons of the types, the colors are in the style sheet (same as MakeExtras) */
function ec_icon($type)
{
    $icons = array('templates' => 'fa-newspaper-o', 'tvs' => 'fa-list-alt', 'chunks' => 'fa-th-large', 'snippets' => 'fa-code',
        'plugins' => 'fa-plug', 'modules' => 'fa-cubes', 'categories' => 'fa-folder-o');
    return '<i class="fa ' . $icons[$type] . ' ec-t-' . $type . '" aria-hidden="true"></i>';
}

/**
 * Message box: array(type, html) with type alert|warning|success.
 */
function ec_message(array $m)
{
    return '<div class="ec-msg ec-msg-' . ec_h($m[0]) . '"><button type="button" class="ec-close" onclick="this.parentElement.style.display=\'none\';" aria-label="&times;">&times;</button>' . $m[1] . '</div>';
}

/**
 * Full page of the module.
 */
function ec_page($modx, array $lang, $body, array $messages, $version, $url, $tab)
{
    $theme = preg_replace('/[^A-Za-z0-9_-]/', '', (string)ec_cfg($modx, 'manager_theme', 'default'));
    $assets = (defined('MODX_SITE_URL') ? MODX_SITE_URL : '../') . 'assets/modules/elementcleaner/';
    $dir = dirname(__DIR__) . '/';
    // the date of the files in the URL: an updated module is never served from the browser cache
    $cssV = $version . '-' . @filemtime($dir . 'css/style.css');
    $jsV = $version . '-' . @filemtime($dir . 'js/elementcleaner.js');
    // light / dark mode chosen in the manager: EVO_themeMode on Evo 3.x, MODX_themeMode on 1.4
    $modes = array('', 'lightness', 'light', 'dark', 'darkness');
    $mode = 0;
    foreach (array('EVO_themeMode', 'MODX_themeMode') as $cookie) {
        if (isset($_COOKIE[$cookie]) && (int)$_COOKIE[$cookie] > 0 && (int)$_COOKIE[$cookie] < count($modes)) {
            $mode = (int)$_COOKIE[$cookie];
            break;
        }
    }
    if (!$mode) {
        $mode = (int)ec_cfg($modx, 'manager_theme_mode', 3);
    }
    $class = isset($modes[$mode]) ? $modes[$mode] : '';

    $out = '<!DOCTYPE html>
<html class="' . ec_h($class) . '">
<head>
    <meta charset="UTF-8" />
    <title>ElementCleaner</title>
    <link rel="stylesheet" type="text/css" href="media/style/' . ec_h($theme) . '/style.css" />
    <link rel="stylesheet" type="text/css" href="' . ec_h($assets . 'css/style.css?v=' . $cssV) . '" />
    <script src="' . ec_h($assets . 'js/elementcleaner.js?v=' . $jsV) . '" defer></script>
</head>
<body class="' . ec_h($class) . '">
<h1><i class="fa fa-eraser"></i> ElementCleaner <small>' . ec_h($version) . '</small></h1>
<div id="actions"><div class="btn-group">
    <a class="btn btn-secondary" href="index.php?a=106"><i class="fa fa-times-circle"></i><span>' . ec_h($lang['close']) . '</span></a>
</div></div>';
    foreach ($messages as $m) {
        $out .= ec_message($m);
    }
    // not the .tab-pane of the manager: its script would rebuild the tabs
    $out .= '<div class="sectionBody ec"><nav class="ec-tabs">';
    foreach (array('clean' => 'fa-eraser', 'backups' => 'fa-database', 'help' => 'fa-question-circle') as $t => $icon) {
        $out .= '<a' . ($t === $tab ? ' class="ec-tab-on" aria-current="page"' : '') . ' href="' . ec_h($url . '&ec_tab=' . $t) . '"><i class="fa ' . $icon . '"></i> ' . ec_h($lang['tab_' . $t]) . '</a>';
    }
    $out .= '</nav>';
    return $out . $body . '</div></body></html>';
}
