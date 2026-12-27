<?php if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true) { die('No direct access'); }
$ecElements = $ecCleaner->elements($ecTypes);
$ecCats = $ecCleaner->categories();
$ecCheck = !empty($_GET['ec_usage']);
$ecUsage = null;
if ($ecCheck) {
    @set_time_limit(0);
    $ecUsage = new ElementCleanerUsage($ecCleaner, $ecBase);
    $ecUsage->run();
}
$ecByCat = array();
$ecTotal = 0;
foreach ($ecElements as $type => $list) {
    $ecTotal += count($list);
    foreach ($list as $el) {
        $ecByCat[isset($ecCats[$el['category']]) ? $el['category'] : 0][$type][] = $el;
    }
}
$ecOrder = array();
foreach (array_intersect_key($ecCats, $ecByCat) as $id => $name) {
    $ecOrder[$id] = $name;
}
natcasesort($ecOrder);
if (isset($ecByCat[0])) {
    $ecOrder[0] = $ecLang['uncategorized'];
}
$ecEmpty = $ecCleaner->canCategories() ? $ecCleaner->emptyCategories() : array();
?>
<form id="ecForm" method="post" action="<?= ec_h($ecUrl) ?>">
    <input type="hidden" name="ec_do" value="confirm" />
    <input type="hidden" name="ec_sel" value="" />
    <input type="hidden" name="ec_token" value="<?= ec_h($ecToken) ?>" />
</form>
<div class="ec-card" id="ecFilters">
    <div class="ec-filters">
        <div class="ec-field ec-wide">
            <label for="ecSearch"><?= ec_h($ecLang['f_name']) ?></label>
            <div class="ec-pair">
                <select id="ecMode" class="form-control" aria-label="<?= ec_h($ecLang['f_name']) ?>">
                    <?php foreach (array('contains', 'starts', 'ends', 'exact') as $m) { ?><option value="<?= $m ?>"><?= ec_h($ecLang['m_' . $m]) ?></option><?php } ?>
                </select>
                <input type="search" id="ecSearch" class="form-control" placeholder="<?= ec_h($ecLang['f_search']) ?>" />
            </div>
            <label class="ec-check-label"><input type="checkbox" id="ecDesc" /> <?= ec_h($ecLang['f_desc']) ?></label>
        </div>
        <div class="ec-field">
            <label for="ecCat"><?= ec_h($ecLang['f_category']) ?></label>
            <select id="ecCat" class="form-control"><option value=""><?= ec_h($ecLang['all']) ?></option>
            <?php foreach ($ecOrder as $id => $name) { ?><option value="<?= $id ?>"><?= ec_h($name) ?></option><?php } ?></select>
        </div>
        <div class="ec-field">
            <label for="ecStatus"><?= ec_h($ecLang['f_status']) ?></label>
            <select id="ecStatus" class="form-control"><option value=""><?= ec_h($ecLang['all']) ?></option>
                <option value="0"><?= ec_h($ecLang['active']) ?></option><option value="1"><?= ec_h($ecLang['disabled']) ?></option></select>
        </div>
        <div class="ec-field">
            <label for="ecDate"><?= ec_h($ecLang['f_date']) ?></label>
            <input type="date" id="ecDate" class="form-control" />
            <label class="ec-check-label" id="ecNoDateBox" hidden><input type="checkbox" id="ecNoDate" checked /> <?= ec_h($ecLang['f_nodate']) ?></label>
        </div>
        <div class="ec-field">
            <?php if ($ecUsage) { ?>
            <label for="ecUsage"><?= ec_h($ecLang['f_usage']) ?></label>
            <select id="ecUsage" class="form-control"><option value=""><?= ec_h($ecLang['all']) ?></option>
                <option value="unused"><?= ec_h($ecLang['unused']) ?></option><option value="used"><?= ec_h($ecLang['used']) ?></option></select>
            <?php } else { ?>
            <span class="ec-label"><?= ec_h($ecLang['f_usage']) ?></span>
            <a class="btn btn-primary" href="<?= ec_h($ecUrl . '&ec_usage=1') ?>" title="<?= ec_h($ecLang['check_usage_help']) ?>"><i class="fa fa-search"></i> <?= ec_h($ecLang['check_usage']) ?></a>
            <?php } ?>
        </div>
        <div class="ec-field">
            <span class="ec-label">&nbsp;</span>
            <a class="btn btn-secondary" href="#" id="ecReset"><?= ec_h($ecLang['reset']) ?></a>
        </div>
    </div>
    <?php if ($ecUsage) { ?><p class="ec-note"><i class="fa fa-info-circle"></i> <?= ec_h($ecLang['usage_note']) ?></p><?php } ?>
</div>

<div class="ec-card">
    <div class="ec-types" id="ecTypes">
        <?php foreach ($ecTypes as $type) { ?>
        <label class="ec-dot ec-t-<?= $type ?>"><input type="checkbox" value="<?= $type ?>" checked /> <?= ec_h($ecLang['type_' . $type]) ?> <span class="ec-count"><?= count($ecElements[$type]) ?></span></label>
        <?php } ?>
        <span class="ec-right"><a href="#" id="ecExpand"><i class="fa fa-plus-square-o"></i> <?= ec_h($ecLang['expand_all']) ?></a>
        <a href="#" id="ecCollapse"><i class="fa fa-minus-square-o"></i> <?= ec_h($ecLang['collapse_all']) ?></a></span>
    </div>
    <div class="ec-bar">
        <a class="btn btn-secondary" href="#" id="ecAll"><i class="fa fa-check-square-o"></i> <?= ec_h($ecLang['select_shown']) ?></a>
        <a class="btn btn-secondary" href="#" id="ecNone"><i class="fa fa-square-o"></i> <?= ec_h($ecLang['select_none']) ?></a>
        <span><?= ec_h($ecLang['shown']) ?>: <b id="ecShown"><?= $ecTotal ?></b> / <?= $ecTotal ?></span>
        <span class="ec-right"><span id="ecHidden" class="ec-badge" hidden data-text="<?= ec_h($ecLang['hidden_selected']) ?>"></span>
        <a class="btn btn-danger disabled" href="#" id="ecDelete"><i class="fa fa-trash"></i> <span><?= ec_h($ecLang['delete_selected']) ?> (<span id="ecSelected">0</span>)</span></a></span>
    </div>
    <?php foreach ($ecOrder as $catId => $catName) { ?>
    <div class="ec-cat ec-closed" data-cat="<?= $catId ?>">
        <div class="ec-cat-head">
            <button type="button" class="ec-arrow" aria-expanded="false" aria-label="<?= ec_h($catName) ?>"><i class="fa fa-angle-right fa-fw"></i></button>
            <input type="checkbox" class="ec-cat-check" title="<?= ec_h($ecLang['select_category']) ?>" aria-label="<?= ec_h($ecLang['select_category'] . ': ' . $catName) ?>" />
            <span class="ec-cat-name"><i class="fa fa-folder-o"></i> <b><?= ec_h($catName) ?></b></span>
            <span class="ec-count ec-cat-n">0/<?= array_sum(array_map('count', $ecByCat[$catId])) ?></span>
        </div>
        <div class="ec-cat-body">
        <?php foreach ($ecByCat[$catId] as $type => $list) { ?>
            <div class="ec-type">
                <div class="ec-type-title"><?= ec_icon($type) ?> <?= ec_h($ecLang['type_' . $type]) ?></div>
                <ul>
                <?php foreach ($list as $el) {
                    $state = $ecUsage ? $ecUsage->state($type, $el['id']) : '';
                    $by = $ecUsage ? array_values($ecUsage->usedBy($type, $el['id'])) : array();
                    $desc = trim(strip_tags($el['description']));
                    $htmlId = 'ec-' . $type . '-' . $el['id']; ?>
                    <li class="ec-el" data-type="<?= $type ?>" data-name="<?= ec_h($el['name']) ?>" data-desc="<?= ec_h($desc) ?>" data-off="<?= $el['disabled'] === null ? '' : ($el['disabled'] ? 1 : 0) ?>" data-date="<?= $el['date'] ? date('Y-m-d', $el['date']) : '' ?>" data-usage="<?= $state ?>">
                        <?php if ($el['blocked'] === '') { ?><input type="checkbox" class="ec-check" id="<?= $htmlId ?>" value="<?= $el['id'] ?>" />
                        <label for="<?= $htmlId ?>"><?= ec_h($el['name']) ?></label><?php } else { ?><i class="fa fa-lock ec-lock"></i>
                        <span><?= ec_h($el['name']) ?></span><?php } ?> <span class="ec-info">(<?= $el['id'] ?>)</span>
                        <a href="index.php?a=<?= ElementCleaner::$types[$type]['edit'] ?>&amp;id=<?= $el['id'] ?>" target="main" title="<?= ec_h($ecLang['open']) ?>" aria-label="<?= ec_h($ecLang['open'] . ': ' . $el['name']) ?>"><i class="fa fa-pencil"></i></a>
                        <?php if ($el['disabled']) { ?><span class="ec-badge"><?= ec_h($ecLang['is_disabled']) ?></span><?php } ?>
                        <?php if ($el['blocked'] !== '') { ?><span class="ec-badge ec-ok"><?= ec_h(ec_ph($ecLang[$el['blocked']], array('n' => $el['docs']))) ?></span><?php } ?>
                        <?php if ($state === 'unused') { ?><span class="ec-badge"><?= ec_h($ecLang['unused']) ?></span><?php } ?>
                        <?php if ($desc !== '' || $el['date']) { ?><small><?= ($el['date'] ? date('d/m/Y', $el['date']) : '') . ($el['date'] && $desc !== '' ? ' &middot; ' : '') . ec_h($desc) ?></small><?php } ?>
                        <?php if (count($by)) { ?><small><?= ec_h($ecLang['used_by']) ?> <?= ec_h(implode(', ', array_map(function ($s) use ($ecLang) { return $ecLang['one_' . $s[0]] . ' ' . $s[1]; }, array_slice($by, 0, 3)))) . (count($by) > 3 ? ' +' . (count($by) - 3) : '') ?></small><?php } ?>
                    </li>
                <?php } ?>
                </ul>
            </div>
        <?php } ?>
        </div>
    </div>
    <?php } ?>
    <p class="ec-empty-text" id="ecNoMatch" hidden><?= ec_h($ecLang['no_match']) ?></p>
    <?php if (count($ecEmpty)) { ?>
    <div class="ec-emptycats">
        <b><i class="fa fa-folder-open-o"></i> <?= ec_h($ecLang['empty_categories']) ?></b> <span class="ec-count"><?= count($ecEmpty) ?></span>
        <div class="ec-emptylist"><?php foreach ($ecEmpty as $id) { ?><label><input type="checkbox" class="ec-emptycat" value="<?= $id ?>" /> <?= ec_h($ecCats[$id]) ?></label><?php } ?></div>
    </div>
    <?php } ?>
</div>
