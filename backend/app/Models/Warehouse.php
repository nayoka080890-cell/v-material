<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'address',
        'status',
    ];

    // Eloquent doesn't apply the DB column default in-memory right after create(), set it here too.
    protected $attributes = [
        'status' => 'active',
    ];
}
