<?php

use MMG\ExpressionEngineMcp\Connections;
use MMG\ExpressionEngineMcp\Media;
use MMG\ExpressionEngineMcp\ReleaseUpdater;
use MMG\ExpressionEngineMcp\SiteFiles;

require_once __DIR__ . '/Connections.php';
require_once __DIR__ . '/Media.php';
require_once __DIR__ . '/SiteFiles.php';
require_once __DIR__ . '/ReleaseUpdater.php';

class Mmg_eecms_mcp
{
    public function index()
    {
        $this->authorize();
        $store = new Connections((int) ee()->config->item('site_id'));
        $action = ee('Model')->get('Action')->filter('class', 'Mmg_eecms')->filter('method', 'mcp')->first();
        if (!$action) {
            show_error('The MCP action is missing. Check the add-on installation.');
        }
        $base = rtrim(ee()->functions->fetch_site_index(false, false), '?&');
        $endpoint = $base . (strpos($base, '?') === false ? '?' : '&') . 'ACT=' . $action->getId();
        $memberId = (int) ee()->session->userdata('member_id');
        $fresh = null;
        $error = null;
        $notice = null;
        if (ee('Request')->method() === 'POST') {
            $operation = ee()->input->post('operation');
            $id = ee()->input->post('connection_id');
            $days = filter_var(ee()->input->post('days'), FILTER_VALIDATE_INT);
            try {
                switch ($operation) {
                    case 'create':
                        $label = ee()->input->post('label');
                        $scope = ee()->input->post('scope');
                        if (!is_string($label) || !is_string($scope) || $days === false) {
                            throw new \DomainException('Enter a label, scope, and expiration.');
                        }
                        $fresh = $store->create($label, $scope, $days, $memberId);
                        break;
                    case 'rotate':
                        if ($days === false || !is_string($id)) {
                            throw new \DomainException('Choose a connection and expiration.');
                        }
                        $fresh = $store->rotate($id, $days, true, $memberId);
                        break;
                    case 'revoke':
                        if (!is_string($id)) {
                            throw new \DomainException('Choose a connection.');
                        }
                        $store->revoke($id);
                        $notice = 'Connection revoked.';
                        break;
                    default:
                        throw new \DomainException('Unknown operation.');
                }
            } catch (\DomainException $exception) {
                $error = $exception->getMessage();
            } catch (\Throwable $exception) {
                $error = 'The operation failed. Review the connection list before retrying.';
            }
        }
        $offset = filter_var(ee()->input->get('offset'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 1000000],
        ]);
        $offset = $offset === false ? 0 : $offset;
        $formAction = ee('CP/URL')->make('addons/settings/mmg_eecms');
        return [
            'heading' => 'MCP Connections',
            'body' => $this->dashboard('connections', 'index', [
                'formAction' => $formAction->compile(),
                'endpoint' => $endpoint,
                'memberId' => $memberId,
                'rows' => $store->list($offset),
                'offset' => $offset,
                'fresh' => $fresh,
                'error' => $error,
                'notice' => $notice,
            ]),
        ];
    }

    public function files()
    {
        $this->authorize();
        $manager = new Media((int) ee()->config->item('site_id'));
        $id = $this->integer(ee()->input->get('destination'));
        $offset = $this->integer(ee()->input->get('offset')) ?? 0;
        $destinationOffset = $this->integer(ee()->input->get('destination_offset')) ?? 0;
        $destinations = $manager->destinations($destinationOffset);
        $error = null;
        $message = null;
        $listing = null;
        try {
            if (ee('Request')->method() === 'POST') {
                $image = $_FILES['image'] ?? [];
                if (!$id || ($image['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($image['tmp_name'] ?? null)
                    || !is_string($image['name'] ?? null) || !is_uploaded_file($image['tmp_name'])) {
                    throw new \DomainException('Choose an upload destination and an image within the upload limit.');
                }
                $bytes = file_get_contents($image['tmp_name'], false, null, 0, Media::MAX_BYTES + 1);
                if ($bytes === false) {
                    throw new \RuntimeException('Unable to read the upload.');
                }
                $uploaded = $manager->upload($id, $image['name'], $bytes, (int) ee()->session->userdata('member_id'));
                $message = 'Uploaded ' . $uploaded['name'];
                $offset = 0;
            }
            if ($id) {
                $listing = $manager->listing($id, $offset);
            }
        } catch (\DomainException $exception) {
            $error = $exception->getMessage();
            if ($id && ee('Request')->method() === 'POST') {
                try {
                    $listing = $manager->listing($id, $offset);
                } catch (\DomainException $ignored) {
                    // An unavailable destination has no listing to show.
                }
            }
        } catch (\Throwable $exception) {
            $error = 'The file request failed. Refresh the listing before retrying.';
        }
        return [
            'heading' => 'EE Media',
            'body' => $this->dashboard('media', 'files', [
                'destinations' => $destinations,
                'destinationOffset' => $destinationOffset,
                'listing' => $listing,
                'offset' => $offset,
                'message' => $message,
                'error' => $error,
            ]),
        ];
    }

    public function siteFiles()
    {
        $this->authorize();
        $files = new SiteFiles();
        $root = $this->queryString('root', 'web');
        $path = $this->queryString('path', '');
        $opened = $this->queryString('file', '');
        $offset = $this->integer(ee()->input->get('offset')) ?? 0;
        $listing = null;
        $editor = null;
        $error = null;
        $notice = null;
        try {
            if (ee('Request')->method() === 'POST') {
                $operation = $this->postedString('operation');
                $target = $this->postedString('target');
                switch ($operation) {
                    case 'mkdir':
                        $files->mkdir($root, $target);
                        $notice = 'Directory created.';
                        break;
                    case 'save':
                        $files->writeText($root, $target, $this->postedString('text'), $this->postedString('expected'));
                        $opened = $target;
                        $notice = 'File saved.';
                        break;
                    case 'move':
                    case 'copy':
                        $files->move($root, $this->postedString('source'), $target, $operation === 'copy', $this->postedString('expected'));
                        $opened = $target;
                        $notice = $operation === 'move' ? 'File moved.' : 'File copied.';
                        break;
                    case 'upload':
                        $upload = $_FILES['upload'] ?? [];
                        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null)
                            || !is_string($upload['name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
                            throw new \DomainException('Choose a text file within the upload limit.');
                        }
                        $text = file_get_contents($upload['tmp_name'], false, null, 0, SiteFiles::MAX_TEXT + 1);
                        if ($text === false || strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)) === 'php') {
                            throw new \DomainException('Upload a supported non-PHP text file.');
                        }
                        $opened = ($path === '' ? '' : $path . '/') . $upload['name'];
                        $files->writeText($root, $opened, $text, '');
                        $notice = 'File uploaded.';
                        break;
                    default:
                        throw new \DomainException('Unknown file operation.');
                }
            }
            if ($opened !== '') {
                $editor = $files->readText($root, $opened);
            }
        } catch (\DomainException $exception) {
            $error = $exception->getMessage();
        } catch (\Throwable $exception) {
            $error = 'The file operation failed. Check the directory before retrying.';
        }
        try {
            $listing = $files->listing($root, $path, $offset);
        } catch (\Throwable $exception) {
            $error = 'This directory could not be opened.';
        }
        return [
            'heading' => 'Site Files',
            'body' => $this->dashboard('siteFiles', 'site_files', [
                'roots' => array_keys($files->roots()), 'root' => $root, 'path' => $path, 'offset' => $offset,
                'listing' => $listing, 'editor' => $editor, 'notice' => $notice, 'error' => $error,
            ]),
        ];
    }

    public function downloadSiteFile()
    {
        $this->authorize();
        $root = $this->queryString('root', 'web');
        $path = $this->queryString('file', '');
        try {
            $body = (new SiteFiles())->download($root, $path);
        } catch (\Throwable $exception) {
            show_error('This file is unavailable for download.', 404);
            return;
        }
        header('Cache-Control: no-store');
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(basename($path)));
        echo $body;
        exit;
    }

    public function releaseUpdates()
    {
        $this->authorize();
        $updater = new ReleaseUpdater();
        $error = null;
        try {
            if (ee('Request')->method() === 'POST') {
                $operation = $this->postedString('operation');
                if ($operation === 'configure') {
                    $updater->configure(ee()->input->post('automatic') === 'y');
                    $state = $updater->settings();
                } elseif (in_array($operation, ['check', 'install'], true)) {
                    $state = $updater->run($operation);
                } else {
                    throw new \DomainException('Unknown update operation.');
                }
            } else {
                $state = $updater->run('automatic');
            }
        } catch (\Throwable $exception) {
            $state = $updater->settings();
            $error = 'The release updater could not complete this request.';
        }
        return [
            'heading' => 'GitHub Updates',
            'body' => $this->dashboard('updates', 'release_updates', [
                'state' => $state, 'ready' => $updater->ready(), 'error' => $error,
            ]),
        ];
    }

    public function dashboardAsset($asset = '')
    {
        $this->authorize();
        $files = [
            'stylesheet' => ['admin.css.php', 'text/css; charset=utf-8'],
            'javascript' => ['admin.js.php', 'text/javascript; charset=utf-8'],
        ];
        $entry = $files[$asset] ?? null;
        $path = $entry === null ? null : __DIR__ . '/assets/' . $entry[0];
        if ($path === null || !is_file($path)) {
            show_error('Settings asset unavailable.', 404);
            return;
        }
        header('Content-Type: ' . $entry[1]);
        header('X-Content-Type-Options: nosniff');
        echo require $path;
        exit;
    }

    private function dashboard(string $page, string $fallback, array $data): string
    {
        $base = 'addons/settings/mmg_eecms';
        $urls = [
            'connections' => ee('CP/URL')->make($base)->compile(),
            'siteFiles' => ee('CP/URL')->make($base . '/site-files')->compile(),
            'media' => ee('CP/URL')->make($base . '/files')->compile(),
            'updates' => ee('CP/URL')->make($base . '/release-updates')->compile(),
            'editFile' => ee('CP/URL')->make('files/file/view')->compile(),
            'download' => ee('CP/URL')->make($base . '/download-site-file')->compile(),
        ];
        $version = ee('Addon')->get('mmg_eecms')->getVersion();
        return ee('View')->make('mmg_eecms:dashboard')->render([
            'payload' => ['page' => $page, 'data' => $data, 'urls' => $urls, 'csrf' => CSRF_TOKEN],
            'css' => ee('CP/URL')->make($base . '/dashboard-asset/stylesheet', ['v' => $version])->compile(),
            'js' => ee('CP/URL')->make($base . '/dashboard-asset/javascript', ['v' => $version])->compile(),
            'fallback' => ee('View')->make('mmg_eecms:' . $fallback)->render($data),
        ]);
    }

    private function authorize(): void
    {
        if (!ee('Permission')->isSuperAdmin()) {
            show_error(lang('unauthorized_access'), 403);
        }
        ee()->output->set_header('Cache-Control: no-store, private');
        ee()->output->set_header('Referrer-Policy: no-referrer');
    }

    private function integer($value): ?int
    {
        $result = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
        return $result === false ? null : $result;
    }

    private function postedString(string $name): string
    {
        $value = ee()->input->post($name);
        if (!is_string($value)) {
            throw new \DomainException('A required file parameter is missing.');
        }
        return $value;
    }

    private function queryString(string $name, string $default): string
    {
        $value = ee()->input->get($name);
        return is_string($value) ? $value : $default;
    }
}
