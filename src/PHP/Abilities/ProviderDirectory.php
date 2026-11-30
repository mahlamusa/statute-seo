<?php
/**
 * Finds the ability providers.
 *
 * @package StatuteSeo\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities;

use ReflectionClass;

defined( 'ABSPATH' ) || exit;

/**
 * Builds every {@see AbilityProvider} in a folder of the
 * `StatuteSeo\Abilities\Definitions` namespace.
 *
 * Each `<Name>.php` file there holds the class `<Name>`. Files whose class is
 * abstract, needs constructor arguments or does not implement the interface
 * are skipped. Providers come back in file name order, so registration
 * order does not depend on the file system.
 *
 * @since 1.0.0
 */
class ProviderDirectory {

    /**
     * Namespace of the provider classes.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const NAMESPACE_PREFIX = 'StatuteSeo\\Abilities\\Definitions\\';

    /**
     * Folder holding the provider files.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $dir;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param string $dir Folder holding the provider files.
     */
    public function __construct( string $dir ) {
        $this->dir = $dir;
    }

    /**
     * The folder of the plugin's own providers.
     *
     * @since 1.0.0
     *
     * @return self Directory of `src/PHP/Abilities/Definitions`.
     */
    public static function plugin(): self {
        return new self( __DIR__ . '/Definitions' );
    }

    /**
     * Build the providers.
     *
     * @since 1.0.0
     *
     * @return AbilityProvider[] Providers.
     */
    public function providers(): array {
        $files = glob( $this->dir . '/*.php' );
        if ( ! is_array( $files ) ) {
            return array();
        }
        sort( $files );

        $providers = array();
        foreach ( $files as $file ) {
            $class = self::NAMESPACE_PREFIX . basename( $file, '.php' );
            if ( ! class_exists( $class ) ) {
                continue;
            }

            $reflection  = new ReflectionClass( $class );
            $constructor = $reflection->getConstructor();
            if ( ! $reflection->isInstantiable() || ! $reflection->implementsInterface( AbilityProvider::class ) || ( null !== $constructor && $constructor->getNumberOfRequiredParameters() > 0 ) ) {
                continue;
            }

            $providers[] = $reflection->newInstance();
        }

        return $providers;
    }
}
