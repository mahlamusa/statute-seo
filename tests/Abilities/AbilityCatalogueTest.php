<?php
/**
 * Tests that hold across every Statute SEO ability.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\ProviderDirectory;
use StatuteSeo\Abilities\Support\JobRegistry;

/**
 * Covers what agents rely on in every ability the plugin ships: nested input
 * objects refuse unknown keys, and descriptions name other abilities with
 * their namespace, as MCP clients call them.
 *
 * @coversNothing
 */
class AbilityCatalogueTest extends AbilitiesTestCase {

    use MatchesSchema;

    /**
     * Every ability the plugin's providers describe, by name.
     *
     * @return array<string, AbilityDefinition> Definitions.
     */
    private function definitions(): array {
        $definitions = array();
        foreach ( ProviderDirectory::plugin()->providers() as $provider ) {
            foreach ( $provider->definitions( new JobRegistry() ) as $definition ) {
                $definitions[ $definition->name() ] = $definition;
            }
        }

        return $definitions;
    }

    /**
     * The object schemas inside a schema, at any depth.
     *
     * @param array<string, mixed> $schema Schema.
     * @param string               $path   Path of the schema.
     *
     * @return array<string, array<string, mixed>> Object schemas by path.
     */
    private static function objects( array $schema, string $path ): array {
        $found = in_array( 'object', (array) ( $schema['type'] ?? array() ), true ) ? array( $path => $schema ) : array();
        foreach ( $schema['properties'] ?? array() as $key => $property ) {
            $found += self::objects( $property, $path . '.' . $key );
        }
        if ( isset( $schema['items'] ) ) {
            $found += self::objects( $schema['items'], $path . '[]' );
        }

        return $found;
    }

    /**
     * Every input object, nested ones included, refuses unknown keys.
     *
     * @return void
     */
    public function test_input_objects_refuse_unknown_keys(): void {
        $definitions = $this->definitions();
        $this->assertCount( 17, $definitions );

        foreach ( $definitions as $name => $definition ) {
            foreach ( self::objects( $definition->input_schema(), $name ) as $path => $object ) {
                $this->assertFalse( $object['additionalProperties'] ?? null, $path );
            }
        }

        $bulk = $definitions['statute-seo/start-bulk-audit']->input_schema();
        $this->assertNotSame( array(), self::schema_errors( (object) array( 'filter' => (object) array( 'score_maximum' => 40 ) ), $bulk, 'input' ) );
        $this->assertSame( array(), self::schema_errors( (object) array( 'filter' => (object) array( 'score_max' => 40 ) ), $bulk, 'input' ) );
    }

    /**
     * Descriptions name other abilities with the statute-seo namespace.
     *
     * @return void
     */
    public function test_descriptions_name_abilities_with_their_namespace(): void {
        $definitions = $this->definitions();
        $bare        = '#(?<!statute-seo/)\b(' . implode( '|', array_map( 'basename', array_keys( $definitions ) ) ) . ')\b#';

        foreach ( $definitions as $name => $definition ) {
            $texts = array( $definition->description() );
            foreach ( array( $definition->input_schema(), $definition->output_schema() ) as $schema ) {
                array_walk_recursive(
                    $schema,
                    static function ( $value, $key ) use ( &$texts ): void {
                        if ( 'description' === $key ) {
                            $texts[] = $value;
                        }
                    }
                );
            }
            foreach ( $texts as $text ) {
                $this->assertDoesNotMatchRegularExpression( $bare, $text, $name );
            }
        }
    }
}
