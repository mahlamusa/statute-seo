<?php
/**
 * German passive voice detection patterns (Vorgangspassiv with werden).
 *
 * @since 1.0.0
 *
 * @return string[]
 */
defined( 'ABSPATH' ) || exit;

return array(
    '\b(wird|werden|wurde|wurden|werden|worden|werdend)\s+\w+t\b',
    '\b(wird|werden|wurde|wurden|werden|worden|werdend)\s+\w+en\b',
    '\bworden\s+\w+t\b',
    '\bworden\s+\w+en\b',
    '\bwird\s+\w+\s+(ge\w+t|ge\w+en)\b',
);
