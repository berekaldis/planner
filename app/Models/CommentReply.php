<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommentReply extends Model
{
    protected $table = 'comment_replies';

    protected $fillable = [
        'target_type',
        'target_id',
        'user_id',
        'author_role',
        'reply_text',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
