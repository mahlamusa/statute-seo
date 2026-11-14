<?php
/**
 * A recording stand-in for an Elementor widget or document.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

/**
 * Records the sections and controls added to it.
 *
 * @since 1.0.0
 */
class FakeControlsStack {

    /**
     * Calls received, as `array( method, name, args )`.
     *
     * @since 1.0.0
     *
     * @var array<int, array<int, mixed>>
     */
    public array $calls = array();

    /**
     * Post the document is for.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $main_id;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param int $main_id Post the document is for.
     */
    public function __construct( int $main_id = 0 ) {
        $this->main_id = $main_id;
    }

    /**
     * Record a control.
     *
     * @since 1.0.0
     *
     * @param string               $name Control name.
     * @param array<string, mixed> $args Control arguments.
     *
     * @return void
     */
    public function add_control( string $name, array $args ): void {
        $this->calls[] = array( 'add_control', $name, $args );
    }

    /**
     * Record the start of a section.
     *
     * @since 1.0.0
     *
     * @param string               $name Section name.
     * @param array<string, mixed> $args Section arguments.
     *
     * @return void
     */
    public function start_controls_section( string $name, array $args ): void {
        $this->calls[] = array( 'start_controls_section', $name, $args );
    }

    /**
     * Record the end of a section.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function end_controls_section(): void {
        $this->calls[] = array( 'end_controls_section', '', array() );
    }

    /**
     * The post the document is for.
     *
     * @since 1.0.0
     *
     * @return int Post ID.
     */
    public function get_main_id(): int {
        return $this->main_id;
    }
}
