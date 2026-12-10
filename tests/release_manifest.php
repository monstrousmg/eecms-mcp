<?php

require_once __DIR__ . '/../mmg_eecms/ReleaseUpdater.php';

use MMG\ExpressionEngineMcp\ReleaseUpdater;

$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$public = openssl_pkey_get_details($key)['key'];
$manifest = json_encode([
    'repository' => ReleaseUpdater::REPOSITORY,
    'version' => '1.2.3',
    'archive' => 'mmg-eecms-release.zip',
    'sha256' => str_repeat('a', 64),
    'schema_compatible' => true,
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
openssl_sign($manifest, $signature, $key, OPENSSL_ALGO_SHA256);
if (ReleaseUpdater::verifyManifest($manifest, $signature, $public)['version'] !== '1.2.3') {
    throw new RuntimeException('Expected the valid signed release to verify.');
}
$foreign = str_replace(ReleaseUpdater::REPOSITORY, 'other/project', $manifest);
openssl_sign($foreign, $foreignSignature, $key, OPENSSL_ALGO_SHA256);
foreach ([[$manifest . ' ', $signature], [$manifest, str_repeat('x', strlen($signature))], [$foreign, $foreignSignature]] as [$body, $sig]) {
    try {
        ReleaseUpdater::verifyManifest($body, $sig, $public);
    } catch (DomainException $expected) {
        continue;
    }
    throw new RuntimeException('An invalid release manifest was accepted.');
}
echo "Release signature and repository restriction checks passed.\n";
