<?php

namespace App\Providers;

use App\Agent\LlmClient;
use App\Agent\OpenAiCompatibleClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Tests replace this binding with a scripted fake: no real model is ever called there.
        $this->app->bind(LlmClient::class, OpenAiCompatibleClient::class);
    }

    public function boot(): void {}
}
