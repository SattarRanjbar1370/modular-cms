<?php

namespace App\Services;

use App\Contracts\Core\AuditLogger;
use App\Contracts\Modules\MessageManager;
use App\Models\Agent;
use App\Models\Message;
use App\Models\MessageEvent;
use App\Models\MessageReply;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MessageManagerService implements MessageManager
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AuditLogger $audit,
    ) {}

    public function receive(User|Agent|null $actor, array $payload): string
    {
        if ($actor && ! $this->authorization->allows($actor, 'messages.create')) {
            throw new AuthorizationException('The actor cannot receive messages.');
        }
        $message = DB::transaction(function () use ($actor, $payload): Message {
            $message = Message::query()->create([
                'sender_name' => $this->text($payload['sender_name'] ?? $payload['name'] ?? null, 150),
                'sender_email' => $this->email($payload['sender_email'] ?? $payload['email'] ?? null),
                'subject' => $this->text($payload['subject'] ?? null, 255),
                'body' => $this->text($payload['body'] ?? $payload['message'] ?? null, 10000),
                'status' => 'unread',
                'source_ip_hash' => app()->bound('request') && request()->ip() ? hash_hmac('sha256', request()->ip(), (string) config('app.key')) : null,
            ]);
            $this->event($message, $actor, 'received');

            return $message;
        });
        $this->audit->record('message.received', $actor, $message, ['status' => $message->status]);

        return (string) $message->getKey();
    }

    public function assign(User|Agent $actor, string $messageId, User|Agent $assignee): void
    {
        $message = $this->managedMessage($actor, $messageId, 'assign');
        if (! $assignee->isAccessActive()) {
            throw new InvalidArgumentException('The assignee is not active.');
        }
        $message->forceFill(['assigned_type' => $this->actorType($assignee), 'assigned_id' => $assignee->getAuthIdentifier()])->save();
        $this->event($message, $actor, 'assigned', ['assignee_type' => $message->assigned_type, 'assignee_id' => $message->assigned_id]);
        $this->audit->record('message.assigned', $actor, $message, ['assignee_id' => $assignee->getAuthIdentifier()]);
    }

    public function reply(User|Agent $actor, string $messageId, string $body): string
    {
        $message = $this->managedMessage($actor, $messageId, 'reply');
        $reply = DB::transaction(function () use ($actor, $message, $body): MessageReply {
            $reply = MessageReply::query()->create([
                'message_id' => $message->getKey(),
                'author_type' => $this->actorType($actor),
                'author_id' => $actor->getAuthIdentifier(),
                'body' => $this->text($body, 10000),
                'delivery_status' => 'internal',
                'sent_at' => null,
            ]);
            $message->forceFill(['status' => 'replied', 'replied_at' => now()])->save();
            $this->event($message, $actor, 'replied', ['delivery_status' => 'internal']);

            return $reply;
        });
        $this->audit->record('message.replied', $actor, $message, ['reply_id' => $reply->getKey(), 'delivery_status' => 'internal']);

        return (string) $reply->getKey();
    }

    public function markRead(User|Agent $actor, string $messageId): void
    {
        $message = $this->managedMessage($actor, $messageId, 'read');
        if ($message->status === 'unread') {
            $message->forceFill(['status' => 'read'])->save();
        }
        $this->event($message, $actor, 'read');
        $this->audit->record('message.read', $actor, $message);
    }

    public function archive(User|Agent $actor, string $messageId): void
    {
        $message = $this->managedMessage($actor, $messageId, 'archive');
        $message->forceFill(['status' => 'archived', 'archived_at' => now()])->save();
        $this->event($message, $actor, 'archived');
        $this->audit->record('message.archived', $actor, $message);
    }

    public function authorize(User|Agent $actor, string $messageId, string $action): bool
    {
        return $this->authorization->allows($actor, match ($action) {
            'view', 'read' => 'messages.view',
            'assign', 'reply', 'archive', 'update' => 'messages.update',
            'delete' => 'messages.delete',
            default => 'messages.view',
        }, null, 'message', $messageId);
    }

    private function managedMessage(User|Agent $actor, string $messageId, string $action): Message
    {
        if (! $this->authorize($actor, $messageId, $action)) {
            throw new AuthorizationException('The actor cannot manage this message.');
        }

        return Message::query()->findOrFail($messageId);
    }

    private function event(Message $message, User|Agent|null $actor, string $action, array $metadata = []): void
    {
        MessageEvent::query()->create([
            'message_id' => $message->getKey(),
            'actor_type' => $actor ? $this->actorType($actor) : null,
            'actor_id' => $actor?->getAuthIdentifier(),
            'action' => $action,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }

    private function actorType(User|Agent $actor): string
    {
        return $actor instanceof User ? 'human' : 'agent';
    }

    private function text(mixed $value, int $max): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Text input is required.');
        }
        $value = trim(strip_tags($value));
        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException('Text input is invalid.');
        }

        return $value;
    }

    private function email(mixed $value): string
    {
        if (! is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('A valid email is required.');
        }

        return mb_strtolower(trim($value));
    }
}
