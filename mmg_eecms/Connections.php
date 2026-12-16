<?php

namespace MMG\ExpressionEngineMcp;

final class Connections
{
    private const TABLE = 'mmg_mcp_connections';
    private const METADATA = 'id, label, scope, created_at, expires_at, rotated_at, revoked_at, owner_member_id';

    public const SUPER_ADMIN = 'super_admin';
    public const DELEGABLE_SCOPES = ['read', 'edit', 'manage_connections'];
    public const SCOPES = ['read', 'edit', 'manage_connections', 'edit_templates', 'files_read', 'files_upload',
        'site_files_read', 'site_files_edit', self::SUPER_ADMIN];

    private $siteId;

    public function __construct(int $siteId)
    {
        $this->siteId = $siteId;
    }

    public function authenticate(string $authorization): ?array
    {
        if (!preg_match('/\ABearer (ee_mcp_([a-f0-9]{32})\.[a-f0-9]{64})\z/i', $authorization, $parts)) {
            return null;
        }
        $row = $this->query($parts[2])->get(self::TABLE)->row_array();
        if (!$row || $row['revoked_at'] !== null || (int) $row['expires_at'] <= time()
            || !in_array($row['scope'], self::SCOPES, true)) {
            return null;
        }
        if (!hash_equals($row['secret_hash'], hash('sha256', $parts[1]))) {
            return null;
        }
        if ($row['scope'] === self::SUPER_ADMIN && !$this->isActiveSuperAdmin((int) ($row['owner_member_id'] ?? 0))) {
            return null;
        }
        unset($row['secret_hash']);
        return $row;
    }

    public function list(int $offset = 0): array
    {
        return $this->query()->select(self::METADATA)->order_by('created_at', 'desc')
            ->order_by('id', 'asc')->limit(100, $offset)->get(self::TABLE)->result_array();
    }

    public function create(string $label, string $scope, int $days, ?int $ownerMemberId = null): array
    {
        $label = trim($label);
        if (!preg_match('/\A[^\p{C}]{1,80}\z/u', $label) || !in_array($scope, self::SCOPES, true)) {
            throw new \DomainException('Enter a label (1–80 characters) and a valid scope.');
        }
        if ($scope === self::SUPER_ADMIN && !$this->isActiveSuperAdmin($ownerMemberId ?? 0)) {
            throw new \DomainException('Sign into ExpressionEngine as a Super Admin to create this connection.');
        }
        $id = bin2hex(random_bytes(16));
        $secret = $this->secret($id);
        $now = time();
        $row = [
            'id' => $id,
            'site_id' => $this->siteId,
            'label' => $label,
            'scope' => $scope,
            'secret_hash' => hash('sha256', $secret),
            'created_at' => $now,
            'expires_at' => $this->expiry($days, $now),
        ];
        if ($scope === self::SUPER_ADMIN) {
            $row['owner_member_id'] = $ownerMemberId;
        }
        if (!ee()->db->insert(self::TABLE, $row)) {
            throw new \RuntimeException('Connection creation failed.');
        }
        unset($row['secret_hash']);
        return $row + ['token' => $secret];
    }

    public function rotate(string $id, int $days, bool $allowPrivileged = true, ?int $ownerMemberId = null): array
    {
        $old = $this->find($id);
        if (!$allowPrivileged && !in_array($old['scope'], self::DELEGABLE_SCOPES, true)) {
            throw new \DomainException('Rotate this connection in the ExpressionEngine control panel.');
        }
        if ($old['scope'] === self::SUPER_ADMIN
            && ((int) $old['owner_member_id'] !== $ownerMemberId || !$this->isActiveSuperAdmin($ownerMemberId))) {
            throw new \DomainException('Only the Super Admin who created this connection can rotate it.');
        }
        if ($old['revoked_at'] !== null) {
            throw new \DomainException('The connection has been revoked.');
        }
        $now = time();
        $secret = $this->secret($id);
        $expiry = $this->expiry($days, $now);
        $db = $this->query($id)->where('revoked_at', null)->where('secret_hash', $old['secret_hash']);
        if (!$db->update(self::TABLE, [
            'secret_hash' => hash('sha256', $secret),
            'expires_at' => $expiry,
            'rotated_at' => $now,
        ]) || $db->affected_rows() !== 1) {
            throw new \RuntimeException('The connection changed. Refresh it before retrying.');
        }
        return ['id' => $id, 'expires_at' => $expiry, 'token' => $secret];
    }

    public function revoke(string $id, bool $allowPrivileged = true): array
    {
        $row = $this->find($id);
        if (!$allowPrivileged && !in_array($row['scope'], self::DELEGABLE_SCOPES, true)) {
            throw new \DomainException('Revoke this connection in the ExpressionEngine control panel.');
        }
        $db = $this->query($id)->where('revoked_at', null);
        if (!$db->update(self::TABLE, ['revoked_at' => time()])) {
            throw new \RuntimeException('Revocation failed.');
        }
        return ['id' => $id, 'revoked' => true];
    }

    private function isActiveSuperAdmin(int $memberId): bool
    {
        if ($memberId < 1) {
            return false;
        }
        $member = ee('Model')->get('Member', $memberId)->first();
        return $member && $member->isSuperAdmin() && !$member->isBanned() && !$member->isPending();
    }

    private function find(string $id): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) {
            throw new \DomainException('Invalid connection ID.');
        }
        $row = $this->query($id)->get(self::TABLE)->row_array();
        if (!$row) {
            throw new \DomainException('Connection not found on this site.');
        }
        return $row;
    }

    private function query(?string $id = null)
    {
        $db = ee()->db->where('site_id', $this->siteId);
        return $id === null ? $db : $db->where('id', $id);
    }

    private function secret(string $id): string
    {
        return 'ee_mcp_' . $id . '.' . bin2hex(random_bytes(32));
    }

    private function expiry(int $days, int $now): int
    {
        if ($days < 1 || $days > 365) {
            throw new \DomainException('Token expiry must be between 1 and 365 days.');
        }
        return $now + $days * 86400;
    }
}
