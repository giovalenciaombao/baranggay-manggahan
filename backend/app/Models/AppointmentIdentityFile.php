<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppointmentIdentityFile extends Model
{
    public $timestamps = false;

    protected $fillable = ['kind', 'extension', 'contents'];
    protected $hidden = ['contents'];
    protected $casts = ['contents' => 'encrypted'];
}
