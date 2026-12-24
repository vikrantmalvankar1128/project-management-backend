<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JiraConnection extends Model
{
    protected $fillable = [
        'user_id',
        'site_url',
        'email',
        'api_token',
        'account_id',
        'display_name',
        'default_project_key',
        'last_synced_at',
    ];

    protected $hidden = [
        'api_token',
    ];

    protected function casts(): array
    {
        return [
            'api_token' => 'encrypted',
            'last_synced_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
