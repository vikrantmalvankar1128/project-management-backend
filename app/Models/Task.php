<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    //

    protected $fillable = [
        'project_id',
        'title',
        'description',
        'due_date',
        'user_id'
    ];

    public function project(){
        return $this->belongsTo(Project::class);
    }
}
