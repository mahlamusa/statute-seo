<?php
/**
 * Spanish passive voice detection patterns.
 *
 * @since 1.0.0
 *
 * @return string[]
 */
defined( 'ABSPATH' ) || exit;

return array(
    '\b(es|son|fue|fueron|ser|sido|siendo)\s+\w+ado\b',
    '\b(es|son|fue|fueron|ser|sido|siendo)\s+\w+ido\b',
    '\b(es|son|fue|fueron|ser|sido|siendo)\s+\w+ada\b',
    '\b(es|son|fue|fueron|ser|sido|siendo)\s+\w+ida\b',
    '\bha\s+sido\s+\w+ado\b',
    '\bhan\s+sido\s+\w+ado\b',
    '\bse\s+\w+(a|ó|an|aron)\b',
);
