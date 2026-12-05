<?php

namespace App\Jobs;

use App\Models\PushToken;
use App\Models\User;
use App\Services\FcmService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Kirim satu notifikasi push ke satu user via job (driver queue: database).
 * Dipanggil oleh NotificationService::send — satu job per penerima agar
 * 200–500 user tidak menahan scheduler.
 */
class SendPushNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly int $notificationId,
        public readonly int $userId,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data,
        // Percobaan ulang: hanya token yang gagal sementara, agar HP lain tidak dapat push dobel.
        public readonly ?array $onlyTokens = null,
        public readonly int $attempt = 1,
    ) {}

    private const MAX_ATTEMPTS = 3;

    public function handle(FcmService $fcm): void
    {
        $user = User::find($this->userId);

        if (! $user) {
            return;
        }

        $tokens = $user->pushTokens()->pluck('token')
            ->when($this->onlyTokens !== null, fn ($c) => $c->intersect($this->onlyTokens))
            ->values()
            ->all();

        if (empty($tokens)) {
            return;
        }

        $invalid = [];
        $failed = [];

        foreach ($tokens as $token) {
            match ($fcm->sendToOne($token, $this->title, $this->body, $this->data)) {
                'invalid' => $invalid[] = $token,
                'error' => $failed[] = $token,
                default => null,
            };
        }

        // Error sementara FCM (5xx/timeout): coba lagi semenit kemudian.
        if (! empty($failed) && $this->attempt < self::MAX_ATTEMPTS) {
            self::dispatch(
                $this->notificationId, $this->userId, $this->title, $this->body, $this->data,
                $failed, $this->attempt + 1,
            )->delay(now()->addMinute());
        }

        if (! empty($invalid)) {
            PushToken::whereIn('token', $invalid)->where('user_id', $this->userId)->delete();
        }
    }
}
