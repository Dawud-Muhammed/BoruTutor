<?php

declare(strict_types=1);

namespace App\Services\Sms;

use Closure;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use RuntimeException;
use SensitiveParameter;
use SmsCatcher\Storage\MessageRepository;

final class PrivateInbox extends MessageRepository
{
    public function __construct(string $path)
    {
        File::ensureDirectoryExists(dirname($path), 0700);
        parent::__construct($path);
    }

    public function storeFromEvent(NotificationSending $event): void
    {
        $this->exclusive(fn () => parent::storeFromEvent($event));
    }

    /** @return array<string,mixed>|null */
    protected function resolveMessage(NotificationSending $event): ?array
    {
        // A worker can die after capture but before it records delivery in PostgreSQL.
        $id = $event->notification->id;
        if ($this->find($id) !== null) {
            return null;
        }

        $message = parent::resolveMessage($event);

        return $message === null ? null : ['id' => $id] + $message;
    }

    /** @return array<string,mixed>|null */
    public function markAsRead(string $id): ?array
    {
        return $this->exclusive(fn () => parent::markAsRead($id));
    }

    public function delete(string $id): void
    {
        $this->exclusive(fn () => parent::delete($id));
    }

    public function clear(): void
    {
        $this->exclusive(fn () => parent::clear());
    }

    /** @return list<array<string,mixed>> */
    protected function read(): array
    {
        if (! is_file($this->path)) {
            return [];
        }

        return json_decode(Crypt::decryptString(File::get($this->path)), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param array<int,array<string,mixed>> $messages */
    protected function write(#[SensitiveParameter] array $messages): void
    {
        $encrypted = Crypt::encryptString(json_encode($messages, JSON_THROW_ON_ERROR));
        File::replace($this->path, $encrypted, 0600);
    }

    /**
     * The package replaces a whole file on each change. Serialize writers on a separate,
     * stable inode so dashboard actions cannot overwrite a concurrent capture.
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    private function exclusive(Closure $write): mixed
    {
        $lock = fopen($this->path.'.lock', 'c');
        if (! $lock) {
            throw new RuntimeException('SMS inbox lock unavailable.');
        }

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('SMS inbox lock unavailable.');
            }

            return $write();
        } finally {
            fclose($lock);
        }
    }
}
