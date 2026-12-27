<?php if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true) { die('No direct access'); }
$ecList = $ecBackups->all(); ?>
<div class="ec-card">
<p><?= ec_h($ecLang['backups_intro']) ?> <?= ec_h($ecLang['folder']) ?>: <b><?= ec_h(strpos($ecDir, $ecBase) === 0 ? substr($ecDir, strlen($ecBase)) : $ecDir) ?></b></p>
<?php if (!count($ecList)) { ?><p class="ec-empty-text"><?= ec_h($ecLang['no_backups']) ?></p><?php } else { ?>
<div class="table-responsive"><table class="ec-table ec-backups">
<?php foreach ($ecList as $b) { ?>
<tr>
    <td><b><?= $b['valid'] ? date('d/m/Y H:i', $b['date']) : ec_h($b['name']) ?></b> <small><?= ec_h($b['user']) ?></small></td>
    <td><?= $b['valid'] ? ec_h($ecCounts($b['counts'] + array('categories' => count($b['counts']) ? 0 : $b['categories']))) : ec_h($ecLang['invalid_file']) ?></td>
    <td><?= ec_size($b['size']) ?></td>
    <td class="ec-actions"><?php foreach (array('restore' => 'fa-undo', 'download' => 'fa-download', 'remove' => 'fa-trash') as $do => $icon) { if ($do === 'restore' && !$b['valid']) { continue; } ?>
        <form method="post" action="<?= ec_h($ecUrl) ?>"<?= $do === 'remove' ? ' data-ask="' . ec_h($ecLang['ask_remove']) . '"' : '' ?>>
            <input type="hidden" name="ec_do" value="<?= $do ?>" /><input type="hidden" name="ec_token" value="<?= ec_h($ecToken) ?>" /><input type="hidden" name="ec_file" value="<?= ec_h($b['name']) ?>" />
            <button type="submit" class="btn btn-sm btn-secondary"><i class="fa <?= $icon ?>"></i> <?= ec_h($ecLang['b_' . $do]) ?></button>
        </form><?php } ?></td>
</tr>
<?php } ?>
</table></div>
<?php } ?>
</div>
