<?php

namespace App\Console\Commands;

use App\Services\DemoShopService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class DemoShop extends Command
{
    protected $signature = 'app:demo-shop
        {--password= : Set the password for the demo logins}
        {--refresh : Only reset an existing demo shop, never create one}';

    protected $description = 'Create the demo shop used to show Proxideck to new businesses, or reset it to a clean state.';

    public function handle(DemoShopService $demoShop): int
    {
        $exists = $demoShop->exists();

        if ($this->option('refresh') && ! $exists) {
            $this->info('There is no demo shop to refresh.');

            return self::SUCCESS;
        }

        $password = $this->option('password') ?: ($exists ? null : Str::password(12, symbols: false));
        $profile = $demoShop->reset($password);

        $this->info($exists ? 'Demo shop reset.' : 'Demo shop created.');
        $this->table(['', ''], [
            ['Shop page', route('provider.show', $profile->slug)],
            ['Shop login', DemoShopService::OWNER_EMAIL],
            ['Client login', DemoShopService::CLIENT_EMAIL],
            ['Password', $password ?? '(unchanged)'],
        ]);

        return self::SUCCESS;
    }
}
