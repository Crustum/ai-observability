<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Manifest;

use Crustum\AiObservability\AiObservabilityPlugin;
use Crustum\PluginManifest\Manifest\ManifestOps;

/**
 * Standalone manifest provider for the AiObservability plugin.
 */
final class AiObservabilityManifest
{
    /**
     * Plugin install assets via crustum/plugin-manifest.
     *
     * There is deliberately no install command: config and migrations ship
     * as manifest operations, and the manifest runner never overwrites
     * customized files.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function manifest(): array
    {
        $pluginPath = dirname(__DIR__, 2);
        $plugin = ManifestOps::pluginName(AiObservabilityPlugin::class);

        return array_merge(
            ManifestOps::manifestConfig(
                $plugin,
                $pluginPath . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'ai_observability.php',
                CONFIG . 'ai_observability.php',
                false,
            ),
            ManifestOps::manifestMigrations(
                $plugin,
                $pluginPath . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'Migrations',
            ),
            ManifestOps::manifestWebroot(
                $plugin,
                $pluginPath . DIRECTORY_SEPARATOR . 'webroot' . DIRECTORY_SEPARATOR . 'frontend',
                WWW_ROOT . 'ai-observability-frontend',
            ),
            ManifestOps::manifestBootstrapAppend(
                $plugin,
                "if (file_exists(CONFIG . 'ai_observability.php')) {\n    Configure::load('ai_observability', 'default');\n}",
                '// AiObservability Plugin Configuration',
            ),
            ManifestOps::manifestStarRepo($plugin, 'Crustum/AiObservability'),
        );
    }
}
