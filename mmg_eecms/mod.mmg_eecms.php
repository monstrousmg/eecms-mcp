<?php

use MMG\ExpressionEngineMcp\Connections;
use MMG\ExpressionEngineMcp\Media;
use MMG\ExpressionEngineMcp\Protocol;

require_once __DIR__ . '/Connections.php';
require_once __DIR__ . '/EditorialText.php';
require_once __DIR__ . '/Content.php';
require_once __DIR__ . '/Media.php';
require_once __DIR__ . '/SiteFiles.php';
require_once __DIR__ . '/SiteSettings.php';
require_once __DIR__ . '/Protocol.php';

class Mmg_eecms
{
    public function mcp()
    {
        ini_set('display_errors', '0');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex');

        if (empty($_SERVER['HTTPS']) || strtolower($_SERVER['HTTPS']) === 'off') {
            $this->respond(403, ['error' => 'HTTPS is required.']);
        }
        // The endpoint is for trusted MCP clients. Browser cross-origin requests fail closed.
        if (isset($_SERVER['HTTP_ORIGIN'])) {
            $this->respond(403, ['error' => 'Origin is not accepted.']);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            $this->respond(405, ['error' => 'Use POST.']);
        }
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
        if ($type !== 'application/json') {
            $this->respond(415, ['error' => 'Send application/json.']);
        }
        if (isset($_SERVER['HTTP_MCP_PROTOCOL_VERSION'])
            && !in_array($_SERVER['HTTP_MCP_PROTOCOL_VERSION'], Protocol::VERSIONS, true)) {
            $this->respond(400, ['error' => 'Unsupported MCP protocol version.']);
        }

        $connections = new Connections((int) ee()->config->item('site_id'));
        $actor = $connections->authenticate($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (!$actor) {
            header('WWW-Authenticate: Bearer realm="ExpressionEngine MCP"');
            $this->respond(401, ['error' => 'A valid MCP connection is required.']);
        }
        $protocol = new Protocol($connections);
        $limit = in_array($actor['scope'], ['files_upload', Connections::SUPER_ADMIN], true)
            ? Media::MAX_ENCODED + 4096 : 600000;
        $body = file_get_contents('php://input', false, null, 0, $limit + 1);
        if ($body === false || strlen($body) > $limit) {
            $this->respond(413, ['error' => 'Request is too large.']);
        }
        try {
            $request = json_decode($body, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            $this->respond(400, $protocol->error(null, -32700, 'Invalid JSON.'));
        }
        $result = $protocol->handle($request, $actor);
        $this->respond($result === null ? 202 : 200, $result);
    }

    private function respond(int $status, ?array $body): void
    {
        http_response_code($status);
        if ($body !== null) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }
}
