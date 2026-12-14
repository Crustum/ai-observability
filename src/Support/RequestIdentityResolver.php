<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Support;

use Cake\Datasource\EntityInterface;
use Throwable;

/**
 * RequestIdentityResolver
 *
 * Resolves the acting user from a request identity object without depending
 * on any authentication package: only `getIdentifier()` (and optionally
 * `getOriginalData()`) are read via duck typing. Unknown shapes resolve to
 * nulls so recording never fails — consoles simply record no user.
 */
final class RequestIdentityResolver
{
    /**
     * Resolve user identity from the given request identity object.
     *
     * @param mixed $identity Request identity, or null outside HTTP.
     * @return array{user_id: string|null, user_type: string|null} Resolved identity.
     */
    public function resolve(mixed $identity): array
    {
        if (! is_object($identity) || ! method_exists($identity, 'getIdentifier')) {
            return ['user_id' => null, 'user_type' => null];
        }

        try {
            $raw = $identity->getIdentifier();
        } catch (Throwable) {
            return ['user_id' => null, 'user_type' => null];
        }

        $userId = match (true) {
            is_int($raw), is_string($raw) => (string)$raw,
            is_array($raw) => ($json = json_encode($raw)) === false ? null : $json,
            default => null,
        };

        if ($userId === null || $userId === '') {
            return ['user_id' => null, 'user_type' => null];
        }

        $userType = null;

        try {
            $data = method_exists($identity, 'getOriginalData')
                ? $identity->getOriginalData()
                : null;

            if ($data instanceof EntityInterface) {
                $userType = $data->getSource();
            } else {
                $class = $identity::class;
                $position = strrpos($class, '\\');
                $userType = $position === false ? $class : substr($class, $position + 1);
            }
        } catch (Throwable) {
            $userType = null;
        }

        return [
            'user_id' => $userId,
            'user_type' => is_string($userType) && $userType !== '' ? $userType : null,
        ];
    }
}
