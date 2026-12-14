<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'slug',
        'price',
        'duration_days',
        'max_team_members',
        'description',
        'features',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'duration_days' => 'integer',
        'max_team_members' => 'integer',
        'features' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function allowsTeamMembers(int $currentCount = 0): bool
    {
        return $this->max_team_members === null || $currentCount < $this->max_team_members;
    }

    public function providerSubscriptions()
    {
        return $this->hasMany(ProviderSubscription::class);
    }
}
