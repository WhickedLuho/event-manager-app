<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queued reset e-mail: the forgot response does not wait for SMTP, so its
 * timing does not reveal whether the address exists. The SPA link comes
 * from ResetPassword::createUrlUsing in AppServiceProvider.
 */
class ResetPasswordNotification extends ResetPassword implements ShouldQueue
{
    use Queueable;
}
