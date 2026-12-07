<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

// Tells every ICT staff's browser, right away, that the list of pending requests changed
// (a request was filed, cancelled or accepted). The browser then reloads the bell and the list.
class IncomingRequestsChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public $action;      // submitted | cancelled | accepted
    public $requestId;

    public function __construct(string $action, int $requestId)
    {
        $this->action = $action;
        $this->requestId = $requestId;
    }

    public function broadcastOn()
    {
        return new PrivateChannel('ict.incoming-requests');
    }

    public function broadcastAs()
    {
        return 'incoming-requests.changed';
    }

    // Saving a request must never fail just because the live-update server is down;
    // the browsers still catch up on their own every minute.
    public static function notify(string $action, int $requestId): void
    {
        try {
            broadcast(new static($action, $requestId));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
