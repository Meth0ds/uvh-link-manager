<?php

namespace Tests\Feature;

use App\Models\Link;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * A restore that commits while housekeeping is purging the trash must win.
 */
final class LinkTrashPurgeConcurrencyTest extends TestCase
{
    private const PROBE = 'uvh-trash-purge-probe';

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('TRUNCATE users, mail_outbox, audit_events, audit_outbox, operational_metrics RESTART IDENTITY CASCADE');
    }

    public function test_purge_waiting_on_a_restore_keeps_the_restored_link(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $workspace = $user->ownedWorkspaces()->create(['name' => 'Trash race', 'slug' => 'trash-race']);
        $link = Link::create([
            'workspace_id' => $workspace->id, 'created_by' => $user->id, 'alias' => 'trash-race',
            'destination' => 'https://example.org', 'state' => 'deleted', 'state_before_delete' => 'active',
            'deleted_at' => now()->subDays(40), 'version' => 2,
        ]);

        $process = new Process([PHP_BINARY, base_path('artisan'), 'uvh:housekeeping', '--no-interaction'], base_path(), $this->environment());
        $process->setTimeout(60);
        $waited = false;

        DB::beginTransaction();
        try {
            // The restore holds the row lock while the purge starts.
            DB::table('links')->where('id', $link->id)->update(['deleted_at' => null, 'state' => 'active']);
            $process->start();
            $deadline = microtime(true) + 30;
            while (! $waited && $process->isRunning() && microtime(true) < $deadline) {
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waited = DB::select(
                    "SELECT 1 FROM pg_stat_activity WHERE application_name = ? AND wait_event_type = 'Lock'",
                    [self::PROBE],
                ) !== [];
                usleep(20_000);
            }
            DB::commit();
            $process->wait();
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if ($process->isRunning()) {
                $process->stop();
            }
        }

        $this->assertTrue($waited, 'The purge never waited on the restore: '.$process->getOutput().$process->getErrorOutput());
        $this->assertDatabaseHas('links', ['id' => $link->id, 'deleted_at' => null]);
    }

    /** @return array<string, string> */
    private function environment(): array
    {
        $connection = config('database.connections.pgsql');

        return [
            'PGAPPNAME' => self::PROBE, 'APP_ENV' => 'testing', 'APP_KEY' => (string) config('app.key'), 'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => (string) $connection['host'], 'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => (string) DB::connection()->getDatabaseName(),
            'DB_USERNAME' => (string) $connection['username'], 'DB_PASSWORD' => (string) $connection['password'],
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'CACHE_STORE' => 'array',
            'CACHE_LIMITER' => 'array', 'CACHE_LIMITER_SECURITY' => 'array',
        ];
    }
}
