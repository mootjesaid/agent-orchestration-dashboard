<?php

namespace App\Actions\Codex;

use DomainException;
use JsonException;
use stdClass;

/**
 * Wire state for one caller-owned App Server connection.
 */
final class AppServerTransport
{
    private const FRAME_LIMIT = 1_048_576;

    private const STDERR_LIMIT = 16_384;

    private const METHOD_ALLOWLIST = [
        'account/read',
        'thread/read',
        'thread/start',
        'thread/resume',
        'turn/start',
        'turn/interrupt',
    ];

    private string $stdout = '';

    private string $stderr = '';

    private int $nextId = 1;

    private bool $initialized = false;

    private bool $ready = false;

    private bool $closed = false;

    private bool $turnStartIssued = false;

    /** @var array{id: int, method: string}|null */
    private ?array $pending = null;

    public function initialize(): string
    {
        if ($this->nextId !== 1) {
            throw new DomainException('This connection has already started initialization.');
        }

        return $this->encodeRequest('initialize', (object) [
            'clientInfo' => (object) ['name' => 'development_orchestrator', 'version' => '1'],
        ]);
    }

    public function initialized(): string
    {
        if (! $this->initialized || $this->ready || $this->closed) {
            throw new DomainException('The connection cannot complete initialization.');
        }

        $this->ready = true;

        return "{\"method\":\"initialized\"}\n";
    }

    public function request(string $method, stdClass $params): string
    {
        if (! $this->ready || ! in_array($method, self::METHOD_ALLOWLIST, true)) {
            throw new DomainException('The method is unavailable on this connection.');
        }
        if ($method === 'turn/start' && $this->turnStartIssued) {
            throw new DomainException('This connection has already issued a turn start.');
        }

        $frame = $this->encodeRequest($method, $params);
        if ($method === 'turn/start') {
            $this->turnStartIssued = true;
        }

        return $frame;
    }

    private function encodeRequest(string $method, stdClass $params): string
    {
        if ($this->closed || $this->pending !== null) {
            throw new DomainException('The connection is closed or has an outstanding request.');
        }

        $id = $this->nextId;
        $line = json_encode(['id' => $id, 'method' => $method, 'params' => $params], JSON_THROW_ON_ERROR, 64);
        if (strlen($line) > self::FRAME_LIMIT) {
            throw new DomainException('App Server request exceeded the frame limit.');
        }

        $this->pending = ['id' => $id, 'method' => $method];
        $this->nextId++;

        return $line."\n";
    }

    /**
     * @return list<array{method: string, message: stdClass}>
     */
    public function receive(string $chunk): array
    {
        if ($this->closed || $this->nextId === 1) {
            throw new DomainException('The connection is not receiving messages.');
        }
        if (strlen($chunk) > self::FRAME_LIMIT) {
            $this->reject('App Server output chunk exceeded the limit.');
        }

        $this->stdout .= $chunk;
        $messages = [];
        $cursor = 0;
        $unsettled = $this->pending;
        try {
            while (($newline = strpos($this->stdout, "\n", $cursor)) !== false) {
                $length = $newline - $cursor;
                if ($length > self::FRAME_LIMIT || count($messages) === 256) {
                    $this->reject('App Server output exceeded the receive limit.');
                }
                $messages[] = $this->decode(substr($this->stdout, $cursor, $length));
                $cursor = $newline + 1;
            }

            $this->stdout = substr($this->stdout, $cursor);
            if (strlen($this->stdout) > self::FRAME_LIMIT) {
                $this->reject('App Server partial frame exceeded the limit.');
            }
        } catch (DomainException $exception) {
            // None of this batch will reach the caller.
            $this->pending = $unsettled;

            throw $exception;
        }

        return $messages;
    }

    /** @return array{method: string, message: stdClass} */
    private function decode(string $line): array
    {
        try {
            $message = json_decode($line, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->reject('App Server returned invalid JSON.');
        }
        if (! $message instanceof stdClass) {
            $this->reject('App Server returned an invalid envelope.');
        }

        $hasId = property_exists($message, 'id');
        $hasMethod = property_exists($message, 'method');
        $hasResult = property_exists($message, 'result');
        $hasError = property_exists($message, 'error');
        if ($hasMethod) {
            if ($hasId || $hasResult || $hasError || ! is_string($message->method) || $message->method === ''
                || (property_exists($message, 'params') && ! $message->params instanceof stdClass)) {
                $this->reject('App Server returned an unsupported notification or server request.');
            }

            return ['method' => $message->method, 'message' => $message];
        }

        if ($this->pending === null || ! $hasId || $message->id !== $this->pending['id']
            || $hasResult === $hasError
            || ($hasError && (! $message->error instanceof stdClass || ! is_int($message->error->code ?? null)
                || ! is_string($message->error->message ?? null)))
            || ($hasResult && ! $message->result instanceof stdClass)) {
            $this->reject('App Server returned an invalid or uncorrelated response.');
        }

        $method = $this->pending['method'];
        if ($hasResult && ! $this->resultIsCompatible($method, $message->result)) {
            $this->reject('App Server returned an incompatible result.');
        }

        $this->pending = null;
        if ($method === 'initialize') {
            $this->initialized = $hasResult;
            $this->closed = $hasError;
        }

        return ['method' => $method, 'message' => $message];
    }

    private function resultIsCompatible(string $method, stdClass $result): bool
    {
        return match ($method) {
            'initialize' => is_string($result->userAgent ?? null) && $result->userAgent !== ''
                && is_string($result->codexHome ?? null) && $result->codexHome !== ''
                && is_string($result->platformFamily ?? null) && $result->platformFamily !== ''
                && is_string($result->platformOs ?? null) && $result->platformOs !== '',
            'account/read' => is_bool($result->requiresOpenaiAuth ?? null)
                && (! isset($result->account) || $result->account instanceof stdClass),
            'thread/read', 'thread/start', 'thread/resume' => $this->threadIsCompatible($result->thread ?? null),
            'turn/start' => $this->turnIsCompatible($result->turn ?? null),
            'turn/interrupt' => true,
            default => false,
        };
    }

    private function threadIsCompatible(mixed $thread): bool
    {
        if (! $thread instanceof stdClass || ! is_string($thread->id ?? null) || $thread->id === ''
            || ! is_array($thread->turns ?? null)) {
            return false;
        }
        foreach ($thread->turns as $turn) {
            if (! $this->turnIsCompatible($turn)) {
                return false;
            }
        }

        return true;
    }

    private function turnIsCompatible(mixed $turn): bool
    {
        if (! $turn instanceof stdClass || ! is_string($turn->id ?? null) || $turn->id === ''
            || ! in_array($turn->status ?? null, ['completed', 'interrupted', 'failed', 'inProgress'], true)
            || ! is_array($turn->items ?? null)) {
            return false;
        }
        foreach ($turn->items as $item) {
            if (! $item instanceof stdClass || ! is_string($item->id ?? null) || $item->id === ''
                || ! is_string($item->type ?? null) || $item->type === '') {
                return false;
            }
        }

        return true;
    }

    public function captureStderr(string $chunk): void
    {
        $this->stderr = substr($this->stderr.substr($chunk, -self::STDERR_LIMIT), -self::STDERR_LIMIT);
    }

    public function stderrTail(): string
    {
        return $this->stderr;
    }

    /** @return array{id: int, method: string}|null */
    public function disconnect(): ?array
    {
        $this->closed = true;
        $this->stdout = '';

        return $this->pending;
    }

    private function reject(string $reason): never
    {
        $this->disconnect();

        throw new DomainException($reason);
    }
}
