<?php
defined('BASEPATH') || exit;
$escape = static function ($value) { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$json = json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
?>
<link rel="stylesheet" href="<?= $escape($css) ?>">
<div id="mmg-mcp-app" data-settings="<?= $escape($json) ?>">
    <div class="mmg-space-y-4 mmg-py-4" role="status">
        <span class="mmg-sr-only">Loading settings</span>
        <div aria-hidden="true" class="mmg-h-8 mmg-w-64 mmg-animate-pulse mmg-rounded-md mmg-bg-zinc-100"></div>
        <div aria-hidden="true" class="mmg-h-24 mmg-max-w-2xl mmg-animate-pulse mmg-rounded-md mmg-bg-zinc-100"></div>
    </div>
</div>
<script defer src="<?= $escape($js) ?>"></script>
<noscript><?= $fallback ?></noscript>
