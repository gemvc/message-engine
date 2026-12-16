<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Gemvc\MessageEngine\GemvcResponse;
use Gemvc\MessageEngine\Payload\RawPayload;
use Gemvc\MessageEngine\Payload\StreamPayload;
use Gemvc\MessageEngine\Transport\Http\BufferedResponse;
use Gemvc\MessageEngine\Transport\Http\StreamingResponse;

switch ($_SERVER['REQUEST_URI'] ?? '/') {
    case '/json':
        GemvcResponse::created((object) ['id' => 42])->show();
        break;
    case '/binary':
        (new BufferedResponse(new RawPayload("\x00\xff\x80"), 200, 'application/octet-stream'))->show();
        break;
    case '/stream':
        (new StreamingResponse(new StreamPayload(static function (): Generator {
            for ($i = 0; $i < 1600; ++$i) {
                yield str_repeat('x', 65536);
            }
        })))->show();
        break;
    default:
        http_response_code(404);
}
