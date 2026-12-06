<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

final class CatalogIdentityWriterFence
{
    private const STAGES = ['preflight', 'handoff', 'verification', 'verified'];

    private mixed $channel = null;

    private PDO $writerPdo;

    private PDO $readerPdo;

    /** @var array{uuid: string, schema: string, writer: int, reader: int} */
    private array $identity;

    private bool $lockAcquired = false;

    private int $stage = 0;

    public function __construct(private readonly Connection $writer, private readonly Connection $reader, private readonly string $schema, private readonly string $socket) {}

    public function begin(): void
    {
        $this->writerPdo = $this->writer->getPdo();
        $this->readerPdo = $this->reader->getPdo();
        $writer = $this->state($this->writer);
        $reader = $this->state($this->reader);
        if ($writer['uuid'] !== $reader['uuid'] || $writer['session'] === $reader['session']
            || $writer['account'] !== 'cat01_guard_activator@localhost'
            || $reader['account'] !== 'cat01_guard_reader@localhost') {
            throw new RuntimeException('fence');
        }
        $this->identity = ['uuid' => $writer['uuid'], 'schema' => $this->schema, 'writer' => $writer['session'], 'reader' => $reader['session']];
        $this->grants();
        if ($this->query($this->writerPdo, "SELECT IS_USED_LOCK('catalog-identity-activation')")->fetchColumn() !== null) {
            throw new RuntimeException('fence');
        }
        $lock = $this->query($this->writerPdo, "SELECT GET_LOCK('catalog-identity-activation', 0)")->fetchColumn();
        if ((int) $lock !== 1) {
            throw new RuntimeException('fence');
        }
        $this->lockAcquired = true;
        $path = dirname($this->socket) . '/supervisor.sock';
        if (getenv('CAT01_FENCE_SUPERVISOR_SOCKET') !== $path || is_link($path) || ! file_exists($path)
            || filetype($path) !== 'socket' || fileowner($path) !== posix_geteuid() || (fileperms($path) & 0077) !== 0) {
            throw new RuntimeException('fence');
        }
        $channel = @stream_socket_client('unix://' . $path, $errno, $error, 3);
        if (! is_resource($channel)) {
            throw new RuntimeException('fence');
        }
        stream_set_timeout($channel, 3);
        $this->channel = $channel;
        $this->checkpoint('preflight');
    }

    public function checkpoint(string $step): void
    {
        if ((self::STAGES[$this->stage] ?? null) !== $step || ! is_resource($this->channel)
            || $this->writer->getPdo() !== $this->writerPdo || $this->reader->getPdo() !== $this->readerPdo) {
            throw new RuntimeException('fence');
        }
        $writer = $this->state($this->writer);
        $reader = $this->state($this->reader);
        if ($writer['uuid'] !== $this->identity['uuid'] || $reader['uuid'] !== $this->identity['uuid']
            || $writer['session'] !== $this->identity['writer'] || $reader['session'] !== $this->identity['reader']
            || $writer['account'] !== 'cat01_guard_activator@localhost' || $reader['account'] !== 'cat01_guard_reader@localhost'
            || (int) $this->query($this->writerPdo, "SELECT IS_USED_LOCK('catalog-identity-activation')")->fetchColumn() !== $writer['session']) {
            throw new RuntimeException('fence');
        }
        $this->grants();
        $request = ['v' => 1, 'step' => $step, 'nonce' => bin2hex(random_bytes(16)), 'uuid' => $this->identity['uuid'],
            'schema' => $this->schema, 'reader_session' => $reader['session'], 'activation_session' => $writer['session']];
        $line = json_encode($request, JSON_THROW_ON_ERROR) . "\n";
        if (fwrite($this->channel, $line) !== mb_strlen($line, '8bit')) {
            throw new RuntimeException('fence');
        }
        $response = fgets($this->channel, 4097);
        if (! is_string($response) || mb_strlen($response, '8bit') > 4096 || ! str_ends_with($response, "\n")
            || json_decode($response, true, 8, JSON_THROW_ON_ERROR) !== $request + ['approved' => true]) {
            throw new RuntimeException('fence');
        }
        $this->stage++;
    }

    public function close(): void
    {
        if (is_resource($this->channel)) {
            fclose($this->channel);
        }
        if ($this->lockAcquired) {
            try {
                $this->writerPdo->query("SELECT RELEASE_LOCK('catalog-identity-activation')");
            } catch (Throwable) {
                // Failure does not authorize reopening the independently managed fence.
            }
        }
    }

    /** @return array{uuid: string, session: int, account: string} */
    private function state(Connection $connection): array
    {
        $row = $this->query($connection->getPdo(), 'SELECT @@server_uuid uuid, DATABASE() db, @@datadir dir, @@socket socket, @@skip_networking offline, @@global.read_only ro, @@global.super_read_only sro, CONNECTION_ID() sid, CURRENT_USER() account')->fetch(PDO::FETCH_ASSOC);
        if (! is_array($row) || ! is_string($row['uuid']) || $row['uuid'] === '' || $row['db'] !== $this->schema
            || ! is_string($row['account']) || $row['account'] === '' || ! is_numeric($row['sid']) || (int) $row['sid'] <= 0
            || $row['dir'] !== dirname($this->socket) . '/data/' || $row['socket'] !== $this->socket
            || (int) $row['offline'] !== 1 || (int) $row['ro'] !== 1 || (int) $row['sro'] !== 0) {
            throw new RuntimeException('fence');
        }

        return ['uuid' => $row['uuid'], 'session' => (int) $row['sid'], 'account' => $row['account']];
    }

    private function grants(): void
    {
        $expectedReader = ['*.*' => ['USAGE'], '`' . $this->schema . '`.*' => ['SELECT']];
        $expectedWriter = ['*.*' => ['CONNECTION_ADMIN', 'USAGE'], '`' . $this->schema . '`.*' => ['SELECT'],
            '`' . $this->schema . '`.`migrations`' => ['INSERT'],
            '`' . $this->schema . '`.`product_variants`' => ['ALTER', 'CREATE', 'INDEX', 'INSERT', 'UPDATE'],
            '`' . $this->schema . '`.`products`' => ['ALTER', 'CREATE', 'INDEX', 'INSERT', 'UPDATE']];
        if ($this->readGrants($this->readerPdo) !== $expectedReader || $this->readGrants($this->writerPdo) !== $expectedWriter) {
            throw new RuntimeException('fence');
        }
    }

    /** @return array<string, list<string>> */
    private function readGrants(PDO $pdo): array
    {
        $result = [];
        foreach ($this->query($pdo, 'SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
            if (! is_string($grant) || preg_match('/^GRANT (.+) ON (.+) TO /i', $grant, $matches) !== 1
                || mb_stripos($grant, 'WITH GRANT OPTION') !== false) {
                throw new RuntimeException('fence');
            }
            $result[$matches[2]] = array_merge($result[$matches[2]] ?? [], explode(', ', mb_strtoupper($matches[1])));
            sort($result[$matches[2]]);
        }
        ksort($result);

        return $result;
    }

    private function query(PDO $pdo, string $sql): PDOStatement
    {
        $statement = $pdo->query($sql);
        if ($statement === false) {
            throw new RuntimeException('fence');
        }

        return $statement;
    }
}
