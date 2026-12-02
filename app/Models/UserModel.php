<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;
    protected $allowedFields    = ['nama', 'username', 'email', 'password', 'role', 'is_active', 'must_change_password', 'last_login', 'last_ip'];
    protected $deletedField     = 'deleted_at';
}
