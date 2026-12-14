<?php
declare(strict_types=1);

namespace Crustum\AiObservability;

use Cake\Core\Configure;
use Composer\InstalledVersions;
use OutOfBoundsException;

/**
 * Static value surface for the AiObservability plugin.
 *
 * Holds no services and touches no container: version metadata and the
 * frontend bootstrap variables consumed by the dashboard shell.
 *
 * Access control is deliberately not part of this surface. The host
 * application owns authentication and authorization through its own
 * `Application::middleware()` queue, which already runs before the plugin
 * routes; the plugin contributes only the final authorization check via its
 * authorize callback.
 */
class AiObservability
{
    /**
     * Fallback version, used only when Composer metadata is unavailable.
     */
    public const VERSION = '1.0.0';

    /**
     * The installed AiObservability version.
     *
     * @return string Version string.
     */
    public static function version(): string
    {
        if (!class_exists(InstalledVersions::class)) {
            return static::VERSION;
        }

        try {
            return ltrim(InstalledVersions::getPrettyVersion('crustum/ai-observability') ?? static::VERSION, 'v');
        } catch (OutOfBoundsException) {
            return static::VERSION;
        }
    }

    /**
     * The variables exposed to the frontend via window.AiObservability.
     *
     * @return array<string, mixed> Bootstrap variables.
     */
    public static function scriptVariables(): array
    {
        return [
            'path' => (string)Configure::read('AiObservability.ui.path', 'ai-observability'),
            'version' => static::version(),
        ];
    }
}
