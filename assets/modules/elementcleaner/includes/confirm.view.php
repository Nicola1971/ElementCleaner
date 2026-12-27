<?php if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true) { die('No direct access'); }
$ecCats = $ecCleaner->categories();
$ecSel = $ecConfirm['sel'];
$ecUsage = $ecConfirm['usage'];
// elements something else still calls start unticked
$ecKeep = $ecUsage->toKeep($ecSel);
$ecTicked = array();
$ecN = 0;
$ecWarn = 0;
foreach ($ecSel as $type => $ids) {
    $keep = isset($ecKeep[$type]) ? $ecKeep[$type] : array();
    $ecTicked[$type] = array_diff_key($ids, $keep);
    $ecN += count($ecTicked[$type]);
    $ecWarn += count($keep);
    // the ones with a warning first
    $ecSel[$type] = $keep + $ids;
}
if (count($ecConfirm['cats'])) {
    $ecTicked['categories'] = $ecConfirm['cats'];
    $ecN += count($ecConfirm['cats']);
} ?>
<form method="post" action="<?= ec_h($ecUrl) ?>" id="ecConfirm">
<input type="hidden" name="ec_do" value="delete" />
<input type="hidden" name="ec_token" value="<?= ec_h($ecToken) ?>" />
<input type="hidden" name="ec_sel" value="<?= ec_h(ec_pack_selection($ecTicked)) ?>" />
<div class="ec-card">
    <h2 id="ecTitle" data-text="<?= ec_h($ecLang['confirm_title']) ?>"><?= ec_h(ec_ph($ecLang['confirm_title'], array('n' => $ecN))) ?></h2>
    <div class="ec-warnbox" id="ecWarnBox"<?= $ecWarn ? '' : ' hidden' ?>>
        <i class="fa fa-exclamation-triangle"></i>
        <span id="ecWarnText" data-text="<?= ec_h($ecLang['confirm_used']) ?>"><?= ec_h(ec_ph($ecLang['confirm_used'], array('n' => $ecWarn))) ?></span>
        <span class="ec-links"><a href="#" id="ecTickWarned"><?= ec_h($ecLang['tick_warned']) ?></a> <a href="#" id="ecUntickWarned"><?= ec_h($ecLang['untick_warned']) ?></a></span>
    </div>
    <label class="ec-check-label"><input type="checkbox" name="ec_backup" value="1"<?= $ecDirError === '' ? ' checked' : ' disabled' ?> /> <?= ec_h($ecLang['do_backup']) ?></label>
    <?php if (count($ecSel) && $ecCleaner->canCategories()) { ?><label class="ec-check-label"><input type="checkbox" name="ec_empty_cats" value="1" checked /> <?= ec_h($ecLang['do_empty_cats']) ?></label><?php } ?>
    <p class="ec-note"><?= ec_h($ecLang['files_note']) ?></p>
    <div class="ec-buttons">
        <button type="submit" class="btn btn-danger" id="ecGo"<?= $ecN ? '' : ' disabled' ?>><i class="fa fa-trash"></i> <span><?= ec_h($ecLang['delete_now']) ?> (<span id="ecGoN"><?= $ecN ?></span>)</span></button>
        <a class="btn btn-secondary" href="<?= ec_h($ecUrl) ?>" id="ecBack"><?= ec_h($ecLang['cancel']) ?></a>
    </div>
</div>
<div class="ec-card">
<?php foreach ($ecSel as $type => $ids) { ?>
<div class="ec-group">
    <h3><input type="checkbox" class="ec-group-check" aria-label="<?= ec_h($ecLang['type_' . $type]) ?>" /> <?= ec_icon($type) ?> <?= ec_h($ecLang['type_' . $type]) ?> <span class="ec-count ec-group-n"><?= count($ecTicked[$type]) . '/' . count($ids) ?></span></h3>
    <div class="table-responsive"><table class="ec-table">
    <?php foreach ($ids as $id) {
        $el = $ecConfirm['elements'][$type][$id];
        $on = isset($ecTicked[$type][$id]);
        // callers outside the selection never change, the others count while they are not ticked
        $out = array();
        $in = array();
        foreach ($ecUsage->usedBy($type, $id) as $key => $s) {
            list($t, $i) = explode(':', $key, 2);
            if (isset($ecSel[$t][$i])) {
                $in[$key] = $ecLang['one_' . $s[0]] . ' ' . $s[1];
            } else {
                $out[] = $ecLang['one_' . $s[0]] . ' ' . $s[1];
            }
        } ?>
    <tr class="ec-item<?= $on ? '' : ' ec-warned' ?>" data-key="<?= $type . ':' . $id ?>" data-name="<?= ec_h($el['name']) ?>" data-out="<?= count($out) ?>">
        <td class="ec-c"><input type="checkbox" class="ec-tick" id="ec-<?= $type . '-' . $id ?>" value="<?= $id ?>"<?= $on ? ' checked' : '' ?> autocomplete="off" /></td>
        <td class="ec-name"><label for="ec-<?= $type . '-' . $id ?>"><?= ec_h($el['name']) ?></label> <span class="ec-info">(<?= $id ?>)</span>
            <?php if (($type === 'plugins' || $type === 'modules') && !$el['disabled']) { ?><span class="ec-badge ec-ok"><?= ec_h($ecLang['is_active']) ?></span><?php } ?></td>
        <td><?= ec_h(isset($ecCats[$el['category']]) ? $ecCats[$el['category']] : $ecLang['uncategorized']) ?></td>
        <td><?php if (count($out) || count($in)) { ?><div class="ec-by"<?= $on ? ' hidden' : '' ?>><i class="fa fa-exclamation-triangle"></i> <?= ec_h($ecLang['used_by']) ?>
                <?php if (count($out)) { ?><span class="ec-ref"><?= ec_h(implode(', ', array_slice($out, 0, 5))) . (count($out) > 5 ? ' +' . (count($out) - 5) : '') ?></span><?php } ?>
                <?php foreach ($in as $key => $label) { list($t, $i) = explode(':', $key, 2); ?><span class="ec-ref" data-ref="<?= ec_h($key) ?>"<?= isset($ecTicked[$t][$i]) ? ' hidden' : '' ?>><?= ec_h($label) ?></span> <?php } ?></div><?php } ?>
            <?php if ($type === 'tvs' && isset($ecConfirm['values'][$id])) { ?><small><?= ec_h(ec_ph($ecLang['tv_values'], array('n' => $ecConfirm['values'][$id]))) ?></small><?php } ?></td>
    </tr>
    <?php } ?>
    </table></div>
</div>
<?php }
if (count($ecConfirm['cats'])) { ?>
<div class="ec-group">
    <h3><input type="checkbox" class="ec-group-check" aria-label="<?= ec_h($ecLang['empty_categories']) ?>" /> <?= ec_icon('categories') ?> <?= ec_h($ecLang['empty_categories']) ?> <span class="ec-count ec-group-n"><?= count($ecConfirm['cats']) . '/' . count($ecConfirm['cats']) ?></span></h3>
    <div class="table-responsive"><table class="ec-table">
    <?php foreach ($ecConfirm['cats'] as $id) { ?>
    <tr class="ec-item" data-key="categories:<?= $id ?>" data-name="<?= ec_h($ecCats[$id]) ?>" data-out="0">
        <td class="ec-c"><input type="checkbox" class="ec-tick" id="ec-categories-<?= $id ?>" value="<?= $id ?>" checked autocomplete="off" /></td>
        <td><label for="ec-categories-<?= $id ?>"><?= ec_h($ecCats[$id]) ?></label></td>
    </tr>
    <?php } ?>
    </table></div>
</div>
<?php } ?>
</div>
</form>
