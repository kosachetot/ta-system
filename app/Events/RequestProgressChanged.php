<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

// Tells, right away, both ICT staff and the employee who owns the request that a TA / Corrective request
// moved: started, completed (now waiting for the employee), confirmed, turned back, or reported.
class RequestProgressChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public $action;   // started | completed | confirmed | auto_confirmed | rejected | reopened
    public $formNo;
    public $reference;
    public $status;
    public $requester; // name of the requesting personnel, for ICT's pop-up

    private $userId;

    public function __construct(string $action, string $formNo, ?string $reference, string $status, ?int $userId, ?string $requester = null)
    {
        $this->action = $action;
        $this->formNo = $formNo;
        $this->reference = $reference;
        $this->status = $status;
        $this->userId = $userId;
        $this->requester = $requester;
    }

    public function broadcastOn()
    {
        $channels = [new PrivateChannel('ict.incoming-requests')];

        if ($this->userId) {
            $channels[] = new PrivateChannel("employee.{$this->userId}");
        }

        return $channels;
    }

    public function broadcastAs()
    {
        return 'request-progress.changed';
    }

    // Saving must never fail just because the live-update server is down; pages still poll
    public static function notify(string $action, string $formNo, ?string $reference, string $status, ?int $userId, ?string $requester = null): void
    {
        try {
            broadcast(new static($action, $formNo, $reference, $status, $userId, $requester));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
