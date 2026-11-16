<?php
/**
 * French passive voice detection patterns.
 *
 * @since 1.0.0
 *
 * @return string[]
 */
defined( 'ABSPATH' ) || exit;

return array(
    '\b(est|sont|était|étaient|être|été|étant)\s+\w+é\b',
    '\b(est|sont|était|étaient|être|été|étant)\s+\w+ée\b',
    '\b(est|sont|était|étaient|être|été|étant)\s+\w+és\b',
    '\b(est|sont|était|étaient|être|été|étant)\s+\w+ées\b',
    '\b(est|sont|était|étaient|être|été|étant)\s+\w+i\b',
    '\ba\s+été\s+\w+é\b',
    '\bont\s+été\s+\w+é\b',
    '\bse\s+\w+e?\b',
);
