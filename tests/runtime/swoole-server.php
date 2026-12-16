<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Gemvc\MessageEngine\GemvcResponse;
use Gemvc\MessageEngine\Payload\RawPayload;
use Gemvc\MessageEngine\Payload\StreamPayload;
use Gemvc\MessageEngine\Transport\Http\BufferedResponse;
use Gemvc\MessageEngine\Transport\Http\StreamingResponse;

$server = new OpenSwoole\HTTP\Server('127.0.0.1', 18765);
$server->set(['worker_num' => 1, 'log_level' => 4, 'send_yield' => true, 'buffer_output_size' => 2097152]);
$server->on('request', static function ($request, $response): void {
    switch ($request->server['request_uri'] ?? '/') {
        case '/json':
            GemvcResponse::created((object) ['id' => 42])->showSwoole($response);
            break;
        case '/binary':
            (new BufferedResponse(new RawPayload("\x00\xff\x80"), 200, 'application/octet-stream'))->showSwoole($response);
            break;
        case '/stream':
            (new StreamingResponse(new StreamPayload(static function (): Generator {
                for ($i = 0; $i < 1600; ++$i) {
                    yield str_repeat('x', 65536);
                }
            })))->showSwoole($response);
            break;
        default:
            $response->status(404);
            $response->end();
    }
});
$server->start();
