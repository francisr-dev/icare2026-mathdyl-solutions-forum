<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalAttachment extends Model
{
    protected $fillable = [
        'proposal_id',
        'original_name',
        'storage_path',
        'mime_type',
        'file_size',
    ];

    protected $hidden = [
        'storage_path',
    ];

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }
}
