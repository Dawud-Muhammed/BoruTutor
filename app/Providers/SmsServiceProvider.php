<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\SmsSender;
use App\Services\Sms\PrivateInbox;
use App\Services\Sms\SmsCatcherSender;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use SmsCatcher\SmsCatcherServiceProvider;
use SmsCatcher\Storage\MessageRepository;

final class SmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SmsSender::class, SmsCatcherSender::class);

        if (SmsCatcherSender::enabled()) {
            $this->app->register(SmsCatcherServiceProvider::class);
            $this->app->singleton(MessageRepository::class, fn () => new PrivateInbox(Config::string('sms-catcher.storage_path')));
        }
    }
}
