<?php

namespace App\Models;

use App\Observers\ServiceObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy(ServiceObserver::class)]
class Service extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'provider_id',
        'category_id',
        'service_category_id',
        'name',
        'description',
        'duration_minutes',
        'buffer_time_minutes',
        'price',
        'price_is_starting',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_is_starting' => 'boolean',
        ];
    }

    public function provider()
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function serviceCategory()
    {
        return $this->belongsTo(ProviderServiceCategory::class, 'service_category_id');
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }
}
