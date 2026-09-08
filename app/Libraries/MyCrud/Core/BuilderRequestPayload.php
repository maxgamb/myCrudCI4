<?php

declare(strict_types=1);

namespace App\Libraries\MyCrud\Core;

use InvalidArgumentException;
use JsonException;

/** Decode the Builder transport before applying the existing configuration rules. */
final class BuilderRequestPayload
{
    public static function decode(array $post): array
    {
        if (!array_key_exists('builderPayloadVersion', $post)) {
            return $post; // Existing programmatic callers and older forms.
        }
        $json = $post['builderConfigJson'] ?? null;
        if ($post['builderPayloadVersion'] !== '1' || !is_string($json) || $json === '') {
            throw new InvalidArgumentException('Incomplete Builder submission. Reload the page and retry; JavaScript must be enabled. Configuration was not saved.');
        }
        if (strlen($json) > 2_000_000) {
            throw new InvalidArgumentException('Builder configuration payload is too large. Configuration was not saved.');
        }
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Invalid Builder configuration payload. Configuration was not saved.', 0, $e);
        }
        if (!is_array($decoded) || ($decoded['builderPayloadVersion'] ?? null) !== '1' || !is_string($decoded['table'] ?? null) || trim($decoded['table']) === '') {
            throw new InvalidArgumentException('Incomplete Builder configuration payload. Configuration was not saved.');
        }
        return $decoded;
    }
}
