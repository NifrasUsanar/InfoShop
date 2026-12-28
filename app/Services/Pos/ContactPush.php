<?php

namespace App\Services\Pos;

use App\Helpers\Pos;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sends a customer the counter created or changed to the master, without
 * holding up the cashier.
 *
 * A counter's web server takes one request at a time - on Windows the built-in
 * server cannot do anything else - so the push cannot run inside the request
 * that saved the customer: the cashier would wait for the master, which is
 * the one thing a counter must never do. A counter that cannot reach its master
 * still has to sell, and it has to keep working.
 *
 * So the work goes to a process of its own. The request is answered at once
 * and the push starts a moment later, on its own.
 *
 * The push is best effort: when the master cannot be reached the customer
 * simply stays waiting, and the next round takes it up. The save never
 * fails because of the master.
 */
class ContactPush
{
    /**
     * How long one push may hold the lock.
     *
     * The lock keeps a shop that takes a crowd of customers in a minute from
     * starting a process per customer. It is released when the push is done,
     * and it expires on its own if the push never finishes.
     */
    private const LOCK_SECONDS = 30;

    /**
     * The lock the waiting push holds.
     */
    private const LOCK = 'pos.contacts_pushing';

    /**
     * Send the customers that are waiting to the master.
     */
    public static function start(): void
    {
        // A test drives the push itself: a process of its own would work on
        // the real database and not on the one of the test.
        if (app()->runningUnitTests()) {
            return;
        }

        if (! Pos::isClient() || ! Pos::isConfigured()) {
            return;
        }

        // One push at a time. The lock carries the name of the push that took
        // it, so that the push may let it go again and nobody else does.
        $token = (string) Str::uuid();

        if (! Cache::add(self::LOCK, $token, now()->addSeconds(self::LOCK_SECONDS))) {
            return;
        }

        try {
            if (self::spawn($token) === null) {
                Cache::forget(self::LOCK);
            }
        } catch (\Throwable $e) {
            Cache::forget(self::LOCK);

            Log::warning('Pos sync: the push of a changed customer could not be started: '.$e->getMessage());
        }
    }

    /**
     * The lock is released.
     *
     * The push runs in a process of its own, so the process has to let go of
     * the lock itself when it is done - but only when it is the push that
     * took it. A round that runs on its own has no lock to release.
     */
    public static function done(?string $token = null): void
    {
        if ($token === null) {
            return;
        }

        if (Cache::get(self::LOCK) === $token) {
            Cache::forget(self::LOCK);
        }
    }

    /**
     * Start the push in a process of its own.
     *
     * The process is never waited for: the request that saved the customer
     * is answered while the push is already on its way.
     */
    private static function spawn(string $token)
    {
        $command = sprintf(
            '%s %s pos:sync --push --contacts --force --contacts-token=%s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(base_path('artisan')),
            escapeshellarg($token)
        );

        $log = storage_path('logs/pos-push.log');

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $log, 'a'],
            2 => ['file', $log, 'a'],
        ];

        $pipes = [];

        $process = @proc_open($command, $descriptors, $pipes, base_path(), null, [
            'bypass_shell' => true,
        ]);

        if (! is_resource($process)) {
            Log::warning('Pos sync: the push of a changed customer could not be started.');

            return null;
        }

        // The child does not read from us.
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        return $process;
    }
}
