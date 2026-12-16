<?php

use ExpressionEngine\Service\Addon\Installer;

class Mmg_eecms_upd extends Installer
{
    public $has_cp_backend = 'y';
    public $actions = [['class' => 'Mmg_eecms', 'method' => 'mcp', 'csrf_exempt' => 1]];

    public function install()
    {
        ee()->load->dbforge();
        ee()->dbforge->add_field([
            'id' => ['type' => 'CHAR', 'constraint' => 32],
            'site_id' => ['type' => 'INT', 'unsigned' => true],
            'label' => ['type' => 'VARCHAR', 'constraint' => 80],
            'secret_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'scope' => ['type' => 'VARCHAR', 'constraint' => 20],
            'created_at' => ['type' => 'INT', 'unsigned' => true],
            'expires_at' => ['type' => 'INT', 'unsigned' => true],
            'rotated_at' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'revoked_at' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'owner_member_id' => self::ownerColumn(),
        ]);
        ee()->dbforge->add_key('id', true);
        ee()->dbforge->add_key('site_id');
        return ee()->dbforge->create_table('mmg_mcp_connections', true) && parent::install();
    }

    public function update($current = '')
    {
        if (!ee()->db->field_exists('owner_member_id', 'mmg_mcp_connections')) {
            ee()->load->dbforge();
            if (!ee()->dbforge->add_column('mmg_mcp_connections', ['owner_member_id' => self::ownerColumn()])) {
                return false;
            }
        }
        return parent::update($current);
    }

    private static function ownerColumn(): array
    {
        return ['type' => 'INT', 'unsigned' => true, 'null' => true];
    }

    public function uninstall()
    {
        if (!parent::uninstall()) {
            return false;
        }
        ee()->load->dbforge();
        return ee()->dbforge->drop_table('mmg_mcp_connections');
    }
}
