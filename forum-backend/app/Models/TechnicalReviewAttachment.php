<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TechnicalReviewAttachment extends Model
{
    protected $fillable = [
        'technical_review_record_id',
        'original_name',
        'storage_path',
        'mime_type',
        'file_size',
    ];

    protected $hidden = [
        'storage_path',
    ];

    public function technicalReviewRecord(): BelongsTo
    {
        return $this->belongsTo(TechnicalReviewRecord::class);
    }
}
