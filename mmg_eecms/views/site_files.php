<?php
defined('BASEPATH') || exit;
$esc = static function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$url = static function (array $params = []) { return ee('CP/URL')->make('addons/settings/mmg_eecms/site-files', $params)->compile(); };
$parent = dirname($path);
$parent = $parent === '.' ? '' : $parent;
$base = ['root' => $root, 'path' => $path];
?>
<nav aria-label="Site file roots">
    <?php foreach ($roots as $name): ?>
        <a href="<?= $esc($url(['root' => $name])) ?>"<?= $name === $root ? ' aria-current="page"' : '' ?>><?= $esc($name) ?></a>
    <?php endforeach ?>
</nav>
<?php if ($notice !== null): ?><p role="status"><?= $esc($notice) ?></p><?php endif ?>
<?php if ($error !== null): ?><p role="alert"><?= $esc($error) ?></p><?php endif ?>
<?php if ($listing !== null): ?>
    <h2><?= $esc($root . ':/' . $path) ?></h2>
    <?php if ($path !== ''): ?><p><a href="<?= $esc($url(['root' => $root, 'path' => $parent])) ?>">Up one level</a></p><?php endif ?>
    <table>
        <thead><tr><th>Name</th><th>Type</th><th>Bytes</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($listing['items'] as $item): ?>
            <tr>
                <td><a href="<?= $esc($item['directory'] ? $url(['root' => $root, 'path' => $item['path']]) : $url($base + ['file' => $item['path']])) ?>"><?= $esc($item['name']) ?></a></td>
                <td><?= $item['directory'] ? 'Folder' : 'File' ?></td>
                <td><?= $esc($item['bytes']) ?></td>
                <td><?php if (!$item['directory']): ?><a href="<?= $esc(ee('CP/URL')->make('addons/settings/mmg_eecms/download-site-file', ['root' => $root, 'file' => $item['path']])->compile()) ?>">Download</a><?php endif ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($offset > 0): ?><a href="<?= $esc($url($base + ['offset' => max(0, $offset - 100)])) ?>">Previous</a><?php endif ?>
    <?php if ($listing['next_offset'] !== null): ?><a href="<?= $esc($url($base + ['offset' => $listing['next_offset']])) ?>">Next</a><?php endif ?>
    <h3>New folder or text file</h3>
    <form action="<?= $esc($url($base)) ?>" method="post">
        <input type="hidden" name="csrf_token" value="<?= $esc(CSRF_TOKEN) ?>">
        <input type="hidden" name="expected" value="">
        <label>Path from this root <input type="text" name="target" value="<?= $esc($path === '' ? '' : $path . '/') ?>" required></label>
        <label>New file contents <textarea name="text" rows="4" cols="65"></textarea></label>
        <button class="button" type="submit" name="operation" value="mkdir">Create folder</button>
        <button class="button" type="submit" name="operation" value="save">Create file</button>
    </form>
    <h3>Upload a text file</h3>
    <form action="<?= $esc($url($base)) ?>" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $esc(CSRF_TOKEN) ?>">
        <input type="hidden" name="target" value="">
        <label>File <input type="file" name="upload" required></label>
        <button class="button" type="submit" name="operation" value="upload">Upload</button>
    </form>
<?php endif ?>

<?php if ($editor !== null): ?>
    <h2><?= $esc($editor['path']) ?></h2>
    <form action="<?= $esc($url($base)) ?>" method="post">
        <input type="hidden" name="csrf_token" value="<?= $esc(CSRF_TOKEN) ?>">
        <input type="hidden" name="target" value="<?= $esc($editor['path']) ?>">
        <input type="hidden" name="expected" value="<?= $esc($editor['sha256']) ?>">
        <label>File contents
            <textarea name="text" rows="23" cols="100" spellcheck="false"<?= $editor['editable'] ? '' : ' readonly' ?>><?= $esc($editor['text']) ?></textarea>
        </label>
        <?php if ($editor['editable']): ?><button class="button" type="submit" name="operation" value="save">Save file</button><?php endif ?>
    </form>
    <?php if ($editor['editable']): ?>
        <form action="<?= $esc($url($base)) ?>" method="post">
            <input type="hidden" name="csrf_token" value="<?= $esc(CSRF_TOKEN) ?>">
            <input type="hidden" name="source" value="<?= $esc($editor['path']) ?>">
            <input type="hidden" name="expected" value="<?= $esc($editor['sha256']) ?>">
            <label>Destination path from this root <input type="text" name="target" required></label>
            <button class="button" type="submit" name="operation" value="copy">Copy</button>
            <button class="button" type="submit" name="operation" value="move">Move or rename</button>
        </form>
    <?php endif ?>
<?php endif ?>
