<?php

use App\Services\UserRole;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Live progress of one employee's own requests (For confirmation, Completed, ...): that employee only
Broadcast::channel('employee.{userId}', function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});

// Live updates for the incoming-requests bell: ICT staff only, same rule as the "ict" middleware
Broadcast::channel('ict.incoming-requests', function ($user) {
    return app(UserRole::class)->isIct($user);
});
