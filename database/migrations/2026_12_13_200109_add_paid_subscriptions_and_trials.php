<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->timestamp('trial_ends_at')->nullable();
        });

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->unsignedInteger('max_team_members')->nullable()->after('duration_days');
        });

        Schema::table('provider_subscriptions', function (Blueprint $table) {
            $table->string('payment_reference')->nullable()->unique()->after('status');
            $table->decimal('amount_paid', 10, 2)->nullable()->after('payment_reference');
        });

        // Businesses that already exist get the same free trial as new ones, starting today.
        DB::table('business_profiles')
            ->whereNull('trial_ends_at')
            ->update(['trial_ends_at' => now()->addDays((int) config('subscriptions.trial_days', 30))]);

        $plans = [
            [
                'name' => 'Basic',
                'slug' => 'basic',
                'price' => 2000,
                'max_team_members' => 0,
                'description' => 'For solo artisans running their own bookings.',
                'features' => ['Listed on the Proxideck marketplace', 'Unlimited bookings', 'Booking reminders for your clients', 'Business dashboard and calendar'],
                'sort_order' => 1,
            ],
            [
                'name' => 'Pro',
                'slug' => 'pro',
                'price' => 5000,
                'max_team_members' => null,
                'description' => 'For businesses with staff taking bookings.',
                'features' => ['Everything in Basic', 'Add team members', 'Assign bookings to staff', 'Priority support'],
                'sort_order' => 2,
            ],
        ];

        foreach ($plans as $plan) {
            if (DB::table('subscription_plans')->where('slug', $plan['slug'])->exists()) {
                continue;
            }

            DB::table('subscription_plans')->insert([
                ...$plan,
                'id' => (string) Str::ulid(),
                'duration_days' => 30,
                'features' => json_encode($plan['features']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('provider_subscriptions', function (Blueprint $table) {
            $table->dropUnique(['payment_reference']);
            $table->dropColumn(['payment_reference', 'amount_paid']);
        });

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropColumn('max_team_members');
        });

        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn('trial_ends_at');
        });
    }
};
