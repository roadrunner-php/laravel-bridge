<?php

declare(strict_types=1);

namespace Spiral\RoadRunnerLaravel\Tests\Acceptance;

use Google\Protobuf\StringValue;
use Testo\Assert;
use Testo\Test;

#[Test]
final class GrpcTest
{
    use UsesServer;

    public function test_unary_call_returns_the_service_reply(): void
    {
        [$reply, $trailers] = self::call('/acceptance.Echo/Say', new StringValue(['value' => 'bridge']));

        Assert::same($trailers['grpc-status'] ?? null, '0');
        Assert::same($reply->getValue(), 'Hello, bridge');
    }

    /**
     * Speaks gRPC through curl, so the suite needs no ext-grpc.
     *
     * @return array{StringValue, array<string, string>}
     */
    private static function call(string $method, StringValue $message): array
    {
        $payload = $message->serializeToString();
        $headers = [];

        $curl = \curl_init('http://' . self::server()->grpcAddress . $method);
        \curl_setopt_array($curl, [
            \CURLOPT_HTTP_VERSION => \CURL_HTTP_VERSION_2_PRIOR_KNOWLEDGE,
            \CURLOPT_HTTPHEADER => ['Content-Type: application/grpc', 'TE: trailers'],
            // Length-prefixed message: one byte of the compression flag, then the big-endian length.
            \CURLOPT_POSTFIELDS => \pack('CN', 0, \strlen($payload)) . $payload,
            \CURLOPT_PROXY => '',
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_TIMEOUT => 10,
            // Called for trailers too.
            \CURLOPT_HEADERFUNCTION => static function (\CurlHandle $curl, string $line) use (&$headers): int {
                [$name, $value] = \explode(':', $line, 2) + ['', ''];
                $headers[\strtolower(\trim($name))] = \trim($value);

                return \strlen($line);
            },
        ]);
        $body = \curl_exec($curl);
        \is_string($body) or throw new \RuntimeException('gRPC call failed: ' . \curl_error($curl));

        $reply = new StringValue();
        $reply->mergeFromString(\substr($body, 5));

        return [$reply, $headers];
    }
}
