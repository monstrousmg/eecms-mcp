<?php

use MMG\ExpressionEngineMcp\Connections;
use MMG\ExpressionEngineMcp\Media;

require_once __DIR__ . '/Connections.php';
require_once __DIR__ . '/Media.php';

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
                        $fresh = $store->create($label, $scope, $days);
                        break;
                    case 'rotate':
                        if ($days === false || !is_string($id)) {
                            throw new \DomainException('Choose a connection and expiration.');
                        }
                        $fresh = $store->rotate($id, $days);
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
            'body' => ee('View')->make('mmg_eecms:index')->render([
                'formAction' => $formAction->compile(),
                'endpoint' => $endpoint,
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
            'heading' => 'MCP File Manager',
            'body' => ee('View')->make('mmg_eecms:files')->render([
                'destinations' => $destinations,
                'destinationOffset' => $destinationOffset,
                'listing' => $listing,
                'offset' => $offset,
                'message' => $message,
                'error' => $error,
            ]),
        ];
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
}
