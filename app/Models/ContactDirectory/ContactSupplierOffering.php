<?php

namespace App\Models\ContactDirectory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactSupplierOffering extends Model
{
    protected $table = 'contact_directory_supplier_offerings';

    protected $fillable = [
        'contact_id',
        'kind',
        'name',
        'sort_order',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ContactDirectoryContact::class, 'contact_id');
    }
}
