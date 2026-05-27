<?php
/**
 * Test double for ProInstaller.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use StatuteSeo\Cloud\Hub\ProInstaller;

/**
 * Test double that stubs the network download + WordPress upgrader seams so
 * the security guards (allow-list, checksum) can be exercised in isolation.
 *
 * @since 1.0.0
 */
class FakeProInstaller extends ProInstaller {

    /**
     * Bytes the fake download writes to the temp file.
     *
     * @var string
     */
    public string $fixture_content = 'fake-pro-zip';

    /**
     * Result the fake upgrader returns (true or WP_Error).
     *
     * @var mixed
     */
    public $upgrader_result = true;

    /**
     * Write the fixture to a temp file instead of downloading.
     *
     * @param string $url   Unused.
     * @param string $token Unused.
     *
     * @return string
     */
    protected function download_package( string $url, string $token ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $tmp = tempnam( sys_get_temp_dir(), 'proinst' );
        file_put_contents( $tmp, $this->fixture_content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture, not production code.
        return $tmp;
    }

    /**
     * Return the canned upgrader result instead of installing.
     *
     * @param string $package Unused.
     *
     * @return mixed
     */
    protected function run_upgrader( string $package ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        return $this->upgrader_result;
    }
}
