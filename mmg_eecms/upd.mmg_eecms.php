<?php

use ExpressionEngine\Service\Addon\Installer;

class Mmg_eecms_upd extends Installer
{
    public $has_cp_backend = 'y';
    public $actions = [['method' => 'mcp', 'csrf_exempt' => 1]];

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
        ]);
        ee()->dbforge->add_key('id', true);
        ee()->dbforge->add_key('site_id');
        return ee()->dbforge->create_table('mmg_mcp_connections', true) && parent::install();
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
