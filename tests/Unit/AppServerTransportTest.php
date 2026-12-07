<?php

namespace Tests\Unit;

use App\Actions\Codex\AppServerTransport;
use DomainException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

class AppServerTransportTest extends TestCase
{
    public function test_it_initializes_and_correlates_responses_from_a_fixture_process(): void
    {
        $script = <<<'FIXTURE'
            $initialize = json_decode(fgets(STDIN));
            echo json_encode(['id' => $initialize->id, 'result' => ['userAgent' => 'fixture', 'codexHome' => '/fixture', 'platformFamily' => 'unix', 'platformOs' => 'macos']])."\n";
            $initialized = json_decode(fgets(STDIN));
            $request = json_decode(fgets(STDIN));
            if ($initialize->method !== 'initialize' || $initialized->method !== 'initialized' || $request->method !== 'account/read') {
                exit(2);
            }
            fwrite(STDERR, 'fixture diagnostic');
            echo json_encode(['method' => 'account/updated', 'params' => ['authMode' => null]])."\n";
            echo json_encode(['id' => $request->id, 'result' => ['account' => null, 'requiresOpenaiAuth' => true]])."\n";
            FIXTURE;

        $transport = new AppServerTransport;
        $input = new InputStream;
        $input->write($transport->initialize());
        $process = new Process([PHP_BINARY, '-r', $script], input: $input, timeout: 5);
        $messages = [];
        $process->start();
        try {
            $process->waitUntil(function (string $type, string $chunk) use ($transport, &$messages): bool {
                if ($type === Process::ERR) {
                    $transport->captureStderr($chunk);

                    return false;
                }
                array_push($messages, ...$transport->receive($chunk));

                return $messages !== [];
            });
            $input->write($transport->initialized());
            $input->write($transport->request('account/read', (object) []));
            $input->close();
            $process->wait(function (string $type, string $chunk) use ($transport, &$messages): void {
                if ($type === Process::ERR) {
                    $transport->captureStderr($chunk);
                } else {
                    array_push($messages, ...$transport->receive($chunk));
                }
            });
        } finally {
            $process->stop(0);
        }

        $this->assertSame(0, $process->getExitCode());
        $this->assertSame(['initialize', 'account/updated', 'account/read'], array_column($messages, 'method'));
        $this->assertSame('fixture diagnostic', $transport->stderrTail());
        $this->assertNull($transport->disconnect());
    }

    public function test_partial_frames_and_failed_batches_preserve_unresolved_identity(): void
    {
        $transport = new AppServerTransport;
        $transport->initialize();
        $this->assertSame([], $transport->receive('{"id":1,'));
        $transport->receive('"result":{"userAgent":"fixture","codexHome":"/fixture","platformFamily":"unix","platformOs":"macos"}}'."\r\n");
        $transport->initialized();
        $transport->request('turn/start', (object) []);

        try {
            $transport->receive("{\"id\":2,\"result\":{\"turn\":{\"id\":\"fixture-turn\",\"status\":\"inProgress\",\"items\":[]}}}\n{\"id\":99,\"result\":{}}\n");
            $this->fail('The second response was not correlated.');
        } catch (DomainException) {
            $this->assertSame(['id' => 2, 'method' => 'turn/start'], $transport->disconnect());
        }

        $this->expectException(DomainException::class);
        $transport->request('turn/start', (object) []);
    }

    public function test_server_requests_fail_closed_and_stderr_is_bounded(): void
    {
        $transport = new AppServerTransport;
        $transport->initialize();
        $transport->captureStderr(str_repeat('x', 30_000).'end');
        $this->assertSame(16_384, strlen($transport->stderrTail()));
        $this->assertStringEndsWith('end', $transport->stderrTail());

        $this->expectException(DomainException::class);
        $transport->receive('{"id":7,"method":"item/commandExecution/requestApproval","params":{}}'."\n");
    }

    public function test_even_an_acknowledged_turn_start_cannot_be_reissued_on_the_same_connection(): void
    {
        $transport = new AppServerTransport;
        $transport->initialize();
        $transport->receive('{"id":1,"result":{"userAgent":"fixture","codexHome":"/fixture","platformFamily":"unix","platformOs":"macos"}}'."\n");
        $transport->initialized();
        $transport->request('turn/start', (object) []);
        $transport->receive('{"id":2,"result":{"turn":{"id":"fixture-turn","status":"inProgress","items":[]}}}'."\n");

        $this->expectException(DomainException::class);
        $transport->request('turn/start', (object) []);
    }

    #[TestWith(['{}'])]
    #[TestWith(['{"turn":{"id":"fixture-turn","status":"inProgress","items":[null]}}'])]
    public function test_incompatible_turn_response_leaves_the_request_unresolved(string $result): void
    {
        $transport = new AppServerTransport;
        $transport->initialize();
        $transport->receive('{"id":1,"result":{"userAgent":"fixture","codexHome":"/fixture","platformFamily":"unix","platformOs":"macos"}}'."\n");
        $transport->initialized();
        $transport->request('turn/start', (object) []);

        try {
            $transport->receive('{"id":2,"result":'.$result.'}'."\n");
            $this->fail('A turn response without an identity was accepted.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('incompatible', $exception->getMessage());
            $this->assertSame(['id' => 2, 'method' => 'turn/start'], $transport->disconnect());
        }
    }

    public function test_oversized_partial_frames_are_rejected(): void
    {
        $transport = new AppServerTransport;
        $transport->initialize();
        $transport->receive(str_repeat('x', 1_048_576));

        $this->expectException(DomainException::class);
        $transport->receive('x');
    }
}
