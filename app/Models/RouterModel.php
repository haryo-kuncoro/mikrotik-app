<?php

namespace App\Models;

use CodeIgniter\Model;

class RouterModel extends Model
{
    protected $table          = 'routers';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'nama', 'host', 'port', 'api_username', 'api_password', 'use_ssl', 'ssl_verify', 'poll_interval',
        'wan_interface', 'flow_ip', 'lokasi', 'catatan', 'is_active', 'created_by',
    ];
}
