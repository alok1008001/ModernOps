<?php

namespace Sample\Models;

use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    protected $table = 'users';

    public function posts()
    {
        return $this->hasMany(
            Post::class,
            'user_id',
            'id'
        );
    }

    public function profile()
    {
        return $this->hasOne(
            Profile::class,
            'user_id',
            'id'
        );
    }

    public function roles()
    {
        return $this->belongsToMany(
            Role::class,
            'role_user',
            'user_id',
            'role_id'
        );
    }
}
