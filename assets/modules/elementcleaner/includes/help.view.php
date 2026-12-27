<?php if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== true) { die('No direct access'); }
?>
<div class="ec-card">
<ul class="ec-help">
<?php foreach (array('help_filter', 'help_category', 'help_usage', 'help_usage_limits', 'help_blocked', 'help_backup', 'files_note') as $k) { ?><li><?= ec_h($ecLang[$k]) ?></li><?php } ?>
</ul>
</div>
