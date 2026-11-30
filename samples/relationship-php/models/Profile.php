<?php

namespace Sample\Models;

use Illuminate\Database\Eloquent\Model;

class Profile extends Model
{
    protected $table = 'profiles';

    public function user()
    {
        return $this->belongsTo(
            User::class,
            'user_id'
        );
    }
}
