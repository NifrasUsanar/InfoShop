<?php

namespace App\Services\Pos;

use App\Helpers\Pos;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The connection between a counter and its master.
 *
 * The counter proves itself with the token the master issued when it registered.
 * Every call either returns the decoded answer or throws
 * MasterUnreachableException - a counter never waits forever for a master that
 * is not there.
 */
class MasterClient
{
    /**
     * How long to wait for the master, in seconds.
     */
    private const TIMEOUT = 15;

    public function __construct(
        private readonly ?string $baseUrl = null,
        private readonly ?string $token = null,
    ) {
    }

    /**
     * A client for the master this installation is configured for.
     */
    public static function make(): self
    {
        return new self(Pos::masterUrl(), Pos::token());
    }

    /**
     * Is this counter able to talk to its master at all?
     */
    public function isConfigured(): bool
    {
        return $this->baseUrl !== null && $this->token !== null;
    }

    /**
     * The url of the master, without a trailing slash.
     */
    public function baseUrl(): ?string
    {
        return $this->baseUrl;
    }

    /**
     * Is the master answering right now?
     *
     * @return array{reachable: bool, message: string|null}
     */
    public function health(): array
    {
        try {
            $response = $this->get('/api/sync/health', [], false);

            if ($response->successful()) {
                return ['reachable' => true, 'message' => null];
            }

            return ['reachable' => false, 'message' => 'The master answered with '.$response->status().'.'];
        } catch (MasterUnreachableException $e) {
            return ['reachable' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * The rows of one table of the master.
     *
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function table(string $table, array $query = []): array
    {
        $response = $this->get('/api/sync', $query + ['table' => $table]);

        $body = $this->decode($response);

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    /**
     * The url of a file the master keeps (a picture of a product).
     */
    public function assetUrl(?string $path): ?string
    {
        if (! $path || ! $this->baseUrl) {
            return null;
        }

        return rtrim($this->baseUrl, '/').'/storage/'.ltrim($path, '/');
    }

    /**
     * Push sales to the master.
     *
     * @param  array<int, array<string, mixed>>  $sales
     * @return array<string, mixed>
     */
    public function pushSales(array $sales, ?int $storeId = null): array
    {
        $response = $this->post('/api/sync/sales', [
            'store_id' => $storeId,
            'sales' => $sales,
        ]);

        return $this->decode($response);
    }

    /**
     * Push the contacts a counter created itself to the master.
     *
     * @param  array<int, array<string, mixed>>  $contacts
     * @return array<string, mixed>
     */
    public function pushContacts(array $contacts): array
    {
        $response = $this->post('/api/sync/contacts', ['contacts' => $contacts]);

        return $this->decode($response);
    }

    /**
     * The changes the master made since the entry the counter last applied.
     *
     * @return array<string, mixed>
     */
    public function changes(int $since = 0, int $limit = 200): array
    {
        $response = $this->get('/api/sync/changes', [
            'since' => $since,
            'limit' => $limit,
        ]);

        return $this->decode($response);
    }

    /**
     * The pictures the master keeps.
     *
     * @return array<int, array<string, mixed>>
     */
    public function files(): array
    {
        $response = $this->get('/api/sync/files');

        $body = $this->decode($response);

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    /**
     * One picture of the master.
     */
    public function file(string $path): ?\Illuminate\Http\Client\Response
    {
        try {
            return $this->get('/api/sync/file', ['path' => $path]);
        } catch (MasterUnreachableException $e) {
            Log::warning('Pos sync: a file could not be fetched', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * The clock of the master: its timezone and what time it thinks it is.
     *
     * A counter and its master have to agree on both, or the same sale falls on
     * a different day in their reports. The answer is empty when the master
     * cannot be reached or runs an older version - a counter keeps selling.
     *
     * @return array{timezone: string|null, server_time: string|null, offset_seconds: int|null}
     */
    public function clock(): array
    {
        $empty = ['timezone' => null, 'server_time' => null, 'offset_seconds' => null];

        try {
            $response = $this->get('/api/sync/health', [], false);
        } catch (MasterUnreachableException $e) {
            return $empty;
        }

        if (! $response->successful()) {
            return $empty;
        }

        $body = $response->json();

        if (! is_array($body)) {
            return $empty;
        }

        $serverTime = is_string($body['timestamp'] ?? null) ? $body['timestamp'] : null;

        // How far the counter's clock is from the master's, in seconds. A
        // positive number says the counter is ahead.
        $offset = null;

        if ($serverTime !== null) {
            try {
                $offset = now()->getTimestamp() - \Illuminate\Support\Carbon::parse($serverTime)->getTimestamp();
            } catch (\Throwable $e) {
                $offset = null;
            }
        }

        return [
            'timezone' => is_string($body['timezone'] ?? null) ? $body['timezone'] : null,
            'server_time' => $serverTime,
            'offset_seconds' => $offset,
        ];
    }

    /**
     * Push the cash movements the counter made to the master.
     *
     * @param  array<int, array<string, mixed>>  $cashLogs
     * @return array<string, mixed>
     */
    public function pushCashLogs(array $cashLogs): array
    {
        $response = $this->post('/api/sync/cash-logs', ['cash_logs' => $cashLogs]);

        return $this->decode($response);
    }

    public function pushShifts(array $shifts): array
    {
        $response = $this->post('/api/sync/shifts', ['shifts' => $shifts]);

        return $this->decode($response);
    }

    public function pushHeldCarts(array $heldCarts): array
    {
        $response = $this->post('/api/sync/held-carts', ['held_carts' => $heldCarts]);

        return $this->decode($response);
    }

    public function pushLoyaltyTransactions(array $transactions): array
    {
        $response = $this->post('/api/sync/loyalty-transactions', ['loyalty_transactions' => $transactions]);

        return $this->decode($response);
    }

    /**
     * A GET against the master.
     *
     * @param  array<string, mixed>  $query
     */
    private function get(string $path, array $query = [], bool $authenticated = true): \Illuminate\Http\Client\Response
    {
        $request = $this->request();

        if ($authenticated) {
            $request = $request->withToken($this->token)->withHeaders($this->tillHeaders());
        }

        try {
            return $request->get($this->url($path), $query);
        } catch (ConnectionException $e) {
            throw new MasterUnreachableException($this->unreachable($e->getMessage()));
        }
    }

    /**
     * A POST against the master.
     *
     * @param  array<string, mixed>  $payload
     */
    private function post(string $path, array $payload = []): \Illuminate\Http\Client\Response
    {
        try {
            return $this->request()
                ->asJson()
                ->withToken($this->token)
                ->withHeaders($this->tillHeaders())
                ->post($this->url($path), $payload);
        } catch (ConnectionException $e) {
            throw new MasterUnreachableException($this->unreachable($e->getMessage()));
        }
    }

    /**
     * A request to the master, with the certificate rule this installation
     * was configured with.
     *
     * With POS_VERIFY_TLS off (a master on a self-signed certificate), the
     * certificate is not checked. The connection is still encrypted; what is
     * given up is the proof that the machine answering is the master.
     */
    private function request(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::acceptJson()
            ->timeout(self::TIMEOUT)
            ->withOptions(Pos::httpOptions());
    }

    /**
     * The headers that say which counter is talking.
     *
     * The token already carries the id of the counter; the header says the same
     * thing in the clear, so the master can refuse a call that does not
     * belong to the counter the token was given out for.
     *
     * @return array<string, string>
     */
    private function tillHeaders(): array
    {
        $clientId = Pos::clientId();

        $headers = $clientId ? ['X-Client-Id' => $clientId] : [];

        // The clock of the counter, so the master can say that the two machines
        // disagree before the reports do.
        $headers['X-Timezone'] = Pos::timezone();
        $headers['X-Clock-Time'] = now()->toIso8601String();

        return $headers;
    }

    private function url(string $path): string
    {
        if (! $this->baseUrl) {
            throw new MasterUnreachableException('This installation has no master to talk to.');
        }

        return $this->baseUrl.'/'.ltrim($path, '/');
    }

    private function unreachable(string $message): string
    {
        $text = 'The master at '.($this->baseUrl ?? '?').' cannot be reached: '.$message;

        Log::warning('Pos sync: the master cannot be reached', ['message' => $message]);

        return $text;
    }

    /**
     * The decoded answer of the master.
     *
     * @return array<string, mixed>
     */
    private function decode(\Illuminate\Http\Client\Response $response): array
    {
        $body = $response->json();

        if (! is_array($body)) {
            $body = [];
        }

        if (! $response->successful()) {
            $body['status'] = 'error';
            $body['message'] = $body['message'] ?? ('The master answered with '.$response->status().'.');
        }

        return $body;
    }
}
