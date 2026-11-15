<?php
/**
 * Content AI controls in the Elementor editor.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the Content AI control to Elementor's Text Editor and Heading widgets, and a Statute SEO section to the page settings.
 *
 * The widget control opens the inline commands on the widget's text; the
 * page settings section opens the SEO drawer, or its Write tab. They are
 * button controls: Elementor announces a click on its editor channel with
 * the control's event, and the Elementor script of {@see EditorAssets}
 * acts on it. Everything is feature-detected: without Elementor, with a
 * version older than {@see self::MIN_VERSION} or without its controls API
 * nothing is added, and the controls stay hidden until the script has found
 * the editor API it needs. Registered by {@see WritingModule} when the
 * Content AI writer module is on.
 *
 * @since 1.0.0
 */
class ElementorIntegration {

    /**
     * Oldest Elementor version whose editor API the controls use.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MIN_VERSION = '3.20.0';

    /**
     * Name of the Content AI widget control.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const WIDGET_CONTROL = 'statute_seo_content_ai';

    /**
     * Name of the page settings section.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DOCUMENT_SECTION = 'statute_seo_section';

    /**
     * Name of the control that opens the SEO drawer.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DRAWER_CONTROL = 'statute_seo_open_drawer';

    /**
     * Name of the control that opens the drawer's Write tab.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const WRITE_CONTROL = 'statute_seo_write_with_ai';

    /**
     * Post type of Elementor's templates, headers, footers and site settings.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const TEMPLATE_POST_TYPE = 'elementor_library';

    /**
     * Content section of each widget that gets the Content AI control, by widget name.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const WIDGETS = array(
        'text-editor' => 'section_editor',
        'heading'     => 'section_title',
    );

    /**
     * Editor channel events of the controls, as the Elementor script listens for them.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const EVENTS = array(
        'content_ai'    => 'statuteSeo:contentAi',
        'open_drawer'   => 'statuteSeo:openDrawer',
        'write_with_ai' => 'statuteSeo:writeWithAi',
    );

    /**
     * Class the Elementor script puts on the body once it found the editor API.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const READY_CLASS = 'statute-seo-elementor-ready';

    /**
     * Stacking order of the SEO drawer and the inline panel in the Elementor editor.
     *
     * Above Elementor's top bar (1100) and Structure panel (100), below the
     * Statute Cloud dialogs and the media library, which open from the drawer.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PANEL_Z_INDEX = 1200;

    /**
     * Register the hooks.
     *
     * The hooks are Elementor's own, so without Elementor they never fire.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        foreach ( self::WIDGETS as $widget => $section ) {
            add_action( "elementor/element/{$widget}/{$section}/before_section_end", array( $this, 'add_widget_control' ) );
        }
        add_action( 'elementor/documents/register_controls', array( $this, 'add_document_controls' ) );
        add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'editor_styles' ) );
    }

    /**
     * Whether Elementor and its controls API are there, and the user may use the writing features.
     *
     * @since 1.0.0
     *
     * @return bool True to add the controls.
     */
    public function is_available(): bool {
        if ( ! defined( 'ELEMENTOR_VERSION' ) || version_compare( (string) constant( 'ELEMENTOR_VERSION' ), self::MIN_VERSION, '<' ) ) {
            return false;
        }
        if ( ! class_exists( Controls_Manager::class ) || ! defined( Controls_Manager::class . '::BUTTON' ) ) {
            return false;
        }

        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Add the Content AI control at the end of a widget's content section.
     *
     * @since 1.0.0
     *
     * @param object $element The widget, an Elementor controls stack.
     *
     * @return void
     */
    public function add_widget_control( $element ): void {
        if ( ! is_object( $element ) || ! method_exists( $element, 'add_control' ) || ! $this->is_available() ) {
            return;
        }

        $element->add_control(
            self::WIDGET_CONTROL,
            array(
                'type'        => Controls_Manager::BUTTON,
                'label'       => __( 'Content AI', 'statute-seo' ),
                'text'        => __( 'AI commands', 'statute-seo' ),
                'event'       => self::EVENTS['content_ai'],
                'separator'   => 'before',
                'description' => __( 'Improve, rewrite, shorten, translate and more. Works on the text you select in this widget, or on all of it.', 'statute-seo' ),
            )
        );
    }

    /**
     * Add the Statute SEO section to the page settings.
     *
     * Only for documents of a public post type, since the SEO drawer edits
     * posts: Elementor landing pages get it like pages do, Elementor's own
     * templates and site settings do not.
     *
     * @since 1.0.0
     *
     * @param object $document The Elementor document.
     *
     * @return void
     */
    public function add_document_controls( $document ): void {
        if ( ! is_object( $document ) || ! method_exists( $document, 'start_controls_section' ) || ! method_exists( $document, 'get_main_id' ) || ! $this->is_available() ) {
            return;
        }
        $post_type = get_post_type( (int) $document->get_main_id() );
        if ( ! $post_type || self::TEMPLATE_POST_TYPE === $post_type || ! is_post_type_viewable( $post_type ) ) {
            return;
        }

        $document->start_controls_section(
            self::DOCUMENT_SECTION,
            array(
                'label' => __( 'Statute SEO', 'statute-seo' ),
                'tab'   => Controls_Manager::TAB_SETTINGS,
            )
        );
        $document->add_control(
            self::DRAWER_CONTROL,
            array(
                'type'  => Controls_Manager::BUTTON,
                'label' => __( 'SEO settings', 'statute-seo' ),
                'text'  => __( 'Open', 'statute-seo' ),
                'event' => self::EVENTS['open_drawer'],
            )
        );
        $document->add_control(
            self::WRITE_CONTROL,
            array(
                'type'        => Controls_Manager::BUTTON,
                'label'       => __( 'Content AI', 'statute-seo' ),
                'text'        => __( 'Write with AI', 'statute-seo' ),
                'event'       => self::EVENTS['write_with_ai'],
                'description' => __( 'Opens the Write tab of the SEO drawer. Text you insert goes below the widget you are editing, or into a new section at the end of the page.', 'statute-seo' ),
            )
        );
        $document->end_controls_section();
    }

    /**
     * Print the styles of the controls and of the panels they open.
     *
     * The controls are hidden until the Elementor script shows it can work
     * them; printed with Elementor's editor styles, so they stay hidden even
     * when the script fails to load. The SEO drawer and the inline command
     * panel go above Elementor's top bar and Structure panel.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function editor_styles(): void {
        if ( ! $this->is_available() ) {
            return;
        }

        $selectors = array();
        foreach ( array( self::WIDGET_CONTROL, self::DOCUMENT_SECTION, self::DRAWER_CONTROL, self::WRITE_CONTROL ) as $name ) {
            $selectors[] = 'body:not(.' . self::READY_CLASS . ') .elementor-control-' . $name;
        }
        $css  = implode( ',', $selectors ) . '{display:none!important}';
        $css .= '#statute-seo-drawer-root .drawer-root,#statute-seo-inline-ai-root .inline-ai{z-index:' . self::PANEL_Z_INDEX . '}';

        wp_register_style( 'statute-seo-elementor-controls', false, array(), STATUTE_SEO_VERSION );
        wp_enqueue_style( 'statute-seo-elementor-controls' );
        wp_add_inline_style( 'statute-seo-elementor-controls', $css );
    }
}
