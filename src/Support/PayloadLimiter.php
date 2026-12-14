<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Support;

/**
 * PayloadLimiter
 *
 * Limits JSON payload size with truncation markers.
 */
class PayloadLimiter
{
    /**
     * Constructor
     *
     * @param int $maxBytes Maximum payload bytes.
     */
    public function __construct(private readonly int $maxBytes)
    {
    }

    /**
     * Limit the given payload to the configured byte size.
     *
     * @param array<array-key, mixed> $payload Payload to limit.
     * @return array<array-key, mixed> Limited payload.
     */
    public function limit(array $payload): array
    {
        $encoded = $this->encode($payload);
        $bytes = strlen($encoded);

        if ($bytes <= $this->maxBytes) {
            return $this->decode($encoded);
        }

        return [
            '_truncated' => true,
            '_original_bytes' => $bytes,
        ];
    }

    /**
     * Convert JSON-serializable objects and collections to arrays before
     * redaction so sensitive keys cannot hide behind object boundaries.
     *
     * @param array<array-key, mixed> $payload Payload to normalize.
     * @return array<array-key, mixed> Normalized payload.
     */
    public function normalize(array $payload): array
    {
        return $this->decode($this->encode($payload));
    }

    /**
     * Encode the given payload to JSON.
     *
     * @param array<array-key, mixed> $payload Payload to encode.
     * @return string Encoded payload.
     */
    private function encode(array $payload): string
    {
        return json_encode(
            $payload,
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }

    /**
     * Decode the given JSON payload to an array.
     *
     * @param string $payload Encoded payload.
     * @return array<array-key, mixed> Decoded payload.
     */
    private function decode(string $payload): array
    {
        $normalized = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);

        return is_array($normalized) ? $normalized : [];
    }
}
