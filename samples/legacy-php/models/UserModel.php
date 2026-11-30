<?php

namespace Legacy\Models;

class UserModel
{
    protected $table = 'users';

    public function findUser(int $id)
    {
        return null;
    }

    public function createUser(array $data)
    {
        return false;
    }
}
