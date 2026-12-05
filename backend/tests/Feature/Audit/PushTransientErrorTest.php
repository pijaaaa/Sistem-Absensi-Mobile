<?php

namespace Tests\Feature\Audit;

use App\Jobs\SendPushNotification;
use App\Models\PushToken;
use App\Services\FcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * QA C-6: FcmService documents 'error' (5xx/timeout) as "boleh di-retry oleh queue
 * worker", but SendPushNotification swallows it: job neither throws nor releases,
 * so the push is silently lost.
 */
class PushTransientErrorTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    public function test_transient_fcm_error_is_retried(): void
    {
        $user = $this->makeUser('karyawan');
        PushToken::create(['user_id' => $user->id, 'token' => 'tok-1', 'platform' => 'android']);
        Cache::put('fcm.access_token', '***', 3600);

        PushToken::create(['user_id' => $user->id, 'token' => 'tok-ok', 'platform' => 'android']);
        Http::fake(fn ($request) => str_contains($request->body(), 'tok-1')
            ? Http::response(['error' => ['status' => 'UNAVAILABLE', 'message' => 'x']], 503)
            : Http::response(['name' => 'ok']));
        Queue::fake();

        (new SendPushNotification(1, $user->id, 'T', 'B', ['type' => 'reminder_checkin']))
            ->handle(new FcmService('proj-test', null));

        // Dicoba ulang hanya untuk token yang gagal sementara.
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->onlyTokens === ['tok-1'] && $job->attempt === 2);
    }
}
