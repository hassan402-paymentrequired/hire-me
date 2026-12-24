<?php

namespace App\Models;

use App\Observers\BusinessProfileObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy(BusinessProfileObserver::class)]
class BusinessProfile extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'business_name',
        'slug',
        'description',
        'logo_path',
        'address',
        'city',
        'state',
        'zip_code',
        'phone',
        'category',
        'latitude',
        'longitude',
        'settings',
        'widget_enabled',
        'widget_settings',
        'widget_domains',
        'has_onboarded',
        'has_setup_business_policy',
        'trial_ends_at',
        'trial_reminder_sent_at',
    ];

    protected $casts = [
        'settings' => 'array',
        'widget_enabled' => 'boolean',
        'widget_settings' => 'array',
        'widget_domains' => 'array',
        'has_setup_business_policy' => 'boolean',
        'trial_ends_at' => 'datetime',
        'trial_reminder_sent_at' => 'datetime',
        'is_demo' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (BusinessProfile $businessProfile): void {
            $businessProfile->trial_ends_at ??= now()->addDays((int) config('subscriptions.trial_days', 30));
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function images()
    {
        return $this->hasMany(BusinessImage::class);
    }

    public function logo()
    {
        return $this->hasOne(BusinessImage::class)->where('is_logo', true);
    }

    public function galleryItems()
    {
        return $this->hasMany(ProviderGalleryItem::class);
    }
}
