<?php
defined('BASEPATH') || exit;
$esc = static function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$url = static function (array $args = []) { return ee('CP/URL')->make('addons/settings/mmg_eecms/files', $args)->compile(); };
?>
<p><a href="<?= $esc(ee('CP/URL')->make('addons/settings/mmg_eecms')->compile()) ?>">MCP Connections</a></p>
<?php if ($message !== null): ?><p role="status"><?= $esc($message) ?></p><?php endif ?>
<?php if ($error !== null): ?><p role="alert"><?= $esc($error) ?></p><?php endif ?>
<h2>Upload destinations</h2>
<?php if (!$destinations['items']): ?><p>No supported upload destinations on this page.</p><?php endif ?>
<ul>
    <?php foreach ($destinations['items'] as $destination): ?>
        <li><a href="<?= $esc($url(['destination' => $destination['id'], 'destination_offset' => $destinationOffset])) ?>"><?= $esc($destination['name']) ?></a></li>
    <?php endforeach ?>
</ul>
<?php if ($destinationOffset > 0): ?><a href="<?= $esc($url(['destination_offset' => max(0, $destinationOffset - 50)])) ?>">Previous destinations</a><?php endif ?>
<?php if ($destinations['next_offset'] !== null): ?><a href="<?= $esc($url(['destination_offset' => $destinations['next_offset']])) ?>">More destinations</a><?php endif ?>

<?php if ($listing !== null): ?>
    <?php $id = $listing['destination']['id']; ?>
    <h2><?= $esc($listing['destination']['name']) ?></h2>
    <form action="<?= $esc($url(['destination' => $id, 'destination_offset' => $destinationOffset])) ?>" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $esc(CSRF_TOKEN) ?>">
        <label>JPEG, PNG, or WebP up to 4 MiB <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label>
        <button class="button" type="submit">Upload image</button>
    </form>
    <?php if (!$listing['items']): ?><p>No registered files in this destination.</p><?php endif ?>
    <ul>
        <?php foreach ($listing['items'] as $file): ?>
            <li><a href="<?= $esc(ee('CP/URL')->make('files/file/view/' . $file['id'])->compile()) ?>"><?= $esc($file['name']) ?></a> <?= $esc($file['mime_type']) ?></li>
        <?php endforeach ?>
    </ul>
    <?php if ($offset > 0): ?><a href="<?= $esc($url(['destination' => $id, 'destination_offset' => $destinationOffset, 'offset' => max(0, $offset - 50)])) ?>">Previous files</a><?php endif ?>
    <?php if ($listing['next_offset'] !== null): ?><a href="<?= $esc($url(['destination' => $id, 'destination_offset' => $destinationOffset, 'offset' => $listing['next_offset']])) ?>">More files</a><?php endif ?>
<?php endif ?>
