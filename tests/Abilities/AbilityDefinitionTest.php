<?php
/**
 * Tests for the ability definition.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use InvalidArgumentException;
use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityOutcome;

/**
 * Covers validation, the schemas as registered and the copies the `with_*` methods make.
 *
 * @covers \StatuteSeo\Abilities\AbilityDefinition
 * @covers \StatuteSeo\Abilities\AbilityOutcome
 */
class AbilityDefinitionTest extends AbilitiesTestCase {

    /**
     * A definition with the given name and schema.
     *
     * @param string               $name         Full name.
     * @param array<string, mixed> $input_schema Input schema.
     * @param array<string, mixed> $annotations  Annotations.
     *
     * @return AbilityDefinition Definition.
     */
    public static function definition( string $name = 'statute-seo/test', array $input_schema = array( 'type' => 'object' ), array $annotations = AbilityDefinition::WRITE ): AbilityDefinition {
        return new AbilityDefinition(
            $name,
            'Test',
            'A test ability.',
            $input_schema,
            array( 'type' => 'object' ),
            $annotations,
            static function (): bool {
                return true;
            },
            static function (): AbilityOutcome {
                return AbilityOutcome::of( array() );
            }
        );
    }

    /**
     * Names need a namespace and only lowercase letters, digits and dashes.
     *
     * @return void
     */
    public function test_name_must_be_namespaced(): void {
        $this->assertSame( 'statute-seo-pro/run-2', self::definition( 'statute-seo-pro/run-2' )->name() );

        foreach ( array( 'get-job-status', 'statute-seo/Get', 'statute_seo/x', 'statute-seo/a/b' ) as $bad ) {
            try {
                self::definition( $bad );
                $this->fail( $bad . ' was accepted.' );
            } catch ( InvalidArgumentException $e ) {
                $this->addToAssertionCount( 1 );
            }
        }
    }

    /**
     * The input schema must be an object and every annotation a boolean.
     *
     * @return void
     */
    public function test_schema_and_annotations_are_checked(): void {
        $this->expectException( InvalidArgumentException::class );

        self::definition( 'statute-seo/test', array( 'type' => 'object' ), array( 'readonly' => true ) );
    }

    /**
     * Unknown input properties are refused unless the definition allows them.
     *
     * @return void
     */
    public function test_input_schema_refuses_extra_properties(): void {
        $this->assertFalse( self::definition()->input_schema()['additionalProperties'] );
        $this->assertSame( array(), self::definition()->input_schema()['default'] );
        $this->assertArrayNotHasKey(
            'default',
            self::definition(
                'statute-seo/test',
                array(
                    'type'     => 'object',
                    'required' => array( 'id' ),
                )
            )->input_schema()
        );
        $this->assertTrue(
            self::definition(
                'statute-seo/test',
                array(
                    'type'                 => 'object',
                    'additionalProperties' => true,
                )
            )->input_schema()['additionalProperties']
        );
    }

    /**
     * A credit-spending definition requires max_credits, takes dry_run and may answer a dry run.
     *
     * @return void
     */
    public function test_spending_adds_budget_inputs_and_dry_run_output(): void {
        $free  = self::definition(
            'statute-seo/test',
            array(
                'type'     => 'object',
                'required' => array( 'post_ids' ),
            )
        );
        $spend = $free->spends_credits(
            static function (): int {
                return 1;
            },
            'optimize'
        );

        $schema = $spend->input_schema();
        $this->assertArrayNotHasKey( 'default', $schema );
        $this->assertSame( array( 'post_ids', 'max_credits' ), $schema['required'] );
        $this->assertSame( 'integer', $schema['properties']['max_credits']['type'] );
        $this->assertSame( 0, $schema['properties']['max_credits']['minimum'] );
        $this->assertSame( 'boolean', $schema['properties']['dry_run']['type'] );
        $this->assertSame( array( true ), $spend->output_schema()['anyOf'][0]['properties']['dry_run']['enum'] );
        $this->assertSame( array( 'type' => 'object' ), $spend->output_schema()['anyOf'][1] );
        $this->assertSame( 'optimize', $spend->plan_action( array() ) );

        // A plan action that depends on the input is a callable; a string is always an action name.
        $picked = $free->spends_credits(
            static function (): int {
                return 1;
            },
            static function ( array $input ): string {
                return 'live' === ( $input['source'] ?? '' ) ? 'dataforseo_keyword_ideas' : '';
            }
        );
        $this->assertSame( 'dataforseo_keyword_ideas', $picked->plan_action( array( 'source' => 'live' ) ) );
        $this->assertSame( '', $picked->plan_action( array() ) );
        $named = $free->spends_credits(
            static function (): int {
                return 1;
            },
            'strlen'
        );
        $this->assertSame( 'strlen', $named->plan_action( array() ) );

        $this->assertFalse( $free->spends() );
        $this->assertTrue( $spend->spends() );
        $this->assertSame( array( 'type' => 'object' ), $free->output_schema() );
    }

    /**
     * The `with_*` methods change a copy, never the original.
     *
     * @return void
     */
    public function test_with_methods_return_copies(): void {
        $base    = self::definition();
        $changed = $base->for_module( 'redirections' )
            ->with_object_type( 'redirect' )
            ->with_guard(
                static function () {
                    return null;
                }
            )
            ->with_job_type(
                'site_audit',
                static function (): array {
                    return array( 'status' => 'queued' );
                }
            );

        $this->assertSame( '', $base->module() );
        $this->assertSame( 'none', $base->object_type() );
        $this->assertSame( array(), $base->guards() );
        $this->assertSame( array(), $base->job_resolvers() );
        $this->assertSame( 'redirections', $changed->module() );
        $this->assertSame( 'redirect', $changed->object_type() );
        $this->assertCount( 1, $changed->guards() );
        $this->assertSame( array( 'site_audit' ), array_keys( $changed->job_resolvers() ) );
    }

    /**
     * Only the object types the log knows are accepted.
     *
     * @return void
     */
    public function test_unknown_object_type_throws(): void {
        $this->expectException( InvalidArgumentException::class );

        self::definition()->with_object_type( 'comment' );
    }

    /**
     * Annotation presets match the spec legend.
     *
     * @return void
     */
    public function test_annotation_presets(): void {
        $this->assertTrue( self::definition( 'statute-seo/test', array( 'type' => 'object' ), AbilityDefinition::READ )->is_readonly() );
        $this->assertSame(
            array(
                'readonly'    => true,
                'destructive' => false,
                'idempotent'  => true,
            ),
            AbilityDefinition::READ
        );
        $this->assertTrue( AbilityDefinition::DESTRUCTIVE['destructive'] );
        $this->assertFalse( self::definition()->is_readonly() );
    }

    /**
     * An outcome keeps its output and log facts, each set on a copy.
     *
     * @return void
     */
    public function test_outcome_facts(): void {
        $base    = AbilityOutcome::of( array( 'ok' => true ) );
        $outcome = $base->with_object_ids(
            array(
                4 => 7,
                9 => 8,
            )
        )->with_credits( -3 )->with_job_id( 'abc' )->partial();

        $this->assertSame( array( 'ok' => true ), $outcome->output() );
        $this->assertSame( array( 7, 8 ), $outcome->object_ids() );
        $this->assertSame( 0, $outcome->credits() );
        $this->assertSame( 'abc', $outcome->job_id() );
        $this->assertSame( 'partial', $outcome->result() );
        $this->assertSame( 'success', $base->result() );
        $this->assertSame( array(), $base->object_ids() );
    }
}
