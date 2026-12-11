<?php

namespace MMG\ExpressionEngineMcp\Commands;

use ExpressionEngine\Cli\Cli;
use MMG\ExpressionEngineMcp\ReleaseUpdater;

class CommandMmgEecmsReleaseUpdate extends Cli
{
    public $name = 'Check MMG MCP releases';
    public $signature = 'mmg:eecms-release-update';
    public $description = 'Check GitHub for a signed ExpressionEngine MCP release.';
    public $summary = 'Apply a signed compatible release if automatic updates are enabled.';
    public $usage = 'php eecli.php mmg:eecms-release-update';
    public $commandOptions = [];
    protected $options;

    public function handle()
    {
        require_once dirname(__DIR__) . '/ReleaseUpdater.php';
        $updater = new ReleaseUpdater();
        if (!$updater->ready()) {
            $this->info('Enable PHP cURL, OpenSSL, and ZIP support to check for releases.');
            return;
        }
        $state = $updater->run('automatic');
        $this->info($state['message'] ?: 'No release check is due.');
    }
}
