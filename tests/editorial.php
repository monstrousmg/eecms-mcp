<?php

require_once __DIR__ . '/../mmg_eecms/EditorialText.php';

use MMG\ExpressionEngineMcp\EditorialText;

$cases = [
    ['Team profile', false, true],
    ['<p>New bio <strong>with emphasis</strong></p>', true, true],
    ['<a href="/team">The team</a>', true, true],
    ['<b>Only plain text here</b>', false, false],
    ['<iframe></iframe>', true, false],
    ['<p style="color: red">Styled</p>', true, false],
    ['<a href="data:text/plain,hello">Data URL</a>', true, false],
    ['<p>&lt;em&gt;encoded tags&lt;/em&gt;</p>', true, false],
    ['<p>&#123;template notation&#125;</p>', true, false],
];

foreach ($cases as [$value, $rich, $accept]) {
    try {
        EditorialText::check($value, $rich);
        $allowed = true;
    } catch (DomainException $exception) {
        $allowed = false;
    }

    if ($allowed !== $accept) {
        throw new RuntimeException('Incorrect editorial validation for ' . $value);
    }
}

echo "Editorial text regression cases passed.\n";
