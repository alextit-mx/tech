<?php

use App\Models\AssistantConversation;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('catalogo:icecat --pendientes --imagenes --limit=25')
    ->everyFifteenMinutes()->withoutOverlapping(10)->appendOutputTo(storage_path('logs/cron.log'));
Schedule::command('equipos:revisar')->hourly()->withoutOverlapping()->appendOutputTo(storage_path('logs/cron.log'));
Schedule::command('equipos:sugeridos')->dailyAt('02:00')->withoutOverlapping()->appendOutputTo(storage_path('logs/cron.log'));
Schedule::command('catalogo:indexar')->dailyAt('03:00')->withoutOverlapping()->appendOutputTo(storage_path('logs/cron.log'));
Schedule::command('model:prune', ['--model' => [AssistantConversation::class]])->dailyAt('04:00')->appendOutputTo(storage_path('logs/cron.log'));
Schedule::command('imagenes:variantes --limit=25')->everyFifteenMinutes()->withoutOverlapping(10)->appendOutputTo(storage_path('logs/cron.log'));
