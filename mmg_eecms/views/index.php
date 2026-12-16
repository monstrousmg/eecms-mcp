<?php
defined('BASEPATH') || exit;
$esc = static function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
?>
<p><a href="<?= $esc(ee('CP/URL')->make('addons/settings/mmg_eecms/files')->compile()) ?>">EE Media</a></p>
<p><a href="<?= $esc(ee('CP/URL')->make('addons/settings/mmg_eecms/site-files')->compile()) ?>">Site Files</a></p>
<p><a href="<?= $esc(ee('CP/URL')->make('addons/settings/mmg_eecms/release-updates')->compile()) ?>">GitHub Updates</a></p>
<p>Endpoint <code><?= $esc($endpoint) ?></code></p>
<?php if ($error !== null): ?>
    <p role="alert"><?= $esc($error) ?></p>
<?php endif ?>
<?php if ($notice !== null): ?>
    <p role="status"><?= $esc($notice) ?></p>
<?php endif ?>
<?php if ($fresh !== null): ?>
    <p role="status">Copy this bearer token into the client’s secure credential storage. It is shown once.</p>
    <pre><?= $esc($fresh['token']) ?></pre>
<?php endif ?>

<h2>Create a connection</h2>
<form action="<?= $esc($formAction) ?>" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $esc(CSRF_TOKEN) ?>">
    <input type="hidden" name="operation" value="create">
    <label>Label <input type="text" name="label" maxlength="80" required></label>
    <label>Scope
        <select name="scope">
            <option value="read">Read content</option>
            <option value="edit">Read and edit content</option>
            <option value="edit_templates">Read content and edit template source</option>
            <option value="files_read">List and read files</option>
            <option value="files_upload">Upload new images</option>
            <option value="site_files_read">Browse site directories and read supported text files</option>
            <option value="site_files_edit">Browse site directories and edit CSS or text files</option>
            <option value="manage_connections">Manage connections and issue credentials</option>
            <option value="super_admin">Super Admin</option>
        </select>
    </label>
    <p>Super Admin connections are tied to the signed-in ExpressionEngine account.</p>
    <label>Expires in days <input type="number" name="days" min="1" max="365" value="30" required></label>
    <button class="button" type="submit">Create</button>
</form>

<h2>Existing connections</h2>
<table>
    <thead><tr><th>Connection</th><th>Scope</th><th>Expires (UTC)</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr>
            <td><?= $esc($row['label']) ?><br><code><?= $esc($row['id']) ?></code></td>
            <td><?= $esc($row['scope']) ?></td>
            <td><?= $esc(gmdate('Y-m-d H:i', (int) $row['expires_at'])) ?></td>
            <td><?= $row['revoked_at'] !== null ? 'Revoked' : ((int) $row['expires_at'] <= time() ? 'Expired' : 'Active') ?></td>
            <td>
                <?php if ($row['revoked_at'] === null): ?>
                    <form action="<?= $esc($formAction) ?>" method="post">
                        <input type="hidden" name="csrf_token" value="<?= $esc(CSRF_TOKEN) ?>">
                        <input type="hidden" name="connection_id" value="<?= $esc($row['id']) ?>">
                        <label>New expiry in days <input type="number" name="days" min="1" max="365" value="30" required></label>
                        <?php if ($row['scope'] !== 'super_admin' || (int) $row['owner_member_id'] === $memberId): ?>
                            <button class="button" type="submit" name="operation" value="rotate">Rotate</button>
                        <?php endif ?>
                        <button class="button" type="submit" name="operation" value="revoke" formnovalidate>Revoke</button>
                    </form>
                <?php endif ?>
            </td>
        </tr>
    <?php endforeach ?>
    </tbody>
</table>
<?php if ($offset > 0): ?>
    <a href="<?= $esc(ee('CP/URL')->make('addons/settings/mmg_eecms', ['offset' => max(0, $offset - 100)])->compile()) ?>">Previous page</a>
<?php endif ?>
<?php if (count($rows) === 100): ?>
    <a href="<?= $esc(ee('CP/URL')->make('addons/settings/mmg_eecms', ['offset' => $offset + 100])->compile()) ?>">Next page</a>
<?php endif ?>
