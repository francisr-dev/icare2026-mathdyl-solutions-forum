<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DpwhImportRun extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'source_file',
        'sha256',
        'record_count',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'record_count' => 'integer',
            'imported_at' => 'datetime',
        ];
    }
}
