<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CategoryService extends Model
{
    public const GROOMING = 'Grooming';
    public const PET_HOTEL = 'Pet Hotel';
    public const CLINIC = 'Clinic';

    protected $fillable = [
        'name'
    ];

    public function vendorServices()
    {
        return $this->hasMany(VendorService::class);
    }
}
