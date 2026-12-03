<?php

use Illuminate\Support\Facades\Schedule;

// Schedule: cancel unpaid orders every minute
Schedule::command('shop:cancel-unpaid-orders')->everyMinute();

// Schedule: auto-deliver shipped orders daily at 01:00
Schedule::command('shop:auto-deliver-orders')->dailyAt('01:00');

// Schedule: invite customers to leave product reviews 7 days after purchase
Schedule::command('shop:send-review-invite-sms')->dailyAt('10:00');

// Schedule: backup run daily at 06:00
Schedule::command('backup:run')->dailyAt('06:00');

Schedule::command('shop:sync-torob-prices --sync')
    ->hourly()
    ->withoutOverlapping(55);

Schedule::command('shop:sync-setaregan-prices --sync')
    ->everyMinute()
    ->withoutOverlapping(1);
