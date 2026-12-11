<?php

return [
    'author' => 'Monstrous Media Group',
    'name' => 'MMG MCP',
    'description' => 'Private ExpressionEngine MCP connections',
    'version' => '0.4.1',
    'namespace' => 'MMG\\ExpressionEngineMcp',
    'settings_exist' => true,
    'commands' => [
        'mmg:eecms-release-update' => MMG\ExpressionEngineMcp\Commands\CommandMmgEecmsReleaseUpdate::class,
    ],
];
