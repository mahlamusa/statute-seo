<?php
/**
 * English passive voice detection patterns.
 *
 * Each pattern is a regex fragment matched against individual sentences.
 * Detects "to be" forms + past participle constructions.
 *
 * @since 1.0.0
 *
 * @return string[]
 */
defined( 'ABSPATH' ) || exit;

return array(
    '\b(is|are|was|were|be|been|being)\s+\w+ed\b',
    '\b(is|are|was|were|be|been|being)\s+\w+en\b',
    '\b(is|are|was|were|be|been|being)\s+\w+t\b',
    '\bhas\s+been\s+\w+ed\b',
    '\bhave\s+been\s+\w+ed\b',
    '\bhad\s+been\s+\w+ed\b',
    '\bwill\s+be\s+\w+ed\b',
    '\bcan\s+be\s+\w+ed\b',
    '\bshould\s+be\s+\w+ed\b',
    '\bmust\s+be\s+\w+ed\b',
);
