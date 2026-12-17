<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        ResetPassword::createUrlUsing(fn($user,$token)=>config('motocare.reset_url').'?'.http_build_query(['token'=>$token,'email'=>$user->getEmailForPasswordReset()]));
    }
}
