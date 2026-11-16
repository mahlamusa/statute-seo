<?php
/**
 * Portuguese passive voice detection patterns.
 *
 * @since 1.0.0
 *
 * @return string[]
 */
defined( 'ABSPATH' ) || exit;

return array(
    '\b(é|são|foi|foram|ser|sido|sendo)\s+\w+ado\b',
    '\b(é|são|foi|foram|ser|sido|sendo)\s+\w+ido\b',
    '\b(é|são|foi|foram|ser|sido|sendo)\s+\w+ada\b',
    '\b(é|são|foi|foram|ser|sido|sendo)\s+\w+ida\b',
    '\bfoi\s+\w+ado\b',
    '\bforam\s+\w+ados\b',
    '\btem\s+sido\s+\w+ado\b',
    '\bsе\s+\w+(a|ou|am|aram)\b',
);
