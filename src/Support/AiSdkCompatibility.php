<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Support;

use Composer\InstalledVersions;

/**
 * AiSdkCompatibility
 *
 * Reports the installed AI SDK version support status.
 */
final readonly class AiSdkCompatibility
{
    /**
     * Constructor
     *
     * @param string|null $version Installed SDK version.
     */
    public function __construct(public ?string $version)
    {
    }

    /**
     * Detect the currently installed SDK version.
     *
     * @return self Compatibility report.
     */
    public static function current(): self
    {
        return new self(
            InstalledVersions::isInstalled('crustum/cakephp-ai')
                ? InstalledVersions::getPrettyVersion('crustum/cakephp-ai')
                : null,
        );
    }

    /**
     * Check whether the version is supported.
     *
     * Only 2.2+ releases are supported: 1.x targets CakePHP 4, the failure
     * events captured by this plugin were added in SDK 2.1.0, and tool
     * failure recovery (failed tool results instead of a thrown run)
     * arrived in SDK 2.2.0.
     *
     * @return bool True when the version is supported.
     */
    public function isSupported(): bool
    {
        return $this->version !== null
            && preg_match('/^v?2\./', $this->version) === 1
            && version_compare(ltrim($this->version, 'v'), '2.2.0', '>=');
    }

    /**
     * Get the version support status.
     *
     * @return string One of not_installed, unsupported, tested, untested.
     */
    public function status(): string
    {
        if ($this->version === null) {
            return 'not_installed';
        }

        if (! $this->isSupported()) {
            return 'unsupported';
        }

        return ltrim($this->version ?? '', 'v') === '2.2.0'
            ? 'tested'
            : 'untested';
    }

    /**
     * Get the adapter set name for the version.
     *
     * @return string|null Adapter set name, or null when unsupported.
     */
    public function adapter(): ?string
    {
        if (! $this->isSupported()) {
            return null;
        }

        return 'Cake AI SDK adapter set';
    }
}
