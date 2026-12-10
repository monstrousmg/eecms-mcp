<?php
defined('BASEPATH') || exit;
$esc = static function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$action = $esc(ee('CP/URL')->make('addons/settings/mmg_eecms/release-updates')->compile());
?>
<p>Releases come from <a href="https://github.com/monstrousmg/eecms-mcp/releases">Monstrous Media Group’s GitHub repository</a>.</p>
<?php if ($error !== null): ?><p role="alert"><?= $esc($error) ?></p><?php endif ?>
<?php if ($state['message'] !== null): ?><p role="status"><?= $esc($state['message']) ?></p><?php endif ?>
<?php if ($state['checked'] > 0): ?><p>Last check <?= $esc(gmdate('Y-m-d H:i', (int) $state['checked'])) ?> UTC</p><?php endif ?>
<?php if (!$ready): ?><p>Configure the server’s read-only GitHub credential and PHP cURL, OpenSSL, and Zip support to check for releases.</p><?php endif ?>
<form method="post" action="<?= $action ?>">
    <input type="hidden" name="csrf_token" value="<?= $esc(CSRF_TOKEN) ?>">
    <button class="button" type="submit" name="operation" value="check"<?= $ready ? '' : ' disabled' ?>>Check now</button>
    <?php if ($ready && $state['available'] !== null): ?>
        <button class="button" type="submit" name="operation" value="install">Install <?= $esc($state['available']) ?></button>
    <?php endif ?>
</form>
<form method="post" action="<?= $action ?>">
    <input type="hidden" name="csrf_token" value="<?= $esc(CSRF_TOKEN) ?>">
    <label><input type="checkbox" name="automatic" value="y"<?= $state['automatic'] ? ' checked' : '' ?>> Automatically install signed compatible releases</label>
    <button class="button" type="submit" name="operation" value="configure">Save setting</button>
</form>
<p>Checks run at most daily when this screen opens or the EE scheduler command runs. Automatic installation is off by default.</p>
