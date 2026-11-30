<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\JobDiscoveryService;
use App\Services\SettingsService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('jobhunter:discover', function (JobDiscoveryService $discovery, SettingsService $settings) {
    $settings->initializeDefaults();
    $result = $discovery->discover();
    $this->info('Discovered '.$result['discovered'].' new job(s).');
    foreach ($result['sources'] as $source) {
        $line = $source['source'].': '.$source['status'].' ('.$source['found'].')';
        if (isset($source['error'])) {
            $line .= ' — '.$source['error'];
        }
        $this->line($line);
    }
})->purpose('Discover and score public job listings');

Schedule::call(function () {
    $settings = app(SettingsService::class);
    $settings->initializeDefaults();
    $schedule = $settings->get('schedule');
    if (empty($schedule['enabled'])) {
        return;
    }

    $now = now('Asia/Kolkata');
    $frequency = max(1, (int) ($schedule['frequencyHours'] ?? 24));
    $lastRun = $settings->get('lastScheduledRun')['at'] ?? null;
    if ($frequency === 24) {
        if ($now->format('H:i') !== ($schedule['time'] ?? '09:00')) {
            return;
        }
        if ($lastRun && \Illuminate\Support\Carbon::parse($lastRun)->timezone('Asia/Kolkata')->isSameDay($now)) {
            return;
        }
    } else {
        if ($now->minute !== 0) {
            return;
        }
        if ($lastRun && now()->parse($lastRun)->diffInHours(now()) < $frequency) {
            return;
        }
    }

    app(JobDiscoveryService::class)->discover();
    $settings->set('lastScheduledRun', ['at' => now()->toIso8601String()]);
})->name('jobhunter-discovery')->everyMinute()->withoutOverlapping(30);
