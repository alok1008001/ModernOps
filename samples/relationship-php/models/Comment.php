<?php

namespace Sample\Models;

use Illuminate\Database\Eloquent\Model;

class Comment extends Model
{
    protected $table = 'comments';

    public function post()
    {
        return $this->belongsTo(
            Post::class,
            'post_id'
        );
    }
}
